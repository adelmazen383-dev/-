<?php

namespace App\Http\Middleware;

use App\Models\MobileApiToken;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class AuthenticateMobileToken
{
    /**
     * Authenticate Bearer token from `mobile_api_tokens`.
     *
     * Usage:
     *   - `mobile.auth`          -> allows either 'provider' or 'web'
     *   - `mobile.auth:provider` -> requires ServiceProvider
     *   - `mobile.auth:web`      -> requires Staff or Admin User
     *   - `mobile.auth:admin`    -> requires User with Spatie `admin` role
     */
    public function handle(Request $request, Closure $next, ?string $requiredScope = null)
    {
        $plainToken = $request->bearerToken();
        if (! is_string($plainToken) || trim($plainToken) === '') {
            return response()->json([
                'message' => 'غير مصرح بالوصول. يرجى تسجيل الدخول أولاً.',
                'code'    => 'UNAUTHENTICATED',
            ], 401);
        }

        $token = MobileApiToken::findActiveByPlainToken($plainToken);
        if (! $token) {
            return response()->json([
                'message' => 'انتهت صلاحية الجلسة أو رمز الدخول غير صالح. يرجى تسجيل الدخول مجدداً.',
                'code'    => 'TOKEN_INVALID',
            ], 401);
        }

        $account = $token->resolveAccount();
        if (! $account) {
            $token->revoke();

            return response()->json([
                'message' => 'الحساب غير موجود. يرجى تسجيل الدخول مجدداً.',
                'code'    => 'ACCOUNT_NOT_FOUND',
            ], 401);
        }

        if (! $account->is_active) {
            return response()->json([
                'message' => 'تم إيقاف هذا الحساب مؤقتاً من قبل الإدارة. يرجى التواصل مع الدعم.',
                'code'    => 'ACCOUNT_SUSPENDED',
            ], 403);
        }

        // Enforce instant global revocation whenever password is reset or changed
        $expectedVersion = (int) ($account->session_version ?? 1);
        if ((int) $token->session_version_snapshot !== $expectedVersion) {
            $token->revoke();

            Log::channel('security')->info('REVOKED_MOBILE_TOKEN_TERMINATED', [
                'guard'      => $token->guard,
                'account_id' => $account->id,
                'ip'         => $request->ip(),
            ]);

            return response()->json([
                'message' => 'تم إنهاء الجلسة بعد تحديث كلمة المرور. يرجى تسجيل الدخول مجدداً.',
                'code'    => 'SESSION_REVOKED',
            ], 401);
        }

        // Enforce guard / role scope
        if ($requiredScope === 'provider' && $token->guard !== 'provider') {
            return response()->json([
                'message' => 'هذه الخدمة متاحة حصرياً لحسابات مقدمي الخدمات.',
                'code'    => 'FORBIDDEN_GUARD',
            ], 403);
        }

        if ($requiredScope === 'web' && $token->guard !== 'web') {
            return response()->json([
                'message' => 'هذه الخدمة متاحة حصرياً للإدارة والموظفين.',
                'code'    => 'FORBIDDEN_GUARD',
            ], 403);
        }

        if ($requiredScope === 'admin') {
            if ($token->guard !== 'web' || ! ($account instanceof User) || ! $account->hasRole('admin')) {
                return response()->json([
                    'message' => 'هذه الصلاحية محصورة بمدير النظام فقط.',
                    'code'    => 'FORBIDDEN_ROLE',
                ], 403);
            }
        }

        // Touch last_used_at lazily (max once every 5 minutes to avoid DB write churn)
        if (! $token->last_used_at || $token->last_used_at->lt(now()->subMinutes(5))) {
            $token->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        Auth::guard($token->guard)->setUser($account);
        $request->setUserResolver(static fn () => $account);
        $request->attributes->set('mobile_token', $token);
        $request->attributes->set('mobile_guard', $token->guard);

        return $next($request);
    }
}
