<?php

namespace App\Providers;

use App\Models\Contract;
use App\Models\ProviderInvoice;
use App\Models\ProviderSubscriptionOrder;
use App\Models\ServiceProvider as ServiceProviderModel;
use App\Observers\ContractObserver;
use App\Policies\ContractPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Register the observer so every status change is automatically logged
        Contract::observe(ContractObserver::class);

        // Register the contract policy
        Gate::policy(Contract::class, ContractPolicy::class);

        // ─── Distributed Cache-Backed (Redis in prod) Rate Limiters ───
        $this->configureRateLimiters();

        // ─── Automatic Redis Cache Invalidation on Writes ───
        $clearCoreDashboard = static function (): void {
            Cache::forget('dashboard_stats');
            Cache::forget('dashboard_monthly_chart');
        };
        Contract::saved($clearCoreDashboard);
        Contract::deleted($clearCoreDashboard);

        $clearProviderAdminCache = static function (): void {
            Cache::forget('admin.pending_accounts_count');
            Cache::forget('admin.providers.dashboard_metrics');
            Cache::forget(\App\Services\WhatsAppHealthMonitorService::CACHE_ALERT_COUNTS);
        };
        ServiceProviderModel::saved($clearProviderAdminCache);
        ServiceProviderModel::deleted($clearProviderAdminCache);
        ProviderInvoice::saved($clearProviderAdminCache);
        ProviderInvoice::deleted($clearProviderAdminCache);
        ProviderSubscriptionOrder::saved($clearProviderAdminCache);
    }

    private function configureRateLimiters(): void
    {
        // Login: max 5 attempts per 15 minutes per email+IP (and 20/15m per IP)
        RateLimiter::for('auth-login', function (Request $request) {
            $email = strtolower(trim((string) $request->input('email', '')));
            $ip    = (string) $request->ip();

            return [
                Limit::perMinutes(15, 5)->by('auth-login:acct:' . sha1($email . '|' . $ip)),
                Limit::perMinutes(15, 20)->by('auth-login:ip:' . $ip),
            ];
        });

        // Registration: max 5 attempts per 15 minutes per IP
        RateLimiter::for('auth-register', function (Request $request) {
            return Limit::perMinutes(15, 5)->by('auth-register:ip:' . $request->ip());
        });

        // Forgot Password: dual distributed limits — max 3/hour per email AND max 10/hour per IP
        RateLimiter::for('auth-forgot-password', function (Request $request) {
            $email = strtolower(trim((string) ($request->input('email') ?: $request->input('identifier', ''))));
            $ip    = (string) $request->ip();

            $limits = [
                Limit::perHour(10)->by('auth-forgot:ip:' . $ip),
            ];

            if ($email !== '') {
                $limits[] = Limit::perHour(3)->by('auth-forgot:email:' . sha1($email));
            }

            return $limits;
        });

        // Password Reset submission: max 5 attempts per 15 minutes per IP
        RateLimiter::for('auth-reset-password', function (Request $request) {
            return Limit::perMinutes(15, 5)->by('auth-reset:ip:' . $request->ip());
        });

        // Attendance verification code submission: max 10 per 15 minutes per provider+invoice and 30 per IP
        RateLimiter::for('attendance-verify', function (Request $request) {
            $providerId = (string) ($request->user('provider')?->id ?? 'guest');
            $invoice    = $request->route('invoice');
            $invoiceKey = is_object($invoice) ? (string) ($invoice->id ?? '') : (string) $invoice;
            $ip         = (string) $request->ip();

            return [
                Limit::perMinutes(15, 10)->by("att-verify:p{$providerId}:i{$invoiceKey}"),
                Limit::perMinutes(15, 30)->by("att-verify:ip:{$ip}"),
            ];
        });
    }
}
