<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Crypt;

class WhatsAppMessageLog extends Model
{
    protected $table = 'whatsapp_message_logs';

    protected $fillable = [
        'provider_invoice_id',
        'service_provider_id',
        'recipient_phone',
        'driver',
        'purpose',
        'status',
        'provider_message_id',
        'http_status',
        'message_preview_enc',
        'sandbox_code_enc',
        'error_message',
        'triggered_by',
        'sent_by_admin_id',
    ];

    protected $hidden = [
        'message_preview_enc',
        'sandbox_code_enc',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(ProviderInvoice::class, 'provider_invoice_id');
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ServiceProvider::class, 'service_provider_id');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by_admin_id');
    }

    /**
     * Decrypt sandbox message body strictly for Admin UI inspection in test mode.
     */
    public function decryptedMessagePreview(): ?string
    {
        if (empty($this->message_preview_enc)) {
            return null;
        }

        try {
            return Crypt::decryptString((string) $this->message_preview_enc);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Decrypt sandbox 6-digit code strictly for Admin UI inspection in test mode.
     */
    public function decryptedSandboxCode(): ?string
    {
        if (empty($this->sandbox_code_enc)) {
            return null;
        }

        try {
            return Crypt::decryptString((string) $this->sandbox_code_enc);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'sent'   => 'تم الإرسال بنجاح',
            'failed' => 'فشل الإرسال',
            default  => 'قيد الإرسال',
        };
    }

    public function driverLabel(): string
    {
        return 'بوابة الواتساب المدمجة';
    }

    public function triggeredByLabel(): string
    {
        return match ($this->triggered_by) {
            'admin_resend' => 'إعادة إرسال من الإدارة',
            'admin_test'   => 'اختبار من الإدارة',
            'auto_retry'   => 'إعادة محاولة تلقائية',
            default        => 'تلقائي فور إصدار الفاتورة',
        };
    }
}
