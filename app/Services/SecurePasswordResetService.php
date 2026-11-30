<?php

namespace App\Services;

use App\Jobs\ProcessPasswordResetRequestJob;
use App\Models\SecurePasswordResetToken;
use App\Models\ServiceProvider;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

/**
 * Production-hardened Password Reset Service for both Admin (`web`) and Service Providers (`provider`).
 *
 * Security Guarantees:
 * - Zero Email Enumeration & Zero Timing Side-Channels (HTTP layer dispatches job immediately in constant time).
 * - 256-bit CSPRNG tokens (`bin2hex(random_bytes(32))`) — NEVER guessable 6-digit codes.
 * - Tokens stored exclusively as SHA-256 hashes (`token_hash`) — plaintext is never persisted or logged.
 * - Strict 15-minute TTL + atomic single-use burn (`lockForUpdate`).
 * - Argon2id password hashing + atomic global revocation of ALL active sessions & remember tokens across all devices.
 */
class SecurePasswordResetService
{
    public const UNIFIED_RESPONSE_MESSAGE = 'إذا كان هذا البريد الإلكتروني مسجلاً لدينا، فقد تم إرسال رابط إعادة تعيين كلمة المرور إلى بريدك الإلكتروني خلال لحظات.';

    /**
     * Enqueue password reset processing asynchronously so the HTTP response
     * returns in constant time (~15-30ms) regardless of whether the email exists.
     */
    public function enqueueResetRequest(string $guard, string $email, ?string $ip = null): void
    {
        $normalizedEmail = strtolower(trim($email));

        ProcessPasswordResetRequestJob::dispatch($guard, $normalizedEmail, $ip);
    }

    /**
     * Issue a cryptographically secure 256-bit reset token for an account.
     * Stores ONLY its SHA-256 hash with a 15-minute TTL and invalidates prior unused tokens.
     * Returns the raw 64-hex token strictly in memory for outbound email delivery.
     */
    public function issueTokenForAccount(string $guard, int $authenticatableId, string $email, ?string $ip = null): string
    {
        $rawToken  = bin2hex(random_bytes(SecurePasswordResetToken::TOKEN_BYTES));
        $tokenHash = SecurePasswordResetToken::hashRawToken($rawToken);
        $emailHash = SecurePasswordResetToken::hashEmail($email);

        DB::transaction(function () use ($guard, $authenticatableId, $emailHash, $tokenHash, $ip) {
            // Invalidate any previous unused tokens for this account
            SecurePasswordResetToken::where('guard', $guard)
                ->where('authenticatable_id', $authenticatableId)
                ->whereNull('used_at')
                ->update(['used_at' => now()]);

            SecurePasswordResetToken::create([
                'guard'              => $guard,
                'authenticatable_id' => $authenticatableId,
                'email_hash'         => $emailHash,
                'token_hash'         => $tokenHash,
                'ip_address'         => $ip,
                'expires_at'         => now()->addMinutes(SecurePasswordResetToken::TTL_MINUTES),
                'created_at'         => now(),
            ]);
        });

        return $rawToken;
    }

    /**
     * Check whether a raw token string is structurally valid, unused, and unexpired.
     */
    public function findUsableToken(string $guard, string $rawToken): ?SecurePasswordResetToken
    {
        $clean = strtolower(trim($rawToken));
        if (! preg_match('/^[0-9a-f]{64}$/', $clean)) {
            return null;
        }

        $hash   = SecurePasswordResetToken::hashRawToken($clean);
        $record = SecurePasswordResetToken::where('guard', $guard)
            ->where('token_hash', $hash)
            ->first();

        if (! $record || ! hash_equals($record->token_hash, $hash)) {
            return null;
        }

        return $record->isUsable() ? $record : null;
    }

    /**
     * Atomically verify the 256-bit reset token, update the password with Argon2id,
     * burn the token (single-use), and revoke ALL active sessions & remember tokens globally.
     */
    public function consumeAndResetPassword(string $guard, string $rawToken, string $newPassword, ?string $ip = null): array
    {
        $clean = strtolower(trim($rawToken));
        if (! preg_match('/^[0-9a-f]{64}$/', $clean)) {
            return ['success' => false, 'error' => 'رابط إعادة تعيين كلمة المرور غير صالح أو منتهي الصلاحية.'];
        }

        $hash = SecurePasswordResetToken::hashRawToken($clean);

        return DB::transaction(function () use ($guard, $hash, $newPassword, $ip) {
            $record = SecurePasswordResetToken::where('guard', $guard)
                ->where('token_hash', $hash)
                ->lockForUpdate()
                ->first();

            if (! $record || ! hash_equals($record->token_hash, $hash)) {
                return ['success' => false, 'error' => 'رابط إعادة تعيين كلمة المرور غير صالح أو منتهي الصلاحية.'];
            }

            if ($record->used_at !== null) {
                return ['success' => false, 'error' => 'تم استخدام رابط إعادة التعيين هذا مسبقاً. يرجى طلب رابط جديد.'];
            }

            if ($record->isExpired()) {
                $record->update(['used_at' => now()]);
                return ['success' => false, 'error' => 'انتهت صلاحية رابط إعادة تعيين كلمة المرور (15 دقيقة). يرجى طلب رابط جديد.'];
            }

            $account = $guard === 'provider'
                ? ServiceProvider::find($record->authenticatable_id)
                : User::find($record->authenticatable_id);

            if (! $account || ! $account->is_active) {
                $record->update(['used_at' => now()]);
                return ['success' => false, 'error' => 'تعذر إكمال العملية لهذا الحساب.'];
            }

            // 1. Hash new password strictly with Argon2id
            $account->forceFill([
                'password' => Hash::driver('argon2id')->make($newPassword),
            ])->save();

            // 2. Atomically revoke ALL active sessions & remember tokens across ALL devices
            $account->revokeAllSessions();

            // 3. Burn this token & invalidate all other unused reset tokens for this account (single-use)
            SecurePasswordResetToken::where('guard', $guard)
                ->where('authenticatable_id', $account->id)
                ->whereNull('used_at')
                ->update(['used_at' => now()]);

            Log::channel('security')->info('PASSWORD_RESET_COMPLETED_AND_SESSIONS_REVOKED', [
                'guard'      => $guard,
                'account_id' => $account->id,
                'ip'         => $ip,
            ]);

            return ['success' => true, 'account' => $account];
        });
    }
}
