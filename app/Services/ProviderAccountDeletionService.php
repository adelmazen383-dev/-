<?php

namespace App\Services;

use App\Models\MobileApiToken;
use App\Models\MobileDeviceToken;
use App\Models\ServiceProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Shared Service Provider permanent account deletion service complying with:
 * - Apple App Store Guideline 5.1.1(v) (In-App Account Deletion)
 * - Google Play User Data Policy (In-App + Public Web Account Deletion URL)
 * - KSA statutory financial/contract record-keeping (anonymized retention only when invoices/contracts exist)
 */
class ProviderAccountDeletionService
{
    /**
     * Permanently delete or irrevocably anonymize a verified ServiceProvider account.
     *
     * @return array{ok:bool, status:int, code?:string, mode?:string, message:string}
     */
    public function execute(ServiceProvider $provider, string $currentPassword, string $channel = 'mobile_api', ?string $ip = null): array
    {
        if (! Hash::check($currentPassword, $provider->password)) {
            return [
                'ok'      => false,
                'status'  => 422,
                'code'    => 'invalid_password',
                'message' => 'كلمة المرور الحالية غير صحيحة.',
            ];
        }

        if ((float) $provider->wallet_balance > 0.009) {
            $balance = number_format((float) $provider->wallet_balance, 2);

            return [
                'ok'      => false,
                'status'  => 422,
                'code'    => 'unsettled_wallet_balance',
                'message' => "لديك رصيد مستحق في محفظتك بقيمة {$balance} ر.س. يرجى تسوية رصيد المحفظة مع الإدارة قبل إتمام حذف الحساب نهائياً.",
            ];
        }

        $heldBalance = $provider->heldBalance();
        if ($heldBalance > 0.009) {
            $heldFormatted = number_format($heldBalance, 2);

            return [
                'ok'      => false,
                'status'  => 422,
                'code'    => 'unsettled_held_balance',
                'message' => "لديك مبالغ معلقة بانتظار رمز التحقق بقيمة {$heldFormatted} ر.س. يرجى إنهاء تسويتها قبل حذف الحساب نهائياً.",
            ];
        }

        $providerId = (int) $provider->id;

        $docColumns = [
            'national_id_front_path',
            'national_id_back_path',
            'tourism_license_path',
            'commercial_doc_path',
            'photography_license_path',
        ];
        $docPathsToDelete = [];
        foreach ($docColumns as $col) {
            if (! empty($provider->{$col})) {
                $docPathsToDelete[] = (string) $provider->{$col};
            }
        }

        $hasStatutoryRecords = $provider->invoices()->exists()
            || $provider->contracts()->exists()
            || $provider->walletTransactions()->exists()
            || $provider->subscriptions()->exists()
            || $provider->subscriptionOrders()->exists();

        $mode = DB::transaction(function () use ($provider, $providerId, $hasStatutoryRecords) {
            if (Schema::hasTable('mobile_api_tokens')) {
                MobileApiToken::where('guard', 'provider')
                    ->where('authenticatable_id', $providerId)
                    ->delete();
            }

            if (Schema::hasTable('mobile_device_tokens')) {
                MobileDeviceToken::where('guard', 'provider')
                    ->where('authenticatable_id', $providerId)
                    ->delete();
            }

            if (Schema::hasTable('provider_appointments')) {
                $provider->appointments()->delete();
            }
            if (Schema::hasTable('provider_password_otps')) {
                $provider->passwordOtps()->delete();
            }

            if (! $hasStatutoryRecords) {
                $provider->delete();
                return 'purged';
            }

            $provider->forceFill([
                'name'                     => 'حساب محذوف',
                'business_name'            => 'حساب محذوف',
                'email'                    => "deleted-{$providerId}-" . Str::lower(Str::random(8)) . '@deleted.thiqa.invalid',
                'phone'                    => "DEL-{$providerId}-" . random_int(1000, 9999),
                'password'                 => Hash::driver('argon2id')->make(Str::random(64)),
                'property_kind'            => null,
                'custom_service_name'      => null,
                'service_description'      => null,
                'city'                     => null,
                'commercial_register'      => null,
                'national_id_number'       => null,
                'national_id_front_path'   => null,
                'national_id_back_path'    => null,
                'tourism_license_path'     => null,
                'commercial_doc_path'      => null,
                'photography_license_path' => null,
                'bank_name'                => null,
                'bank_account_name'        => null,
                'iban'                     => null,
                'bank_owner_confirmed'     => false,
                'is_active'                => false,
                'approval_status'          => 'rejected',
                'subscription_status'      => 'inactive',
                'rejection_reason'         => 'تم حذف الحساب بناءً على طلب صاحب الحساب.',
            ])->save();

            $provider->revokeAllSessions();

            return 'anonymized';
        });

        foreach ($docPathsToDelete as $path) {
            if (! str_contains($path, '..') && Storage::disk('local')->exists($path)) {
                Storage::disk('local')->delete($path);
            }
        }
        $providerDir = "provider-documents/{$providerId}";
        if (Storage::disk('local')->exists($providerDir) && empty(Storage::disk('local')->allFiles($providerDir))) {
            Storage::disk('local')->deleteDirectory($providerDir);
        }

        Cache::forget('admin.pending_accounts_count');
        Cache::forget('admin.providers.dashboard_metrics');

        Log::channel('security')->info('PROVIDER_ACCOUNT_DELETED', [
            'provider_id' => $providerId,
            'channel'     => $channel,
            'mode'        => $mode,
            'ip'          => $ip,
        ]);

        return [
            'ok'      => true,
            'status'  => 200,
            'mode'    => $mode,
            'message' => $mode === 'purged'
                ? 'تم حذف حسابك وجميع بياناتك ووثائقك نهائياً من منصة ثقة.'
                : 'تم حذف حسابك وإزالة جميع بياناتك الشخصية ووثائقك نهائياً. تم الاحتفاظ بالسجلات المالية والعقود السابقة بصيغة مجهّلة الهوية وفق الأنظمة.',
        ];
    }
}
