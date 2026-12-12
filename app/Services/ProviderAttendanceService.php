<?php

namespace App\Services;

use App\Jobs\RetryAttendanceCodeWhatsAppJob;
use App\Models\ProviderInvoice;
use App\Models\WhatsAppMessageLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Testing\Fakes\QueueFake;

class ProviderAttendanceService
{
    public const MAX_FAILED_ATTEMPTS = 5;
    public const LOCKOUT_MINUTES     = 15;
    public const MAX_AUTO_RETRIES    = 3;

    /**
     * Escalating automatic retry delays (in seconds): 30s -> 2m -> 5m.
     *
     * @var array<int, int>
     */
    public const RETRY_DELAYS_SECONDS = [30, 120, 300];

    /**
     * In-memory only during automated PHPUnit runs; never populated or persisted in production/local.
     */
    public static ?string $lastTestingCode = null;
    public static ?string $lastTestingMessage = null;

    public function __construct(
        private WhatsAppService $whatsAppService,
        private ProviderWalletService $walletService,
        private MobilePushNotificationService $pushService,
        private WhatsAppHealthMonitorService $healthMonitor
    ) {
    }

    /**
     * Generate a confidential 6-digit attendance code, persist its keyed hash,
     * and immediately dispatch it directly to the customer's WhatsApp (zero provider visibility).
     * If delivery fails due to a transient error, automatically schedules background retries.
     */
    public function issueAndSendCode(
        ProviderInvoice $invoice,
        string $triggeredBy = 'system_auto',
        ?int $adminId = null
    ): array {
        $invoice->loadMissing('provider');

        $code = (string) random_int(100000, 999999);
        $hash = $this->hashCode($invoice->id, $code);

        if (app()->environment('testing')) {
            self::$lastTestingCode = $code;
        }

        $invoice->update([
            'attendance_verification_required' => true,
            'attendance_code_hash'             => $hash,
            'attendance_code_attempts'         => 0,
            'attendance_code_locked_until'     => null,
            'attendance_code_delivery_status'  => 'pending',
            'attendance_code_delivery_error'   => null,
            'attendance_code_retry_count'      => 0,
            'attendance_code_next_retry_at'    => null,
        ]);

        $providerName = $invoice->provider?->business_name ?: ($invoice->provider?->name ?: 'مقدم الخدمة');

        $result = $this->whatsAppService->sendAttendanceVerificationCode(
            (string) $invoice->customer_phone,
            $code,
            [
                'customer_name'  => $invoice->customer_name,
                'provider_name'  => $providerName,
                'invoice_number' => $invoice->invoice_number,
                'amount'         => number_format((float) $invoice->amount, 2),
            ]
        );

        if (app()->environment('testing')) {
            self::$lastTestingMessage = $result['message_body'] ?? null;
        }

        $retryScheduled = false;
        $nextRetryAt    = null;

        if (! $result['success']) {
            if ($this->isRetryableFailure($result)) {
                $delaySeconds   = self::RETRY_DELAYS_SECONDS[0];
                $nextRetryAt    = now()->addSeconds($delaySeconds);
                $retryScheduled = true;
            }
        }

        $invoice->update([
            'attendance_code_sent_at'         => $result['success'] ? now() : $invoice->attendance_code_sent_at,
            'attendance_code_channel'         => 'whatsapp_' . $result['driver'],
            'attendance_code_delivery_status' => $result['status'],
            'attendance_code_delivery_error'  => $result['error'],
            'attendance_code_message_id'      => $result['message_id'],
            'attendance_code_next_retry_at'   => $nextRetryAt,
        ]);

        $this->recordLog($invoice, $result, $code, 'attendance_code', $triggeredBy, $adminId);
        $this->healthMonitor->recordSendOutcome($result);
        $this->healthMonitor->clearAlertCache();

        if (! $result['success']) {
            Log::warning('Automated attendance WhatsApp code delivery failed', [
                'invoice_id'      => $invoice->id,
                'invoice_number'  => $invoice->invoice_number,
                'driver'          => $result['driver'],
                'http_status'     => $result['http_status'] ?? null,
                'retry_scheduled' => $retryScheduled,
                'error'           => $result['error'],
            ]);

            if ($retryScheduled) {
                $this->dispatchRetryJob($invoice->id, self::RETRY_DELAYS_SECONDS[0]);
            } else {
                $this->healthMonitor->notifyDeliveryPermanentlyFailed($invoice, (string) ($result['error'] ?? ''));
            }
        }

        return [
            'success'         => $result['success'],
            'status'          => $result['status'],
            'driver'          => $result['driver'],
            'error'           => $result['error'],
            'retry_scheduled' => $retryScheduled,
        ];
    }

