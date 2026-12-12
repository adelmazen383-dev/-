<?php

namespace App\Models;

use App\Enums\ProviderServiceType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class ServiceProvider extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $table = 'service_providers';

    protected $fillable = [
        'name',
        'business_name',
        'email',
        'phone',
        'password',
        'service_type',
        'property_kind',
        'custom_service_name',
        'service_description',
        'city',
        'commercial_register',
        'national_id_number',
        'national_id_front_path',
        'national_id_back_path',
        'tourism_license_path',
        'commercial_doc_path',
        'photography_license_path',
        'bank_name',
        'bank_account_name',
        'iban',
        'bank_owner_confirmed',
        'is_active',
        'approval_status',
        'approved_by',
        'approved_at',
        'rejection_reason',
        'subscription_status',
        'subscription_starts_at',
        'subscription_ends_at',
        'is_on_trial',
        'trial_used_at',
        'wallet_balance',
        'total_earned',
        'total_settled',
        'last_login_at',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password'               => 'hashed',
            'is_active'              => 'boolean',
            'approved_at'            => 'datetime',
            'bank_owner_confirmed'   => 'boolean',
            'subscription_starts_at' => 'datetime',
            'subscription_ends_at'   => 'datetime',
            'is_on_trial'            => 'boolean',
            'trial_used_at'          => 'datetime',
            'last_login_at'          => 'datetime',
            'wallet_balance'         => 'decimal:2',
            'total_earned'           => 'decimal:2',
            'total_settled'          => 'decimal:2',
            'session_version'        => 'integer',
        ];
    }

    /**
     * Atomically invalidate all active sessions and remember tokens across all devices.
     */
    public function revokeAllSessions(): void
    {
        $nextVersion = ((int) ($this->session_version ?? 1)) + 1;

        $this->forceFill([
            'session_version' => $nextVersion,
            'remember_token'  => \Illuminate\Support\Str::random(60),
        ])->save();
    }

    /* ── Relationships ── */

    public function invoices(): HasMany
    {
        return $this->hasMany(ProviderInvoice::class, 'service_provider_id');
    }

    /**
     * Sum of paid invoice amounts currently held awaiting customer attendance verification code.
     */
    public function heldBalance(): float
    {
        return round((float) $this->invoices()->heldBalance()->sum('amount'), 2);
    }

    /**
     * Count of paid invoices currently held awaiting attendance verification code.
     */
    public function heldInvoicesCount(): int
    {
        return (int) $this->invoices()->heldBalance()->count();
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(ProviderSubscription::class, 'service_provider_id');
    }

    public function subscriptionOrders(): HasMany
    {
        return $this->hasMany(ProviderSubscriptionOrder::class, 'service_provider_id');
    }

    public function walletTransactions(): HasMany
    {
        return $this->hasMany(ProviderWalletTransaction::class, 'service_provider_id');
    }

    public function passwordOtps(): HasMany
    {
        return $this->hasMany(ProviderPasswordOtp::class, 'service_provider_id');
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(ProviderContract::class, 'service_provider_id');
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(ProviderAppointment::class, 'service_provider_id');
    }

    /**
     * Upcoming appointments occurring within the next 48 hours (ordered soonest first).
     */
    public function upcomingRemindersWithin48Hours()
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('provider_appointments')) {
            return collect();
        }

        $now = now();

        return $this->appointments()
            ->where('status', ProviderAppointment::STATUS_UPCOMING)
            ->whereBetween('appointment_at', [$now, $now->copy()->addHours(48)])
            ->orderBy('appointment_at')
            ->get();
    }

    public function approvedByAdmin()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /* ── Account Approval Helpers (Admin KYC Gate) ── */

    public function isAccountApproved(): bool
    {
        return $this->is_active && $this->approval_status === 'approved';
    }

    public function isAccountPending(): bool
    {
        return ($this->approval_status ?: 'pending') === 'pending';
    }

    public function isAccountRejected(): bool
    {
        return $this->approval_status === 'rejected';
    }

    public function approvalStatusLabel(): string
    {
        return match ($this->approval_status ?: 'pending') {
            'approved' => 'حساب معتمد ومفعّل',
            'rejected' => 'مرفوض من الإدارة',
            default    => 'بانتظار اعتماد الإدارة',
        };
    }

    /**
     * Provider can issue invoices and contracts ONLY when BOTH:
     * 1. Their account/documents have been approved by Admin (`approval_status === 'approved'`)
     * 2. They have an active paid subscription (`hasActiveSubscription() === true`)
     */
    public function canOperate(): bool
    {
        return $this->isAccountApproved() && $this->hasActiveSubscription();
    }

    /* ── Service Type Helpers ── */

    public function isServicedSuites(): bool
    {
        return $this->service_type === ProviderServiceType::SERVICED_SUITES->value;
    }

    public function serviceTypeEnum(): ProviderServiceType
    {
        return ProviderServiceType::tryFrom((string) $this->service_type) ?? ProviderServiceType::OTHER;
    }

    public function getServiceTypeLabelAttribute(): string
    {
        $enum = $this->serviceTypeEnum();
        if ($enum === ProviderServiceType::OTHER && !empty($this->custom_service_name)) {
            return $enum->label() . ' — ' . $this->custom_service_name;
        }
        return $enum->label();
    }

    /* ── Subscription Helpers ── */

    public function hasActiveSubscription(): bool
    {
        return $this->is_active
            && $this->subscription_status === 'active'
            && $this->subscription_ends_at !== null
            && $this->subscription_ends_at->isFuture();
    }

    public function isOnFreeTrial(): bool
    {
        return $this->hasActiveSubscription() && (bool) $this->is_on_trial;
    }

    public function hasUsedFreeTrial(): bool
    {
        return $this->trial_used_at !== null;
    }

    public function isFreeTrialExpired(): bool
    {
        return (bool) $this->is_on_trial && $this->effectiveSubscriptionStatus() === 'expired';
    }

    public function effectiveSubscriptionStatus(): string
    {
        if (!$this->is_active || $this->subscription_status === 'suspended') {
            return 'suspended';
        }
        if ($this->subscription_status === 'active' && $this->subscription_ends_at !== null) {
            return $this->subscription_ends_at->isFuture() ? 'active' : 'expired';
        }
        if ($this->subscription_ends_at !== null && $this->subscription_ends_at->isPast()) {
            return 'expired';
        }
        return 'inactive';
    }

    public function subscriptionStatusLabel(): string
    {
        if ($this->isOnFreeTrial()) {
            return 'فترة تجريبية مجانية';
        }

        if ($this->isFreeTrialExpired()) {
            return 'انتهت الفترة التجريبية';
        }

        return match ($this->effectiveSubscriptionStatus()) {
            'active'    => 'نشط',
            'expired'   => 'منتهي الاشتراك',
            'suspended' => 'موقوف',
            default     => 'غير مشترك',
        };
    }

    public function subscriptionDaysRemaining(): int
    {
        if (!$this->hasActiveSubscription()) {
            return 0;
        }
        return max(0, (int) now()->diffInDays($this->subscription_ends_at, false));
    }

    /* ── Uploaded KYC Documents Helper ── */

    public function uploadedDocuments(): array
    {
        $map = [
            'national_id_front'   => ['label' => 'الهوية الوطنية (الوجه الأمامي)', 'path' => $this->national_id_front_path],
            'national_id_back'    => ['label' => 'الهوية الوطنية (الوجه الخلفي)', 'path' => $this->national_id_back_path],
            'tourism_license'     => ['label' => 'رخصة السياحة', 'path' => $this->tourism_license_path],
            'commercial_doc'      => ['label' => 'وثيقة العمل الحر / السجل التجاري', 'path' => $this->commercial_doc_path],
            'photography_license' => ['label' => 'ترخيص التصوير', 'path' => $this->photography_license_path],
        ];

        $out = [];
        foreach ($map as $key => $info) {
            if (!empty($info['path'])) {
                $info['is_image'] = \App\Services\ProviderDocumentService::isImage($info['path']);
                $info['is_pdf']   = \App\Services\ProviderDocumentService::isPdf($info['path']);
                $out[$key] = $info;
            }
        }
        return $out;
    }

    public function documentPathForKey(string $key): ?string
    {
        return match ($key) {
            'national_id_front'   => $this->national_id_front_path,
            'national_id_back'    => $this->national_id_back_path,
            'tourism_license'     => $this->tourism_license_path,
            'commercial_doc'      => $this->commercial_doc_path,
            'photography_license' => $this->photography_license_path,
            default               => null,
        };
    }

    /* ── Privacy / Display Helpers ── */

    public function maskedEmail(): string
    {
        $email = (string) $this->email;
        if (!str_contains($email, '@')) {
            return '***';
        }
        [$local, $domain] = explode('@', $email, 2);
        $visible = mb_substr($local, 0, min(2, mb_strlen($local)));
        return $visible . str_repeat('*', max(3, mb_strlen($local) - 2)) . '@' . $domain;
    }

    public static function normalizePhone(string $phone): string
    {
        $arabicIndic = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩', '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $western     = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $phone = str_replace($arabicIndic, $western, $phone);

        $digits = preg_replace('/[^0-9]/', '', $phone) ?? '';
        if (str_starts_with($digits, '00966')) {
            $digits = '0' . substr($digits, 5);
        } elseif (str_starts_with($digits, '966') && strlen($digits) === 12) {
            $digits = '0' . substr($digits, 3);
        } elseif (str_starts_with($digits, '5') && strlen($digits) === 9) {
            $digits = '0' . $digits;
        }
        return $digits;
    }

    /**
     * Validate that a phone number is a valid Saudi mobile number (05xxxxxxxx).
     */
    public static function isValidSaudiPhone(string $phone): bool
    {
        return preg_match('/^05[0-9]{8}$/', self::normalizePhone($phone)) === 1;
    }
}
