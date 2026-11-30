<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Enforces instant global session revocation across all devices/browsers
 * whenever a user's or service provider's `session_version` is incremented
 * (e.g., immediately upon Password Reset or Password Change).
 */
class EnsureSessionVersionValid
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->hasSession()) {
            return $next($request);
        }

        $session = $request->session();

        // 1. Verify Admin / Staff (`web`) guard session version
        if (Auth::guard('web')->check()) {
            $user     = Auth::guard('web')->user();
            $expected = (int) ($user->session_version ?? 1);

            if ($session->has('auth_web_session_version')) {
                if ((int) $session->get('auth_web_session_version') !== $expected) {
                    Log::channel('security')->info('REVOKED_WEB_SESSION_TERMINATED', [
                        'user_id' => $user->id,
                        'ip'      => $request->ip(),
                    ]);

                    Auth::guard('web')->logout();
                    $session->invalidate();
                    $session->regenerateToken();

                    if ($request->expectsJson()) {
                        return response()->json(['message' => 'تم إنهاء الجلسة بعد تحديث كلمة المرور. يرجى تسجيل الدخول مجدداً.'], 401);
                    }

                    return redirect()->route('login')
                        ->with('warning', 'تم إنهاء الجلسة تلقائياً بعد تحديث كلمة المرور. يرجى تسجيل الدخول مجدداً.');
                }
            } else {
                $session->put('auth_web_session_version', $expected);
            }
        }

        // 2. Verify Service Provider (`provider`) guard session version
        if (Auth::guard('provider')->check()) {
            $provider = Auth::guard('provider')->user();
            $expected = (int) ($provider->session_version ?? 1);

            if ($session->has('auth_provider_session_version')) {
                if ((int) $session->get('auth_provider_session_version') !== $expected) {
                    Log::channel('security')->info('REVOKED_PROVIDER_SESSION_TERMINATED', [
                        'provider_id' => $provider->id,
                        'ip'          => $request->ip(),
                    ]);

                    Auth::guard('provider')->logout();
                    $session->invalidate();
                    $session->regenerateToken();

                    if ($request->expectsJson()) {
                        return response()->json(['message' => 'تم إنهاء الجلسة بعد تحديث كلمة المرور. يرجى تسجيل الدخول مجدداً.'], 401);
                    }

                    return redirect()->route('login')
                        ->with('warning', 'تم إنهاء الجلسة تلقائياً بعد تحديث كلمة المرور. يرجى تسجيل الدخول مجدداً.');
                }
            } else {
                $session->put('auth_provider_session_version', $expected);
            }
        }

        return $next($request);
    }
}