    /**
     * Automatically retry a failed WhatsApp attendance code delivery (invoked by queued job or scheduler).
     * Uses an atomic cache lock to prevent duplicate sends when both queue worker and scheduler are active.
     */
    public function retryDeliveryById(int $invoiceId): array
    {
        $lock = Cache::lock("wa_attendance_retry:{$invoiceId}", 30);
        if (! $lock->get()) {
            return ['skipped' => true, 'reason' => 'locked'];
        }

        try {
            $invoice = ProviderInvoice::with('provider')->find($invoiceId);
            if (! $invoice) {
                return ['skipped' => true, 'reason' => 'not_found'];
            }

            if (
                ! $invoice->requiresAttendanceVerification()
                || $invoice->isAttendanceVerified()
                || $invoice->status === 'cancelled'
                || $invoice->attendance_code_delivery_status === 'sent'
            ) {
                if ($invoice->attendance_code_next_retry_at !== null) {
                    $invoice->update(['attendance_code_next_retry_at' => null]);
                }

                return ['skipped' => true, 'reason' => 'no_longer_needed'];
            }

            $currentRetries = (int) $invoice->attendance_code_retry_count;
            if ($currentRetries >= self::MAX_AUTO_RETRIES) {
                $invoice->update(['attendance_code_next_retry_at' => null]);
                return ['skipped' => true, 'reason' => 'max_retries_reached'];
            }

            $code = (string) random_int(100000, 999999);
            $hash = $this->hashCode($invoice->id, $code);

            if (app()->environment('testing')) {
                self::$lastTestingCode = $code;
            }

            $providerName = $invoice->provider?->business_name ?: ($invoice->provider?->name ?: 'مقدم الخدمة');

            $result = $this->whatsAppService->sendAttendanceVerificationCode(
                (string) $invoice->customer_phone,
                $code,
                [
                    'customer_name'  => $invoice->customer_name,
                    'provider_name'  => $providerName,
                    'invoice_number' => $invoice->invoice_number,
                    'amount'         => number_format((float) $invoice->amount, 2),
                ]
            );

            if (app()->environment('testing')) {
                self::$lastTestingMessage = $result['message_body'] ?? null;
            }

            $attemptNumber = $currentRetries + 1;
            $nextRetryAt   = null;
            $nextDelay     = null;

            if (! $result['success']) {
                if ($attemptNumber < self::MAX_AUTO_RETRIES && $this->isRetryableFailure($result)) {
                    $nextDelay   = self::RETRY_DELAYS_SECONDS[$attemptNumber] ?? 300;
                    $nextRetryAt = now()->addSeconds($nextDelay);
                }
            }

            $invoice->update([
                'attendance_code_hash'            => $hash,
                'attendance_code_attempts'        => 0,
                'attendance_code_locked_until'    => null,
                'attendance_code_sent_at'         => $result['success'] ? now() : $invoice->attendance_code_sent_at,
                'attendance_code_channel'         => 'whatsapp_' . $result['driver'],
                'attendance_code_delivery_status' => $result['status'],
                'attendance_code_delivery_error'  => $result['error'],
                'attendance_code_message_id'      => $result['message_id'] ?? $invoice->attendance_code_message_id,
                'attendance_code_retry_count'     => $attemptNumber,
                'attendance_code_next_retry_at'   => $nextRetryAt,
            ]);

            $this->recordLog($invoice, $result, $code, 'attendance_code', 'auto_retry', null);
            $this->healthMonitor->recordSendOutcome($result);
            $this->healthMonitor->clearAlertCache();

            if (! $result['success']) {
                if ($nextDelay !== null) {
                    $this->dispatchRetryJob($invoice->id, $nextDelay);
                } else {
                    $this->healthMonitor->notifyDeliveryPermanentlyFailed(
                        $invoice->fresh('provider'),
                        (string) ($result['error'] ?? '')
                    );
                }
            }

            return [
                'skipped'         => false,
                'success'         => $result['success'],
                'attempt'         => $attemptNumber,
                'retry_scheduled' => $nextDelay !== null,
                'error'           => $result['error'],
            ];
        } finally {
            $lock->release();
        }
    }

