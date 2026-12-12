<?php

namespace App\Models;

use App\Enums\ProviderServiceType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class ProviderInvoice extends Model
{
    protected $table = 'provider_invoices';

    protected $fillable = [
        'service_provider_id',
        'invoice_number',
        'public_token',
        'service_type',
        'customer_name',
        'customer_phone',
        'customer_email',
        'customer_national_id',
        'title',
        'description',
        'service_details',
        'amount',
        'agreed_amount',
        'deposit_amount',
        'paid_previously',
        'remaining_amount',
        'gateway_fee_percentage',
        'gateway_fee_amount',
        'total_payable',
        'payment_method',
        'payment_type',
        'status',
        'paid_at',
        'verified_at',
        'verified_by',
        'wallet_credited_at',
        'attendance_verification_required',
        'attendance_code_hash',
        'attendance_code_sent_at',
        'attendance_code_channel',
        'attendance_code_delivery_status',
        'attendance_code_delivery_error',
        'attendance_code_message_id',
        'attendance_code_retry_count',
        'attendance_code_next_retry_at',
        'attendance_code_attempts',
        'attendance_code_locked_until',
        'attendance_verified_at',
        'attendance_verified_by_admin_id',
        'telr_order_ref',
        'telr_transaction_url',
        'tamara_order_id',
        'tamara_checkout_id',
        'tamara_order_reference_id',
        'tamara_status',
        'tamara_url',
        'notes',
        'quote_attachment_path',
    ];

    protected $hidden = [
        'attendance_code_hash',
    ];

    protected function casts(): array
    {
        return [
            'service_details'                  => 'array',
            'amount'                           => 'decimal:2',
            'agreed_amount'                    => 'decimal:2',
            'deposit_amount'                   => 'decimal:2',
            'paid_previously'                  => 'decimal:2',
            'remaining_amount'                 => 'decimal:2',
            'gateway_fee_percentage'           => 'decimal:2',
            'gateway_fee_amount'               => 'decimal:2',
            'total_payable'                    => 'decimal:2',
            'paid_at'                          => 'datetime',
            'verified_at'                      => 'datetime',
            'wallet_credited_at'               => 'datetime',
            'attendance_verification_required' => 'boolean',
            'attendance_code_sent_at'          => 'datetime',
            'attendance_code_retry_count'      => 'integer',
            'attendance_code_next_retry_at'    => 'datetime',
            'attendance_code_attempts'         => 'integer',
            'attendance_code_locked_until'     => 'datetime',
            'attendance_verified_at'           => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $invoice) {
            if (empty($invoice->invoice_number)) {
                $invoice->invoice_number = self::generateInvoiceNumber();
            }
            if (empty($invoice->public_token)) {
                $invoice->public_token = Str::random(48);
            }
        });
    }

    public static function generateInvoiceNumber(): string
    {
        do {
            $num = 'PRV-' . now()->format('Ym') . '-' . strtoupper(Str::random(5));
        } while (self::where('invoice_number', $num)->exists());

        return $num;
    }

    /* ── Relationships ── */

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ServiceProvider::class, 'service_provider_id');
    }

    public function verifiedByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function walletTransaction(): HasOne
    {
        return $this->hasOne(ProviderWalletTransaction::class, 'provider_invoice_id');
    }

    public function attendanceVerifiedByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'attendance_verified_by_admin_id');
    }

    public function whatsappLogs(): HasMany
    {
        return $this->hasMany(WhatsAppMessageLog::class, 'provider_invoice_id')->latest();
    }

    public function latestWhatsappLog(): HasOne
    {
        return $this->hasOne(WhatsAppMessageLog::class, 'provider_invoice_id')->latestOfMany();
    }

    /* ── Query Scopes ── */

    public function scopeHeldBalance(Builder $query): Builder
    {
        return $query->where('status', 'paid')
            ->where('attendance_verification_required', true)
            ->whereNull('wallet_credited_at');
    }

    public function scopeAwaitingAttendance(Builder $query): Builder
    {
        return $query->where('attendance_verification_required', true)
            ->whereNull('attendance_verified_at');
    }

    public function scopeOverdueHeldBalance(Builder $query, ?int $hours = null): Builder
    {
        $thresholdHours = $hours ?? \App\Services\WhatsAppConfigService::overdueHeldHours();
        $cutoff = now()->subHours($thresholdHours);

        return $query->heldBalance()
            ->where(function (Builder $q) use ($cutoff) {
                $q->where('paid_at', '<=', $cutoff)
                    ->orWhere(function (Builder $q2) use ($cutoff) {
                        $q2->whereNull('paid_at')
                            ->where('updated_at', '<=', $cutoff);
                    });
            });
    }

    public function scopeFailedAttendanceDelivery(Builder $query): Builder
    {
        return $query->where('attendance_verification_required', true)
            ->whereNull('attendance_verified_at')
            ->where('attendance_code_delivery_status', 'failed')
            ->whereNotIn('status', ['cancelled']);
    }

    public function scopePendingAutoRetry(Builder $query, int $maxRetries = 3): Builder
    {
        return $query->failedAttendanceDelivery()
            ->where('attendance_code_retry_count', '<', $maxRetries)
            ->whereNotNull('attendance_code_next_retry_at')
            ->where('attendance_code_next_retry_at', '<=', now());
    }

    /* ── State Helpers ── */

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    public function isWalletCredited(): bool
    {
        return $this->wallet_credited_at !== null;
    }

    public function requiresAttendanceVerification(): bool
    {
        return (bool) $this->attendance_verification_required;
    }

    public function isAttendanceVerified(): bool
    {
        return ! $this->requiresAttendanceVerification() || $this->attendance_verified_at !== null;
    }

    public function isAmountHeld(): bool
    {
        return $this->isPaid()
            && $this->requiresAttendanceVerification()
            && ! $this->isWalletCredited();
    }

    public function heldAmount(): float
    {
        return $this->isAmountHeld() ? round((float) $this->amount, 2) : 0.0;
    }

    public function heldDurationHours(): int
    {
        if (! $this->isAmountHeld()) {
            return 0;
        }

        $since = $this->paid_at ?? $this->updated_at ?? $this->created_at;
        if (! $since) {
            return 0;
        }

        return max(0, (int) floor($since->diffInMinutes(now()) / 60));
    }

    public function isHeldOverdue(?int $hours = null): bool
    {
        if (! $this->isAmountHeld()) {
            return false;
        }

        $threshold = $hours ?? \App\Services\WhatsAppConfigService::overdueHeldHours();

        return $this->heldDurationHours() >= $threshold;
    }

    public function heldDurationLabel(): string
    {
        $hours = $this->heldDurationHours();
        if ($hours < 1) {
            return 'أقل من ساعة';
        }
        if ($hours < 24) {
            return "منذ {$hours} ساعة";
        }
        $days = intdiv($hours, 24);
        $remHours = $hours % 24;
        $dayText = match ($days) {
            1       => 'يوم واحد',
            2       => 'يومين',
            default => "{$days} أيام",
        };

        return $remHours > 0 ? "منذ {$dayText} و {$remHours} س" : "منذ {$dayText}";
    }

    public function isPendingAutoRetry(): bool
    {
        return $this->requiresAttendanceVerification()
            && ! $this->isAttendanceVerified()
            && $this->attendance_code_delivery_status === 'failed'
            && $this->attendance_code_next_retry_at !== null
            && (int) $this->attendance_code_retry_count < \App\Services\ProviderAttendanceService::MAX_AUTO_RETRIES;
    }

    public function isAttendanceLocked(): bool
    {
        return $this->attendance_code_locked_until !== null && $this->attendance_code_locked_until->isFuture();
    }

    public function attendanceStatusLabel(): string
    {
        if (! $this->requiresAttendanceVerification()) {
            return 'غير مطلوب (فاتورة سابقة)';
        }
        if ($this->attendance_verified_at !== null) {
            return $this->attendance_verified_by_admin_id
                ? 'تم تأكيد الحضور (إدارياً)'
                : 'تم تأكيد الحضور بالرمز';
        }
        if ($this->isAmountHeld()) {
            return 'مبلغ معلق — بانتظار رمز الحضور';
        }
        return 'بانتظار إدخال رمز الحضور';
    }

    public function attendanceDeliveryStatusLabel(): string
    {
        return match ($this->attendance_code_delivery_status) {
            'sent'    => 'تم إرسال الرمز للعميل عبر واتساب',
            'failed'  => 'تعذر إرسال رسالة الواتساب',
            'pending' => 'قيد الإرسال',
            default   => 'لم يُرسل بعد',
        };
    }

    public function serviceTypeEnum(): ProviderServiceType
    {
        return ProviderServiceType::tryFrom((string) $this->service_type) ?? ProviderServiceType::OTHER;
    }

    public function templateView(): string
    {
        return $this->serviceTypeEnum()->templateView();
    }

    public function getPublicPaymentUrlAttribute(): string
    {
        return route('provider-pay.show', $this->public_token);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'paid'      => 'مدفوعة ومؤكدة',
            'failed'    => 'فشلت العملية',
            'cancelled' => 'ملغاة',
            default     => 'بانتظار الدفع',
        };
    }

    public function paymentMethodCleanLabel(): string
    {
        return match ($this->payment_method) {
            'tabby'     => 'تابي (Tabby)',
            'tamara'    => 'تمارا (Tamara)',
            'apple_pay' => 'Apple Pay',
            'standard'  => 'بطاقة مدى / فيزا / ماستركارد',
            'cash'      => 'كاش (نقداً)',
            default     => 'الدفع الإلكتروني (جميع الوسائل)',
        };
    }

    public function paymentTypeLabel(): ?string
    {
        return match ($this->payment_type) {
            'full'    => 'مدفوع بالكامل',
            'partial' => 'دفع جزئي',
            default   => null,
        };
    }

    public function effectiveAgreedAmount(): float
    {
        $agreed = round((float) $this->agreed_amount, 2);
        return $agreed > 0 ? $agreed : round((float) $this->amount, 2);
    }

    public function effectiveRemainingAmount(): float
    {
        $agreed  = $this->effectiveAgreedAmount();
        $deposit = round((float) $this->deposit_amount, 2);
        $paid    = round((float) $this->paid_previously, 2);
        if ((float) $this->remaining_amount > 0 || $paid > 0 || $deposit > 0) {
            return max(0.0, round(($agreed + $deposit) - $paid, 2));
        }
        return round((float) $this->amount, 2);
    }

    public function calculateTotalForMethod(string $method): array
    {
        $base   = round((float) $this->amount, 2);
        $feePct = in_array($method, ['standard', 'apple_pay', 'tabby', 'tamara'], true)
            ? Setting::getFeePercentage($method)
            : 0.00;
        $feeAmt = $feePct > 0 ? round(($base * $feePct) / 100, 2) : 0.00;
        $total  = round($base + $feeAmt, 2);

        return [
            'base'           => $base,
            'fee_percentage' => $feePct,
            'fee_amount'     => $feeAmt,
            'total'          => $total,
        ];
    }
}
