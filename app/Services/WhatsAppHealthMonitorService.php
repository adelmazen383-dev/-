<?php

namespace App\Services;

use App\Mail\AdminWhatsAppAlertMail;
use App\Models\ProviderInvoice;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

class WhatsAppHealthMonitorService
{
    public const CACHE_GATEWAY_HEALTH = 'admin.wa_gateway_health';
    public const CACHE_ALERT_COUNTS   = 'admin.providers.health_alerts';

    private const GATEWAY_CACHE_TTL_SECONDS = 600; // 10 minutes
    private const ALERT_EMAIL_COOLDOWN_MIN  = 60;  // Max 1 alert email per hour per incident

    public function __construct(
        private WhatsAppService $whatsAppService
    ) {
    }

    /**
     * Store latest known gateway health status in cache (zero blocking on subsequent admin page loads).
     */
    public function recordGatewayHealth(array $status, bool $alertIfDisconnected = false): array
    {
        $normalized = [
            'online'          => ! empty($status['online']),
            'state'           => (string) ($status['state'] ?? 'offline'),
            'connected_phone' => $status['connected_phone'] ?? null,
            'connected_name'  => $status['connected_name'] ?? null,
            'last_error'      => $status['last_error'] ?? null,
            'checked_at'      => now()->toIso8601String(),
        ];

        Cache::put(self::CACHE_GATEWAY_HEALTH, $normalized, self::GATEWAY_CACHE_TTL_SECONDS);

        if ($normalized['online'] && $normalized['state'] === 'connected') {
            Cache::forget('wa_alert_email:gateway_down');
        } elseif ($alertIfDisconnected) {
            $this->notifyGatewayDisconnected($normalized);
        }

        return $normalized;
    }

    /**
     * Update cached gateway health automatically based on a live send attempt result.
     */
    public function recordSendOutcome(array $result): void
    {
        if (! empty($result['success'])) {
            $existing = Cache::get(self::CACHE_GATEWAY_HEALTH);
            $this->recordGatewayHealth([
                'online'          => true,
                'state'           => 'connected',
                'connected_phone' => is_array($existing) ? ($existing['connected_phone'] ?? null) : null,
                'connected_name'  => is_array($existing) ? ($existing['connected_name'] ?? null) : null,
                'last_error'      => null,
            ]);

            return;
        }

        $httpStatus = $result['http_status'] ?? null;
        $error      = (string) ($result['error'] ?? '');

        // Detect gateway outage / disconnect (network failure, 401 unauthorized, 502/503/504)
        $isGatewayFailure = $httpStatus === null && ! str_contains($error, 'رقماً سعودياً');
        if (in_array($httpStatus, [401, 502, 503, 504], true)) {
            $isGatewayFailure = true;
        }

        if ($isGatewayFailure) {
            $state = match ($httpStatus) {
                401     => 'unauthorized',
                503     => 'disconnected',
                default => 'offline',
            };

            $this->recordGatewayHealth([
                'online'     => in_array($httpStatus, [401, 503], true),
                'state'      => $state,
                'last_error' => $error !== '' ? $error : 'انقطع الاتصال ببوابة الواتساب المدمجة.',
            ], alertIfDisconnected: true);
        }
    }

    /**
     * Actively query the built-in gateway `/status` endpoint, cache result, and send email alert if disconnected.
     */
    public function checkLiveGatewayAndAlert(): array
    {
        $status = $this->whatsAppService->getLocalBridgeStatus();

        return $this->recordGatewayHealth($status, alertIfDisconnected: true);
    }