    /**
     * Determine whether a failed delivery error is transient (worth retrying automatically)
     * vs permanent (invalid phone, not registered on WhatsApp, unauthorized secret).
     */
    public function isRetryableFailure(array $result): bool
    {
        if (! empty($result['success'])) {
            return false;
        }

        $httpStatus = $result['http_status'] ?? null;
        $error      = (string) ($result['error'] ?? '');

        if (in_array($httpStatus, [400, 401, 403, 404, 422], true)) {
            return false;
        }

        if (
            str_contains($error, 'رقماً سعودياً')
            || str_contains($error, 'غير مسجل على واتساب')
            || str_contains($error, 'رقم غير صالح')
        ) {
            return false;
        }

        return true;
    }

    private function dispatchRetryJob(int $invoiceId, int $delaySeconds): void
    {
        // Avoid synchronous immediate retry inside the same HTTP request when QUEUE_CONNECTION=sync;
        // scheduler command `whatsapp:retry-attendance-codes` acts as fallback in sync environments.
        $isFakeQueue = Queue::getFacadeRoot() instanceof QueueFake;
        if ($isFakeQueue || config('queue.default') !== 'sync') {
            RetryAttendanceCodeWhatsAppJob::dispatch($invoiceId)
                ->delay(now()->addSeconds($delaySeconds));
        }
    }

