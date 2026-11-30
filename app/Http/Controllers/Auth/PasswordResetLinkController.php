<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\SecurePasswordResetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    public function __construct(private SecurePasswordResetService $resetService)
    {
    }

    /**
     * Display the password reset link request view.
     */
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Constant-time, enumeration-safe password reset request handler.
     * Immediately enqueues lookup + 256-bit token issuance + email delivery in the background
     * and returns the EXACT same message and HTTP 200 (JSON) / unified status whether or not the email exists.
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email', ''))),
        ]);

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ], [
            'email.required' => 'يرجى إدخال البريد الإلكتروني.',
            'email.email'    => 'يرجى إدخال بريد إلكتروني صحيح.',
        ]);

        // Offload DB lookup, token generation, and SMTP sending asynchronously (eliminates timing attacks)
        $this->resetService->enqueueResetRequest('web', $validated['email'], $request->ip());

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'message' => SecurePasswordResetService::UNIFIED_RESPONSE_MESSAGE,
            ], 200);
        }

        return back()->with('status', SecurePasswordResetService::UNIFIED_RESPONSE_MESSAGE);
    }
}
