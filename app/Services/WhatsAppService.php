<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppService
{
    protected string $apiUrl;
    protected ?string $token;

    public function __construct()
    {
        // Legacy core contract link configuration
        $this->apiUrl = (string) config('services.whatsapp.api_url', '');
        $this->token  = config('services.whatsapp.token');
    }

    public function sendContractLink(string $phone, string $contractNumber, string $link)
    {
        $phone = preg_replace('/[^0-9]/', '', $phone);

        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $phone,
            'type' => 'template',
            'template' => [
                'name' => 'contract_signature',
                'language' => ['code' => 'ar'],
                'components' => [
                    [
                        'type' => 'body',
                        'parameters' => [
                            ['type' => 'text', 'text' => $contractNumber],
                            ['type' => 'text', 'text' => $link],
                        ],
                    ],
                ],
            ],
        ];

        $response = Http::withToken($this->token)->post($this->apiUrl, $payload);

        if (! $response->successful()) {
            Log::error("WhatsApp send failed to {$phone}: " . $response->body());
            throw new \Exception('فشل إرسال رسالة الواتساب: ' . $response->json('error.message', 'Unknown error'));
        }

        return $response->json();
    }

    /**
     * Format a Saudi mobile number strictly into international WhatsApp digits (9665xxxxxxxx).
     * Returns empty string if the number is not a valid Saudi mobile number.
     */
    public function formatPhoneForWhatsApp(string $rawPhone): string
    {
        $normalized = \App\Models\ServiceProvider::normalizePhone($rawPhone);
        if (preg_match('/^05[0-9]{8}$/', $normalized) !== 1) {
            return '';
        }

        return '966' . substr($normalized, 1);
    }

    /**
     * Send the automated attendance verification code directly via the built-in self-hosted WhatsApp gateway.
     *
     * @return array{
     *   success: bool,
     *   status: string,
     *   driver: string,
     *   recipient_phone: string,
     *   message_body: string,
     *   message_id: ?string,
     *   http_status: ?int,
     *   error: ?string
     * }
     */
    public function sendAttendanceVerificationCode(
        string $rawPhone,
        string $code,
        array $context = []
    ): array {
        $cfg   = WhatsAppConfigService::getRuntimeConfig();
        $phone = $this->formatPhoneForWhatsApp($rawPhone);

        $messageBody = WhatsAppConfigService::renderAttendanceMessage(array_merge($context, [
            'code' => $code,
        ]));

        if ($phone === '') {
            return [
                'success'         => false,
                'status'          => 'failed',
                'driver'          => WhatsAppConfigService::DRIVER_LOCAL_BRIDGE,
                'recipient_phone' => $rawPhone,
                'message_body'    => $messageBody,
                'message_id'      => null,
                'http_status'     => null,
                'error'           => 'رقم واتساب العميل يجب أن يكون رقماً سعودياً صحيحاً (05xxxxxxxx).',
            ];
        }

        return $this->sendViaLocalBridge($cfg, $phone, $messageBody);
    }

    /**
     * Send an Admin test message via the built-in self-hosted WhatsApp gateway.
     */
    public function sendTestMessage(string $rawPhone): array
    {
        $cfg   = WhatsAppConfigService::getRuntimeConfig();
        $phone = $this->formatPhoneForWhatsApp($rawPhone);
        $code  = (string) random_int(100000, 999999);

        $messageBody = "رسالة اختبار من إدارة منصة ثقة — بوابة الواتساب التلقائية تعمل بنجاح.\n"
            . "رمز تجريبي: *{$code}*\n"
            . 'التوقيت: ' . now()->format('Y-m-d H:i');

        if ($phone === '') {
            return [
                'success'         => false,
                'status'          => 'failed',
                'driver'          => WhatsAppConfigService::DRIVER_LOCAL_BRIDGE,
                'recipient_phone' => $rawPhone,
                'message_body'    => $messageBody,
                'message_id'      => null,
                'http_status'     => null,
                'error'           => 'يرجى إدخال رقم جوال سعودي صحيح (يبدأ بـ 05 ويتكون من 10 أرقام، مثال: 05xxxxxxxx).',
            ];
        }

        return $this->sendViaLocalBridge($cfg, $phone, $messageBody);
    }

    /**
     * Fetch live connection status & QR data URI from the built-in self-hosted Baileys bridge.
     */
    public function getLocalBridgeStatus(): array
    {
        $cfg    = WhatsAppConfigService::getRuntimeConfig();
        $url    = rtrim((string) ($cfg['local_bridge_url'] ?? 'http://127.0.0.1:3001'), '/');
        $secret = (string) ($cfg['local_bridge_secret'] ?? '');

        if ($secret === '') {
            return [
                'online'          => false,
                'state'           => 'offline',
                'qr_data_url'     => null,
                'connected_phone' => null,
                'connected_name'  => null,
                'last_error'      => 'لم يتم تشغيل خدمة whatsapp-gateway بعد (ملف المفتاح السري غير موجود).',
            ];
        }

        try {
            $resp = Http::withHeaders(['X-Gateway-Secret' => $secret])
                ->acceptJson()
                ->timeout(4)
                ->get("{$url}/status");

            if ($resp->status() === 401) {
                return [
                    'online'          => true,
                    'state'           => 'unauthorized',
                    'qr_data_url'     => null,
                    'connected_phone' => null,
                    'connected_name'  => null,
                    'last_error'      => 'المفتاح السري لبوابة الواتساب غير مطابق. اتركه فارغاً للقراءة التلقائية أو طابقه مع الخادم.',
                ];
            }

            if ($resp->successful()) {
                $json = $resp->json() ?? [];
                return [
                    'online'          => true,
                    'state'           => (string) ($json['state'] ?? 'disconnected'),
                    'qr_data_url'     => $json['qr_data_url'] ?? null,
                    'qr_updated_at'   => $json['qr_updated_at'] ?? null,
                    'connected_phone' => $json['connected_phone'] ?? null,
                    'connected_name'  => $json['connected_name'] ?? null,
                    'last_error'      => $json['last_error'] ?? null,
                ];
            }

            return [
                'online'          => false,
                'state'           => 'offline',
                'qr_data_url'     => null,
                'connected_phone' => null,
                'connected_name'  => null,
                'last_error'      => 'استجابة غير متوقعة من البوابة (HTTP ' . $resp->status() . ').',
            ];
        } catch (\Throwable $e) {
            return [
                'online'          => false,
                'state'           => 'offline',
                'qr_data_url'     => null,
                'connected_phone' => null,
                'connected_name'  => null,
                'last_error'      => 'خدمة بوابة الواتساب المدمجة متوقفة حالياً على العنوان ' . $url,
            ];
        }
    }

    public function connectLocalBridge(): array
    {
        $cfg    = WhatsAppConfigService::getRuntimeConfig();
        $url    = rtrim((string) ($cfg['local_bridge_url'] ?? 'http://127.0.0.1:3001'), '/');
        $secret = (string) ($cfg['local_bridge_secret'] ?? '');

        try {
            $resp = Http::withHeaders(['X-Gateway-Secret' => $secret])
                ->acceptJson()
                ->timeout(8)
                ->post("{$url}/connect");

            if ($resp->successful()) {
                return array_merge(['online' => true], $resp->json() ?? []);
            }

            return [
                'online'     => $resp->status() === 401,
                'state'      => $resp->status() === 401 ? 'unauthorized' : 'offline',
                'last_error' => $resp->json('error') ?? 'تعذر بدء الاتصال ببوابة الواتساب.',
            ];
        } catch (\Throwable $e) {
            return [
                'online'     => false,
                'state'      => 'offline',
                'last_error' => 'خدمة بوابة الواتساب غير مشغّلة على ' . $url,
            ];
        }
    }

    public function logoutLocalBridge(): array
    {
        $cfg    = WhatsAppConfigService::getRuntimeConfig();
        $url    = rtrim((string) ($cfg['local_bridge_url'] ?? 'http://127.0.0.1:3001'), '/');
        $secret = (string) ($cfg['local_bridge_secret'] ?? '');

        try {
            $resp = Http::withHeaders(['X-Gateway-Secret' => $secret])
                ->acceptJson()
                ->timeout(8)
                ->post("{$url}/logout");

            if ($resp->successful()) {
                return ['ok' => true, 'state' => 'disconnected'];
            }

            return ['ok' => false, 'error' => $resp->json('error') ?? 'تعذر فصل رقم الواتساب.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'خدمة بوابة الواتساب غير مشغّلة حالياً.'];
        }
    }

    private function sendViaLocalBridge(array $cfg, string $phone, string $messageBody): array
    {
        $url    = rtrim(trim((string) ($cfg['local_bridge_url'] ?? 'http://127.0.0.1:3001')), '/');
        $secret = trim((string) ($cfg['local_bridge_secret'] ?? ''));

        if ($url === '' || $secret === '') {
            return [
                'success'         => false,
                'status'          => 'failed',
                'driver'          => WhatsAppConfigService::DRIVER_LOCAL_BRIDGE,
                'recipient_phone' => $phone,
                'message_body'    => $messageBody,
                'message_id'      => null,
                'http_status'     => null,
                'error'           => 'بوابة الواتساب المدمجة غير مشغّلة أو غير مهيأة. شغّل whatsapp-gateway وامسح رمز QR من إعدادات الواتساب.',
            ];
        }

        try {
            $response = Http::withHeaders([
                'X-Gateway-Secret' => $secret,
                'Accept'           => 'application/json',
            ])
                ->timeout(15)
                ->post("{$url}/send", [
                    'to'      => $phone,
                    'message' => $messageBody,
                ]);

            $json = $response->json() ?? [];
            if ($response->successful() && ! empty($json['ok'])) {
                return [
                    'success'         => true,
                    'status'          => 'sent',
                    'driver'          => WhatsAppConfigService::DRIVER_LOCAL_BRIDGE,
                    'recipient_phone' => $phone,
                    'message_body'    => $messageBody,
                    'message_id'      => isset($json['message_id']) ? (string) $json['message_id'] : null,
                    'http_status'     => $response->status(),
                    'error'           => null,
                ];
            }

            $err = $json['error'] ?? $response->body();

            return [
                'success'         => false,
                'status'          => 'failed',
                'driver'          => WhatsAppConfigService::DRIVER_LOCAL_BRIDGE,
                'recipient_phone' => $phone,
                'message_body'    => $messageBody,
                'message_id'      => null,
                'http_status'     => $response->status(),
                'error'           => mb_substr((string) $err, 0, 500),
            ];
        } catch (\Throwable $e) {
            Log::error('WhatsApp local bridge dispatch exception', [
                'phone' => $phone,
                'error' => $e->getMessage(),
            ]);

            return [
                'success'         => false,
                'status'          => 'failed',
                'driver'          => WhatsAppConfigService::DRIVER_LOCAL_BRIDGE,
                'recipient_phone' => $phone,
                'message_body'    => $messageBody,
                'message_id'      => null,
                'http_status'     => null,
                'error'           => 'تعذر الاتصال ببوابة الواتساب المدمجة: ' . $e->getMessage(),
            ];
        }
    }
}
