<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\SecurePasswordResetService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules;
use Illuminate\View\View;

class NewPasswordController extends Controller
{
    public function __construct(private SecurePasswordResetService $resetService)
    {
    }

    /**
     * Display the password reset view.
     */
    public function create(Request $request): View
    {
        $token  = (string) $request->route('token');
        $usable = $this->resetService->findUsableToken('web', $token);

        return view('auth.reset-password', [
            'request'    => $request,
            'token'      => $token,
            'tokenValid' => $usable !== null,
        ]);
    }

    /**
     * Verify 256-bit hashed single-use token, update password with Argon2id,
     * and atomically revoke all existing sessions & remember tokens globally.
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'token'    => ['required', 'string', 'size:64'],
            'password' => ['required', 'confirmed', Rules\Password::min(8)],
        ], [
            'token.required'     => 'رابط إعادة التعيين غير صالح.',
            'token.size'         => 'رابط إعادة التعيين غير صالح.',
            'password.required'  => 'يرجى إدخال كلمة المرور الجديدة.',
            'password.confirmed' => 'تأكيد كلمة المرور غير مطابق.',
            'password.min'       => 'كلمة المرور يجب أن لا تقل عن 8 أحرف.',
        ]);

        $result = $this->resetService->consumeAndResetPassword(
            'web',
            $validated['token'],
            $validated['password'],
            $request->ip()
        );

        if (! $result['success']) {
            if ($request->expectsJson() || $request->wantsJson()) {
                return response()->json(['message' => $result['error']], 422);
            }
            return back()->withErrors(['token' => $result['error']]);
        }

        event(new PasswordReset($result['account']));

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'message' => 'تم تحديث كلمة المرور بنجاح وإنهاء جميع الجلسات السابقة.',
            ], 200);
        }

        return redirect()->route('login')
            ->with('status', 'تم تحديث كلمة المرور بنجاح وإنهاء جميع الجلسات السابقة. يمكنك الآن تسجيل الدخول.');
    }
}