    /**
     * Verify a 6-digit code entered by the service provider upon arriving at the customer.
     * If the invoice is already paid, atomically releases the held amount into the provider's wallet.
     *
     * @return array{ok: bool, status: int, code_key: string, message: string, released_to_wallet: bool, invoice: ProviderInvoice}
     */
    public function verifyCode(ProviderInvoice $invoice, string $rawCode): array
    {
        $normalizedCode = $this->normalizeCodeInput($rawCode);

        $outcome = DB::transaction(function () use ($invoice, $normalizedCode) {
            $locked = ProviderInvoice::whereKey($invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->requiresAttendanceVerification()) {
                return [
                    'ok'                 => true,
                    'status'             => 200,
                    'code_key'           => 'not_required',
                    'message'            => 'هذه الفاتورة لا تتطلب رمز تحقق من الحضور.',
                    'released_to_wallet' => false,
                    'invoice'            => $locked,
                ];
            }

            if ($locked->isAttendanceVerified()) {
                $releasedNow = false;
                if ($locked->isPaid() && ! $locked->isWalletCredited()) {
                    $tx = $this->walletService->creditFromInvoice($locked);
                    $releasedNow = $tx !== null;
                    $locked->refresh();
                }

                return [
                    'ok'                 => true,
                    'status'             => 200,
                    'code_key'           => 'already_verified',
                    'message'            => $releasedNow
                        ? 'تم تحرير المبلغ المعلق وإضافته إلى محفظتك بنجاح.'
                        : 'تم التحقق من حضورك لهذه الفاتورة مسبقاً.',
                    'released_to_wallet' => $releasedNow,
                    'invoice'            => $locked,
                ];
            }

            if ($locked->isAttendanceLocked()) {
                $minutesLeft = max(1, (int) ceil(now()->diffInSeconds($locked->attendance_code_locked_until, false) / 60));

                return [
                    'ok'                 => false,
                    'status'             => 429,
                    'code_key'           => 'locked',
                    'message'            => "تم تجاوز الحد الأقصى لمحاولات إدخال الرمز الخاطئة. يرجى المحاولة مرة أخرى بعد {$minutesLeft} دقيقة.",
                    'released_to_wallet' => false,
                    'invoice'            => $locked,
                ];
            }

            if (empty($locked->attendance_code_hash)) {
                return [
                    'ok'                 => false,
                    'status'             => 422,
                    'code_key'           => 'missing_code',
                    'message'            => 'لم يتم إصدار رمز تحقق لهذه الفاتورة بعد. يرجى التواصل مع الإدارة لإعادة الإرسال للعميل.',
                    'released_to_wallet' => false,
                    'invoice'            => $locked,
                ];
            }

            if (! preg_match('/^[0-9]{6}$/', $normalizedCode)) {
                return [
                    'ok'                 => false,
                    'status'             => 422,
                    'code_key'           => 'invalid_format',
                    'message'            => 'يرجى إدخال رمز التحقق المكون من 6 أرقام بشكل صحيح.',
                    'released_to_wallet' => false,
                    'invoice'            => $locked,
                ];
            }

            $expectedHash = (string) $locked->attendance_code_hash;
            $providedHash = $this->hashCode($locked->id, $normalizedCode);

            if (! hash_equals($expectedHash, $providedHash)) {
                $attempts = ((int) $locked->attendance_code_attempts) + 1;
                $updates  = ['attendance_code_attempts' => $attempts];

                if ($attempts >= self::MAX_FAILED_ATTEMPTS) {
                    $updates['attendance_code_locked_until'] = now()->addMinutes(self::LOCKOUT_MINUTES);
                    $updates['attendance_code_attempts']     = 0;
                    $locked->update($updates);

                    return [
                        'ok'                 => false,
                        'status'             => 429,
                        'code_key'           => 'locked',
                        'message'            => 'تم إدخال رمز تحقق خاطئ 5 مرات متتالية. تم إيقاف التحقق مؤقتاً لمدة ' . self::LOCKOUT_MINUTES . ' دقيقة لحماية العملية.',
                        'released_to_wallet' => false,
                        'invoice'            => $locked,
                    ];
                }

                $remaining = self::MAX_FAILED_ATTEMPTS - $attempts;
                $locked->update($updates);

                return [
                    'ok'                 => false,
                    'status'             => 422,
                    'code_key'           => 'wrong_code',
                    'message'            => "رمز التحقق غير صحيح. يرجى التأكد من الرقم المرسل لواتساب العميل (متبقي {$remaining} محاولات).",
                    'released_to_wallet' => false,
                    'invoice'            => $locked,
                ];
            }

            // Code matched! Mark verified and release held funds atomically if invoice is already paid.
            $locked->update([
                'attendance_verified_at'       => now(),
                'attendance_code_attempts'     => 0,
                'attendance_code_locked_until' => null,
            ]);

            $released = false;
            if ($locked->isPaid() && ! $locked->isWalletCredited()) {
                $tx = $this->walletService->creditFromInvoice($locked);
                $released = $tx !== null;
                $locked->refresh();
            }

            $amountFmt = number_format((float) $locked->amount, 2);
            $msg = $released
                ? "تم التحقق من حضورك للعميل بنجاح! تم فك تعليق مبلغ {$amountFmt} ر.س وإضافته فوراً إلى رصيد محفظتك."
                : 'تم تأكيد رمز الحضور بنجاح! بمجرد سداد العميل للفاتورة سيُضاف المبلغ تلقائياً إلى رصيد محفظتك.';

            return [
                'ok'                 => true,
                'status'             => 200,
                'code_key'           => 'verified',
                'message'            => $msg,
                'released_to_wallet' => $released,
                'invoice'            => $locked,
            ];
        });

        if ($outcome['ok'] && $outcome['released_to_wallet']) {
            $this->pushService->notifyAttendanceVerifiedAndReleased($outcome['invoice']);
        }

        return $outcome;
    }

