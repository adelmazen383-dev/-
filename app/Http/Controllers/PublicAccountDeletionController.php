<?php

namespace App\Http\Controllers;

use App\Models\ServiceProvider;
use App\Services\ProviderAccountDeletionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Public Web Account & Data Deletion endpoint required by Google Play Data Safety Policy
 * (`https://thiqa.me/delete-account`) so users can delete their account even after uninstalling the app.
 */
class PublicAccountDeletionController extends Controller
{
    public function show(): View
    {
        return view('public.delete-account');
    }

    public function destroy(Request $request, ProviderAccountDeletionService $deletionService): RedirectResponse
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email', ''))),
        ]);

        $validated = $request->validate([
            'email'            => ['required', 'string', 'email', 'max:255'],
            'password'         => ['required', 'string', 'max:255'],
            'confirm_deletion' => ['accepted'],
        ], [
            'email.required'            => 'يرجى إدخال البريد الإلكتروني المسجل.',
            'email.email'               => 'يرجى إدخال بريد إلكتروني صحيح.',
            'password.required'         => 'يرجى إدخال كلمة المرور الحالية لتأكيد هويتك.',
            'confirm_deletion.accepted' => 'يرجى تأكيد الموافقة على الحذف النهائي للحساب.',
        ]);

        $provider = ServiceProvider::where('email', $validated['email'])->first();

        if (! $provider) {
            return back()
                ->withInput(['email' => $validated['email']])
                ->withErrors(['email' => 'بيانات الدخول غير صحيحة. يرجى التأكد من البريد الإلكتروني وكلمة المرور.']);
        }

        $result = $deletionService->execute($provider, $validated['password'], 'web_public', $request->ip());

        if (! $result['ok']) {
            $field = ($result['code'] ?? '') === 'invalid_password' ? 'password' : 'email';
            return back()
                ->withInput(['email' => $validated['email']])
                ->withErrors([$field => $result['message']]);
        }

        if (Auth::guard('provider')->check() && (int) Auth::guard('provider')->id() === (int) $provider->id) {
            Auth::guard('provider')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()
            ->route('account.delete.show')
            ->with('deletion_success', $result['message']);
    }
}