    /**
     * Fast, zero-HTTP-blocking summary of operational alerts for the Admin top banner & sidebar badges.
     * Executes at most ONE single-pass SQL aggregate query on cold cache (zero Schema metadata queries).
     */
    public function getAdminAlertSummary(): array
    {
        $counts = Cache::remember(self::CACHE_ALERT_COUNTS, 60, function () {
            $overdueHours = WhatsAppConfigService::DEFAULT_OVERDUE_HELD_HOURS;
            $cachedHours = Cache::get('app_setting.' . WhatsAppConfigService::KEY_OVERDUE_HELD_HOURS);
            if ($cachedHours !== null && (int) $cachedHours > 0) {
                $overdueHours = max(1, min(720, (int) $cachedHours));
            }

            try {
                $cutoff     = now()->subHours($overdueHours)->toDateTimeString();
                $maxRetries = ProviderAttendanceService::MAX_AUTO_RETRIES;

                $agg = ProviderInvoice::query()->selectRaw("
                    SUM(CASE WHEN attendance_verification_required = 1 AND attendance_verified_at IS NULL AND attendance_code_delivery_status = 'failed' AND status != 'cancelled' THEN 1 ELSE 0 END) as failed_delivery_count,
                    SUM(CASE WHEN attendance_verification_required = 1 AND attendance_verified_at IS NULL AND attendance_code_delivery_status = 'failed' AND status != 'cancelled' AND attendance_code_next_retry_at IS NOT NULL AND attendance_code_retry_count < ? THEN 1 ELSE 0 END) as pending_retry_count,
                    SUM(CASE WHEN status = 'paid' AND attendance_verification_required = 1 AND wallet_credited_at IS NULL AND COALESCE(paid_at, updated_at) <= ? THEN 1 ELSE 0 END) as overdue_held_count,
                    COALESCE(SUM(CASE WHEN status = 'paid' AND attendance_verification_required = 1 AND wallet_credited_at IS NULL AND COALESCE(paid_at, updated_at) <= ? THEN amount ELSE 0 END), 0) as overdue_held_amount
                ", [$maxRetries, $cutoff, $cutoff])->first();

                return [
                    'failed_delivery_count' => (int) ($agg->failed_delivery_count ?? 0),
                    'pending_retry_count'   => (int) ($agg->pending_retry_count ?? 0),
                    'overdue_held_count'    => (int) ($agg->overdue_held_count ?? 0),
                    'overdue_held_amount'   => round((float) ($agg->overdue_held_amount ?? 0), 2),
                    'overdue_held_hours'    => $overdueHours,
                ];
            } catch (\Throwable $e) {
                return [
                    'failed_delivery_count' => 0,
                    'pending_retry_count'   => 0,
                    'overdue_held_count'    => 0,
                    'overdue_held_amount'   => 0.0,
                    'overdue_held_hours'    => $overdueHours,
                ];
            }
        });

        $gateway = Cache::get(self::CACHE_GATEWAY_HEALTH);
        $gatewayKnownDisconnected = is_array($gateway)
            && (! ($gateway['online'] ?? false) || ($gateway['state'] ?? '') !== 'connected');

        return [
            'gateway'               => is_array($gateway) ? $gateway : null,
            'gateway_disconnected'  => $gatewayKnownDisconnected,
            'gateway_error'         => is_array($gateway) ? ($gateway['last_error'] ?? null) : null,
            'failed_delivery_count' => $counts['failed_delivery_count'],
            'pending_retry_count'   => $counts['pending_retry_count'],
            'overdue_held_count'    => $counts['overdue_held_count'],
            'overdue_held_amount'   => $counts['overdue_held_amount'],
            'overdue_held_hours'    => $counts['overdue_held_hours'] ?? WhatsAppConfigService::DEFAULT_OVERDUE_HELD_HOURS,
            'has_any_alert'         => $gatewayKnownDisconnected
                || $counts['failed_delivery_count'] > 0
                || $counts['overdue_held_count'] > 0,
        ];
    }

    public function clearAlertCache(): void
    {
        Cache::forget(self::CACHE_ALERT_COUNTS);
    }

    /**
     * Send throttled Admin alert email when the built-in WhatsApp gateway goes offline or disconnects.
     */
    public function notifyGatewayDisconnected(array $status): bool
    {
        $recipients = $this->resolveAlertRecipients();
        if (empty($recipients)) {
            return false;
        }

        if (! Cache::add('wa_alert_email:gateway_down', true, now()->addMinutes(self::ALERT_EMAIL_COOLDOWN_MIN))) {
            return false;
        }

        $stateLabel = match ((string) ($status['state'] ?? 'offline')) {
            'qr_ready'     => 'بانتظار مسح رمز QR لإعادة الربط',
            'unauthorized' => 'خطأ في مفتاح الأمان (X-Gateway-Secret)',
            'disconnected' => 'واتساب الإدارة غير متصل',
            default        => 'خدمة بوابة الواتساب متوقفة (Offline)',
        };

        $mailable = new AdminWhatsAppAlertMail(
            alertType: 'gateway_disconnected',
            alertTitle: 'انقطاع اتصال بوابة الواتساب التلقائية',
            alertSummary: 'توقف اتصال بوابة الواتساب المدمجة المسؤولة عن إرسال رموز التحقق من حضور مقدمي الخدمات للعملاء. يرجى فتح صفحة إعدادات الواتساب وإعادة ربط الرقم فوراً لضمان عدم تعطل أي فاتورة.',
            actionUrl: route('admin.providers.whatsapp.index'),
            actionLabel: 'فتح إعدادات بوابة الواتساب الآن',
            details: [
                'الحالة الحالية' => $stateLabel,
                'التفاصيل'       => (string) ($status['last_error'] ?? 'غير متصل'),
                'وقت الرصد'      => now()->format('Y-m-d H:i:s'),
            ]
        );

        return $this->sendAlertEmail($recipients, $mailable, 'gateway_disconnected');
    }

    /**
     * Send throttled Admin alert email when an invoice's WhatsApp attendance code permanently fails
     * (either non-retryable error or all automatic background retries exhausted).
     */
    public function notifyDeliveryPermanentlyFailed(ProviderInvoice $invoice, string $error): bool
    {
        $recipients = $this->resolveAlertRecipients();
        if (empty($recipients)) {
            return false;
        }

        $throttleKey = "wa_alert_email:invoice:{$invoice->id}";
        if (! Cache::add($throttleKey, true, now()->addMinutes(self::ALERT_EMAIL_COOLDOWN_MIN))) {
            return false;
        }

        $invoice->loadMissing('provider');

        $mailable = new AdminWhatsAppAlertMail(
            alertType: 'delivery_failed',
            alertTitle: 'تعذر إرسال رمز التحقق للفاتورة ' . $invoice->invoice_number,
            alertSummary: 'فشل إرسال رمز التحقق من الحضور تلقائياً إلى واتساب العميل بعد استنفاد المحاولات التلقائية أو بسبب خطأ في الرقم/الاتصال. يرجى مراجعة الفاتورة وإعادة الإرسال من لوحة الإدارة.',
            actionUrl: route('admin.providers.invoices.show', $invoice),
            actionLabel: 'فتح الفاتورة وإعادة الإرسال',
            details: [
                'رقم الفاتورة'    => $invoice->invoice_number,
                'مقدم الخدمة'     => $invoice->provider?->business_name ?: ($invoice->provider?->name ?: '—'),
                'اسم العميل'      => $invoice->customer_name,
                'رقم واتساب العميل' => $invoice->customer_phone,
                'قيمة الفاتورة'   => number_format((float) $invoice->amount, 2) . ' ر.س',
                'عدد المحاولات التلقائية' => (string) ((int) $invoice->attendance_code_retry_count) . ' / ' . ProviderAttendanceService::MAX_AUTO_RETRIES,
                'سبب الفشل'       => $error !== '' ? $error : 'خطأ غير معروف',
            ]
        );

        return $this->sendAlertEmail($recipients, $mailable, 'delivery_failed', $invoice->id);
    }

    /**
     * @return array<int, string>
     */
    public function resolveAlertRecipients(): array
    {
        $configured = WhatsAppConfigService::alertEmail();
        if ($configured !== '' && filter_var($configured, FILTER_VALIDATE_EMAIL)) {
            return [$configured];
        }

        try {
            if (! Schema::hasTable('users')) {
                return [];
            }

            return User::role('admin')
                ->where('is_active', true)
                ->pluck('email')
                ->filter(fn ($email) => is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL))
                ->unique()
                ->values()
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * @param  array<int, string>  $recipients
     */
    private function sendAlertEmail(array $recipients, AdminWhatsAppAlertMail $mailable, string $context, ?int $invoiceId = null): bool
    {
        try {
            MailConfigService::apply();
            Mail::to($recipients)->send($mailable);
            return true;
        } catch (\Throwable $e) {
            Log::warning('Failed to send Admin WhatsApp health alert email', [
                'context'    => $context,
                'invoice_id' => $invoiceId,
                'error'      => $e->getMessage(),
            ]);
            return false;
        }
    }
}
