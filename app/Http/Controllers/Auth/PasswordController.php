<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);

        $user = $request->user();
        $user->forceFill([
            'password' => Hash::driver('argon2id')->make($validated['password']),
        ])->save();

        // Revoke all other active sessions & remember tokens globally
        $user->revokeAllSessions($request->session()->getId());
        $request->session()->regenerate();
        $request->session()->put('auth_web_session_version', (int) ($user->fresh()->session_version ?? 1));

        return back()->with('status', 'password-updated');
    }
}
