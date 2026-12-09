<?php

namespace App\Services;

use App\Models\ProviderSubscription;
use App\Models\ServiceProvider;
use Illuminate\Support\Facades\DB;

class ProviderSubscriptionService
{
    public const FREE_TRIAL_REFERENCE = 'FREE-TRIAL-1M';
    public const FREE_TRIAL_PLAN_NAME = 'الشهر الأول مجاني (فترة تجريبية)';

    /**
     * Activate or extend a paid/manual subscription for a service provider.
     * If the provider is currently on an active free trial or active paid subscription,
     * the new paid duration extends seamlessly from the current end date (zero lost days)
     * and clears `is_on_trial` immediately.
     */
    public function activate(
        ServiceProvider $provider,
        ?int $adminId = null,
        int $months = 1,
        float $amount = 0.00,
        ?string $reference = null,
        ?string $notes = null,
        ?string $customPlanName = null
    ): ProviderSubscription {
        $months = max(1, min(24, $months));

        return DB::transaction(function () use ($provider, $adminId, $months, $amount, $reference, $notes, $customPlanName) {
            $locked = ServiceProvider::whereKey($provider->id)
                ->lockForUpdate()
                ->firstOrFail();

            // If currently active and unexpired, extend seamlessly from current end date
            $startsAt = ($locked->hasActiveSubscription() && $locked->subscription_ends_at)
                ? $locked->subscription_ends_at->copy()
                : now();

            $endsAt = $startsAt->copy()->addMonths($months);

            $planLabel = $customPlanName ?: ($months === 1
                ? 'اشتراك شهري (شهر واحد)'
                : "اشتراك ({$months} أشهر)");

            $subscription = ProviderSubscription::create([
                'service_provider_id' => $locked->id,
                'plan_name'           => $planLabel,
                'duration_months'     => $months,
                'amount'              => round($amount, 2),
                'starts_at'           => $startsAt,
                'ends_at'             => $endsAt,
                'status'              => 'active',
                'payment_reference'   => $reference,
                'notes'               => $notes,
                'activated_by'        => $adminId,
            ]);

            $locked->update([
                'is_active'              => true,
                'subscription_status'    => 'active',
                'subscription_starts_at' => $locked->subscription_starts_at && $locked->hasActiveSubscription()
                    ? $locked->subscription_starts_at
                    : $startsAt,
                'subscription_ends_at'   => $endsAt,
                'is_on_trial'            => false,
            ]);

            return $subscription;
        });
    }

    /**
     * Atomically grant a ONE-TIME 1-month free trial to a newly approved service provider.
     *
     * Guards against:
     * - Double-click / race conditions (row-level SELECT ... FOR UPDATE)
     * - Re-approving a previously rejected provider (`trial_used_at !== null`)
     * - Providers who already paid or had any prior subscription
     * - Multi-account abuse (another provider with the same phone, IBAN, or national ID already used a trial)
     */
    public function activateFreeTrial(ServiceProvider $provider, ?int $adminId = null): ?ProviderSubscription
    {
        return DB::transaction(function () use ($provider, $adminId) {
            $locked = ServiceProvider::whereKey($provider->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Strict single-trial guard: already used trial, already active, or already had any subscription
            if ($locked->trial_used_at !== null
                || $locked->hasActiveSubscription()
                || $locked->subscriptions()->exists()
            ) {
                return null;
            }

            // Anti-abuse duplicate identity check across other accounts that already used the free trial
            if ($this->hasDuplicateTrialIdentity($locked)) {
                return null;
            }

            $now    = now();
            $endsAt = $now->copy()->addMonth();

            $subscription = ProviderSubscription::create([
                'service_provider_id' => $locked->id,
                'plan_name'           => self::FREE_TRIAL_PLAN_NAME,
                'duration_months'     => 1,
                'amount'              => 0.00,
                'starts_at'           => $now,
                'ends_at'             => $endsAt,
                'status'              => 'active',
                'payment_reference'   => self::FREE_TRIAL_REFERENCE,
                'notes'               => 'الشهر الأول مجاني تجريبي تلقائياً لمقدم الخدمة الجديد عند اعتماد الحساب، وبعدها يلزم الاشتراك',
                'activated_by'        => $adminId,
            ]);

            $locked->update([
                'is_active'              => true,
                'subscription_status'    => 'active',
                'subscription_starts_at' => $now,
                'subscription_ends_at'   => $endsAt,
                'is_on_trial'            => true,
                'trial_used_at'          => $now,
            ]);

            return $subscription;
        });
    }

    private function hasDuplicateTrialIdentity(ServiceProvider $provider): bool
    {
        $phone = trim((string) $provider->phone);
        $iban  = strtoupper(preg_replace('/\s+/', '', (string) $provider->iban));
        $nid   = trim((string) $provider->national_id_number);

        if ($phone === '' && $iban === '' && $nid === '') {
            return false;
        }

        return ServiceProvider::query()
            ->where('id', '!=', $provider->id)
            ->whereNotNull('trial_used_at')
            ->where(function ($q) use ($phone, $iban, $nid) {
                if ($phone !== '') {
                    $q->orWhere('phone', $phone);
                }
                if ($iban !== '') {
                    $q->orWhere('iban', $iban);
                }
                if ($nid !== '') {
                    $q->orWhere('national_id_number', $nid);
                }
            })
            ->exists();
    }

    /**
     * Suspend/cancel a provider's active subscription so they cannot create new invoices.
     */
    public function suspend(ServiceProvider $provider, int $adminId, ?string $notes = null): void
    {
        DB::transaction(function () use ($provider, $notes) {
            $locked = ServiceProvider::whereKey($provider->id)
                ->lockForUpdate()
                ->firstOrFail();

            ProviderSubscription::where('service_provider_id', $locked->id)
                ->where('status', 'active')
                ->update([
                    'status' => 'cancelled',
                    'notes'  => $notes ?: 'تم إيقاف الاشتراك من قبل الإدارة',
                ]);

            $locked->update([
                'subscription_status' => 'suspended',
            ]);
        });
    }
}
