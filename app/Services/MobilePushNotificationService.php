<?php

namespace App\Services;

use App\Models\MobileDeviceToken;
use App\Models\ProviderInvoice;
use App\Models\ServiceProvider;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Backend-controlled push notification dispatcher (Expo Push API).
 * Zero notification provider secrets are ever exposed to the mobile client.
 */
class MobilePushNotificationService
{
    private const EXPO_PUSH_URL = 'https://exp.host/--/api/v2/push/send';

    public function sendToAccount(
        string $guard,
        int $authenticatableId,
        string $title,
        string $body,
        array $data = []
    ): int {
        if (! Schema::hasTable('mobile_device_tokens')) {
            return 0;
        }

        $tokens = MobileDeviceToken::where('guard', $guard)
            ->where('authenticatable_id', $authenticatableId)
            ->where('is_active', true)
            ->pluck('token')
            ->all();

        if (empty($tokens)) {
            return 0;
        }

        // Do not perform outbound HTTP calls during unit/feature test runs unless explicitly faked
        if (app()->environment('testing')) {
            return count($tokens);
        }

        $messages = [];
        foreach ($tokens as $pushToken) {
            if (! str_starts_with($pushToken, 'ExponentPushToken[') && ! str_starts_with($pushToken, 'ExpoPushToken[')) {
                continue;
            }
            $messages[] = [
                'to'       => $pushToken,
                'sound'    => 'default',
                'title'    => $title,
                'body'     => $body,
                'data'     => $data,
                'priority' => 'high',
            ];
        }

        if (empty($messages)) {
            return 0;
        }

        try {
            $headers = [
                'Accept'       => 'application/json',
                'Content-Type' => 'application/json',
            ];

            $expoAccessToken = (string) config('services.expo.access_token', '');
            if ($expoAccessToken !== '') {
                $headers['Authorization'] = 'Bearer ' . $expoAccessToken;
            }

            $response = Http::withHeaders($headers)
                ->timeout(10)
                ->post(self::EXPO_PUSH_URL, $messages);

            if ($response->successful()) {
                $results = $response->json('data') ?? [];
                foreach ($results as $idx => $ticket) {
                    if (($ticket['status'] ?? '') === 'error'
                        && ($ticket['details']['error'] ?? '') === 'DeviceNotRegistered'
                        && isset($messages[$idx]['to'])
                    ) {
                        MobileDeviceToken::deactivateToken($messages[$idx]['to']);
                    }
                }

                return count($messages);
            }

            Log::warning('Expo Push API non-2xx response', [
                'status' => $response->status(),
                'guard'  => $guard,
                'id'     => $authenticatableId,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Expo Push API exception', [
                'guard' => $guard,
                'id'    => $authenticatableId,
                'error' => $e->getMessage(),
            ]);
        }

        return 0;
    }

    public function notifyInvoicePaid(ProviderInvoice $invoice): void
    {
        $amount = number_format((float) $invoice->amount, 2);
        $body = $invoice->isAmountHeld()
            ? "سدد العميل {$invoice->customer_name} الفاتورة {$invoice->invoice_number} بمبلغ {$amount} ر.س، والمبلغ محفوظ كمبلغ معلق لحين إدخال رمز التحقق من الحضور."
            : "سدد العميل {$invoice->customer_name} الفاتورة {$invoice->invoice_number} بمبلغ {$amount} ر.س وأُضيف الرصيد لمحفظتك.";

        $this->sendToAccount(
            'provider',
            (int) $invoice->service_provider_id,
            $invoice->isAmountHeld() ? 'تم سداد فاتورة (مبلغ معلق)' : 'تم سداد فاتورة بنجاح',
            $body,
            [
                'type'       => 'invoice_paid',
                'invoice_id' => $invoice->id,
                'held'       => $invoice->isAmountHeld(),
                'route'      => "/(provider)/invoices/{$invoice->id}",
            ]
        );
    }

    public function notifyAttendanceVerifiedAndReleased(ProviderInvoice $invoice): void
    {
        $amount = number_format((float) $invoice->amount, 2);
        $this->sendToAccount(
            'provider',
            (int) $invoice->service_provider_id,
            'تم تحرير المبلغ المعلق لمحفظتك',
            "تم التحقق من الحضور للفاتورة {$invoice->invoice_number} وإضافة مبلغ {$amount} ر.س إلى رصيد محفظتك.",
            [
                'type'       => 'attendance_released',
                'invoice_id' => $invoice->id,
                'route'      => "/(provider)/invoices/{$invoice->id}",
            ]
        );
    }

    public function notifyWalletSettled(ServiceProvider $provider, float $amount, ?string $reference = null): void
    {
        $formatted = number_format($amount, 2);
        $this->sendToAccount(
            'provider',
            (int) $provider->id,
            'تم تحويل مستحقات المحفظة',
            "تم تحويل مبلغ {$formatted} ر.س إلى حسابك البنكي المسجل" . ($reference ? " (مرجع: {$reference})" : '') . '.',
            [
                'type'      => 'wallet_settled',
                'reference' => $reference,
                'route'     => '/(provider)/wallet',
            ]
        );
    }

    public function notifyAccountApproved(ServiceProvider $provider, bool $freeTrialGranted = false): void
    {
        $body = $freeTrialGranted
            ? "مبارك! تم اعتماد حساب {$provider->business_name} وتفعيل الشهر الأول مجاناً لمدة 30 يوماً."
            : "مبارك! تم اعتماد وتفعيل حساب {$provider->business_name} بنجاح.";

        $this->sendToAccount(
            'provider',
            (int) $provider->id,
            'تم اعتماد حسابك في منصة ثقة',
            $body,
            [
                'type'  => 'account_approved',
                'route' => '/(provider)',
            ]
        );
    }

    public function notifyAccountRejected(ServiceProvider $provider, string $reason): void
    {
        $this->sendToAccount(
            'provider',
            (int) $provider->id,
            'تحديث حول طلب اعتماد حسابك',
            "تعذر اعتماد حساب {$provider->business_name} حالياً: {$reason}",
            [
                'type'  => 'account_rejected',
                'route' => '/(provider)/profile',
            ]
        );
    }
}
