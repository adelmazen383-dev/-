<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create()
    {
        if (Auth::guard('provider')->check()) {
            return redirect()->route('provider.dashboard');
        }

        return response()
            ->view('auth.login')
            ->header('Cache-Control', 'no-cache, no-store, max-age=0, must-revalidate')
            ->header('Pragma', 'no-cache')
            ->header('Expires', 'Sun, 02 Jan 1990 00:00:00 GMT');
    }

    /**
     * Handle an incoming authentication request (Unified for Admin/Staff and Service Providers).
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $guard = $request->authenticateUnified();

        $request->session()->regenerate();

        if ($guard === 'provider') {
            $provider = Auth::guard('provider')->user();
            $request->session()->put('auth_provider_session_version', (int) ($provider?->session_version ?? 1));
            return redirect()->intended(route('provider.dashboard', absolute: false))
                ->with('success', 'أهلاً بك يا ' . ($provider?->name ?? '') . '!');
        }

        $user = Auth::guard('web')->user();
        $request->session()->put('auth_web_session_version', (int) ($user?->session_version ?? 1));

        if ($user && $user->hasRole('admin')) {
            return redirect()->intended(route('dashboard', absolute: false));
        }

        return redirect()->intended(route('contracts.index', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect()->route('login')
            ->with('success', 'تم تسجيل الخروج بنجاح.');
    }
}
