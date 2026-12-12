<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

class WhatsAppConfigService
{
    public const DRIVER_LOCAL_BRIDGE = 'local_bridge';
    public const SAUDI_COUNTRY_CODE  = '966';

    public const KEY_MESSAGE_TEMPLATE        = 'provider_wa_attendance_template';
    public const KEY_LOCAL_BRIDGE_URL        = 'provider_wa_local_bridge_url';
    public const KEY_LOCAL_BRIDGE_SECRET_ENC = 'provider_wa_local_bridge_secret_enc';
    public const KEY_ALERT_EMAIL             = 'provider_wa_alert_email';
    public const KEY_OVERDUE_HELD_HOURS      = 'provider_wa_overdue_held_hours';

    public const DEFAULT_OVERDUE_HELD_HOURS  = 48;

    public static function defaultTemplate(): string
    {
        return "مرحباً {customer_name}،\n"
            . "من إدارة منصة ثقة — تم إصدار فاتورة رقم {invoice_number} من ({provider_name}).\n\n"
            . "رمز التحقق من حضور مقدم الخدمة الخاص بك هو:\n"
            . "*{code}*\n\n"
            . "تنبيه هام: يرجى الاحتفاظ بهذا الرمز وعدم مشاركته مع مقدم الخدمة إلا عند حضوره الفعلي وتقديم الخدمة.";
    }

    public static function resolveLocalBridgeSecret(): string
    {
        $dbSecret = self::decryptSetting(self::KEY_LOCAL_BRIDGE_SECRET_ENC);
        if ($dbSecret !== '') {
            return $dbSecret;
        }

        $envSecret = trim((string) env('WHATSAPP_BRIDGE_SECRET', ''));
        if ($envSecret !== '') {
            return $envSecret;
        }

        $secretPath = base_path('whatsapp-gateway/.gateway-secret');
        if (! app()->environment('testing') && is_file($secretPath) && is_readable($secretPath)) {
            $fileSecret = trim((string) @file_get_contents($secretPath));
            if ($fileSecret !== '') {
                return $fileSecret;
            }
        }

        return '';
    }

    public static function overdueHeldHours(): int
    {
        $raw = (int) Setting::get(self::KEY_OVERDUE_HELD_HOURS, (string) self::DEFAULT_OVERDUE_HELD_HOURS);
        return max(1, min(720, $raw > 0 ? $raw : self::DEFAULT_OVERDUE_HELD_HOURS));
    }

    public static function alertEmail(): string
    {
        return trim((string) Setting::get(self::KEY_ALERT_EMAIL, ''));
    }

    public static function getRuntimeConfig(): array
    {
        return [
            'driver'               => self::DRIVER_LOCAL_BRIDGE,
            'default_country_code' => self::SAUDI_COUNTRY_CODE,
            'message_template'     => (string) Setting::get(self::KEY_MESSAGE_TEMPLATE, self::defaultTemplate()),
            'local_bridge_url'     => rtrim(trim((string) Setting::get(self::KEY_LOCAL_BRIDGE_URL, 'http://127.0.0.1:3001')) ?: 'http://127.0.0.1:3001', '/'),
            'local_bridge_secret'  => self::resolveLocalBridgeSecret(),
            'alert_email'          => self::alertEmail(),
            'overdue_held_hours'   => self::overdueHeldHours(),
        ];
    }

    public static function getSettingsForView(): array
    {
        $cfg = self::getRuntimeConfig();

        return [
            'driver'                  => self::DRIVER_LOCAL_BRIDGE,
            'driver_label'            => 'بوابة الواتساب المدمجة (QR مباشر)',
            'message_template'        => $cfg['message_template'],
            'local_bridge_url'        => $cfg['local_bridge_url'],
            'has_local_bridge_secret' => $cfg['local_bridge_secret'] !== '',
            'alert_email'             => $cfg['alert_email'],
            'overdue_held_hours'      => $cfg['overdue_held_hours'],
        ];
    }

    public static function saveSettings(array $data): void
    {
        $tpl = trim((string) ($data['message_template'] ?? ''));
        Setting::set(self::KEY_MESSAGE_TEMPLATE, $tpl !== '' ? $tpl : self::defaultTemplate());

        if (array_key_exists('local_bridge_url', $data)) {
            $bridgeUrl = rtrim(trim((string) ($data['local_bridge_url'] ?? '')), '/');
            Setting::set(self::KEY_LOCAL_BRIDGE_URL, $bridgeUrl !== '' ? $bridgeUrl : 'http://127.0.0.1:3001');
        }

        if (! empty($data['local_bridge_secret'])) {
            Setting::set(self::KEY_LOCAL_BRIDGE_SECRET_ENC, Crypt::encryptString(trim((string) $data['local_bridge_secret'])));
        }

        if (array_key_exists('alert_email', $data)) {
            Setting::set(self::KEY_ALERT_EMAIL, trim((string) ($data['alert_email'] ?? '')));
        }

        if (array_key_exists('overdue_held_hours', $data)) {
            $hours = max(1, min(720, (int) ($data['overdue_held_hours'] ?: self::DEFAULT_OVERDUE_HELD_HOURS)));
            Setting::set(self::KEY_OVERDUE_HELD_HOURS, (string) $hours);
            \Illuminate\Support\Facades\Cache::put('app_setting.' . self::KEY_OVERDUE_HELD_HOURS, (string) $hours, 3600);
        }
    }

    public static function renderAttendanceMessage(array $variables): string
    {
        $cfg = self::getRuntimeConfig();
        $template = $cfg['message_template'] ?: self::defaultTemplate();

        $replacements = [
            '{customer_name}'  => (string) ($variables['customer_name'] ?? 'عميلنا العزيز'),
            '{provider_name}'  => (string) ($variables['provider_name'] ?? 'مقدم الخدمة'),
            '{invoice_number}' => (string) ($variables['invoice_number'] ?? ''),
            '{code}'           => (string) ($variables['code'] ?? ''),
            '{amount}'         => (string) ($variables['amount'] ?? ''),
        ];

        return strtr($template, $replacements);
    }

    private static function decryptSetting(string $key): string
    {
        $enc = (string) Setting::get($key, '');
        if ($enc === '') {
            return '';
        }

        try {
            return Crypt::decryptString($enc);
        } catch (\Throwable $e) {
            Log::warning("Failed to decrypt WhatsApp setting [{$key}].");
            return '';
        }
    }
}