    /**
     * Admin support override: confirm attendance directly and release held balance if already paid.
     */
    public function confirmByAdmin(ProviderInvoice $invoice, int $adminId): array
    {
        $outcome = DB::transaction(function () use ($invoice, $adminId) {
            $locked = ProviderInvoice::whereKey($invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->attendance_verified_at) {
                $locked->update([
                    'attendance_verified_at'          => now(),
                    'attendance_verified_by_admin_id' => $adminId,
                    'attendance_code_attempts'        => 0,
                    'attendance_code_locked_until'    => null,
                ]);
            }

            $released = false;
            if ($locked->isPaid() && ! $locked->isWalletCredited()) {
                $tx = $this->walletService->creditFromInvoice($locked, $adminId);
                $released = $tx !== null;
                $locked->refresh();
            }

            return [
                'ok'                 => true,
                'released_to_wallet' => $released,
                'invoice'            => $locked,
            ];
        });

        if ($outcome['released_to_wallet']) {
            $this->pushService->notifyAttendanceVerifiedAndReleased($outcome['invoice']);
        }

        return $outcome;
    }

    /**
     * Record a test message log from Admin WhatsApp Settings.
     */
    public function logAdminTest(array $result, int $adminId): void
    {
        if (! Schema::hasTable('whatsapp_message_logs')) {
            return;
        }

        WhatsAppMessageLog::create([
            'provider_invoice_id' => null,
            'service_provider_id' => null,
            'recipient_phone'     => (string) ($result['recipient_phone'] ?? ''),
            'driver'              => WhatsAppConfigService::DRIVER_LOCAL_BRIDGE,
            'purpose'             => 'test',
            'status'              => (string) ($result['status'] ?? 'failed'),
            'provider_message_id' => $result['message_id'] ?? null,
            'http_status'         => $result['http_status'] ?? null,
            'message_preview_enc' => null,
            'sandbox_code_enc'    => null,
            'error_message'       => $result['error'] ?? null,
            'triggered_by'        => 'admin_test',
            'sent_by_admin_id'    => $adminId,
        ]);
    }

    public function hashCode(int $invoiceId, string $code): string
    {
        return hash_hmac('sha256', "attendance|{$invoiceId}|{$code}", (string) config('app.key'));
    }

    public function normalizeCodeInput(string $rawCode): string
    {
        $arabicIndic = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩', '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $western     = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

        $converted = str_replace($arabicIndic, $western, $rawCode);

        return preg_replace('/[^0-9]/', '', $converted) ?? '';
    }

    private function recordLog(
        ProviderInvoice $invoice,
        array $result,
        string $plainCode,
        string $purpose,
        string $triggeredBy,
        ?int $adminId
    ): void {
        if (! Schema::hasTable('whatsapp_message_logs')) {
            return;
        }

        WhatsAppMessageLog::create([
            'provider_invoice_id' => $invoice->id,
            'service_provider_id' => $invoice->service_provider_id,
            'recipient_phone'     => (string) ($result['recipient_phone'] ?? $invoice->customer_phone),
            'driver'              => WhatsAppConfigService::DRIVER_LOCAL_BRIDGE,
            'purpose'             => $purpose,
            'status'              => (string) ($result['status'] ?? 'failed'),
            'provider_message_id' => $result['message_id'] ?? null,
            'http_status'         => $result['http_status'] ?? null,
            // Never persist raw/encrypted verification codes in message logs
            'message_preview_enc' => null,
            'sandbox_code_enc'    => null,
            'error_message'       => $result['error'] ?? null,
            'triggered_by'        => $triggeredBy,
            'sent_by_admin_id'    => $adminId,
        ]);
    }
}
