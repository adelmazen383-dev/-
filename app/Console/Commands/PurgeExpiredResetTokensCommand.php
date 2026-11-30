<?php

namespace App\Console\Commands;

use App\Models\SecurePasswordResetToken;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PurgeExpiredResetTokensCommand extends Command
{
    protected $signature = 'auth:purge-expired-reset-tokens';

    protected $description = 'Purge expired and old consumed password reset tokens to prevent database bloat.';

    public function handle(): int
    {
        $deletedSecure = 0;
        if (Schema::hasTable('secure_password_reset_tokens')) {
            $deletedSecure = SecurePasswordResetToken::purgeExpired();
        }

        $deletedLegacy = 0;
        if (Schema::hasTable('password_reset_tokens')) {
            $deletedLegacy = DB::table('password_reset_tokens')
                ->where('created_at', '<', now()->subMinutes(SecurePasswordResetToken::TTL_MINUTES))
                ->delete();
        }

        $deletedOtps = 0;
        if (Schema::hasTable('provider_password_otps')) {
            $deletedOtps = DB::table('provider_password_otps')
                ->where('expires_at', '<', now())
                ->delete();
        }

        $this->info("Purged tokens: secure={$deletedSecure}, legacy={$deletedLegacy}, otp={$deletedOtps}");

        return self::SUCCESS;
    }
}
