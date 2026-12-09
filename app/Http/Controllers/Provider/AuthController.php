<?php

namespace App\Http\Controllers\Provider;

use App\Enums\ProviderServiceType;
use App\Http\Controllers\Controller;
use App\Models\ServiceProvider;
use App\Services\ProviderDocumentService;
use App\Services\SecurePasswordResetService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function __construct(private SecurePasswordResetService $resetService)
    {
    }

    /* ── Login ── */

    public function showLogin()
    {
        return redirect()->route('login', [], 301);
    }

    public function login(Request $request)
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email', ''))),
        ]);

        $validated = $request->validate([
            'email'    => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ], [
            'email.required'    => 'يرجى إدخال البريد الإلكتروني.',
            'email.email'       => 'يرجى إدخال بريد إلكتروني صحيح (تسجيل الدخول متاح بالبريد الإلكتروني فقط).',
            'password.required' => 'يرجى إدخال كلمة المرور.',
        ]);

        $email = $validated['email'];
        $throttleKey = 'provider-login:' . $email . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors(['email' => "تم تجاوز عدد محاولات الدخول المسموح بها. يرجى المحاولة بعد {$seconds} ثانية."]);
        }

        $provider = ServiceProvider::whereRaw('LOWER(email) = ?', [$email])->first();

        if (!$provider || !Hash::check($validated['password'], $provider->password)) {
            RateLimiter::hit($throttleKey, 900);
            return back()
                ->withInput($request->only('email', 'remember'))
                ->withErrors(['email' => 'بيانات تسجيل الدخول غير صحيحة. تأكد من البريد الإلكتروني وكلمة المرور.']);
        }

        if (!$provider->is_active) {
            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => 'تم إيقاف هذا الحساب مؤقتاً. يُرجى التواصل مع الإدارة.']);
        }

        RateLimiter::clear($throttleKey);

        // Transparently upgrade legacy Bcrypt hashes to Argon2id on login
        if (Hash::needsRehash($provider->password)) {
            $provider->forceFill([
                'password' => Hash::driver('argon2id')->make($validated['password']),
            ])->save();
        }

        Auth::guard('provider')->login($provider, $request->boolean('remember'));
        $request->session()->regenerate();
        $request->session()->put('auth_provider_session_version', (int) ($provider->session_version ?? 1));
        $provider->forceFill(['last_login_at' => now()])->save();

        return redirect()->intended(route('provider.dashboard'))
            ->with('success', 'أهلاً بك يا ' . $provider->name . '!');
    }

    /* ── Register ── */

    public function showRegister()
    {
        $serviceTypes = ProviderServiceType::options();
        return view('provider.auth.register', compact('serviceTypes'));
    }

    public function register(Request $request)
    {
        $rawPhone = (string) $request->input('phone', '');
        $normalizedPhone = ServiceProvider::normalizePhone($rawPhone);
        $request->merge([
            'email' =>strtolower(trim((string) $request->input('email', ''))),
            'phone' =>$normalizedPhone,
        ]);

        $serviceType = (string) $request->input('service_type', '');

        $rules = [
            'name' =>['required', 'string', 'max:150'],
            'business_name' =>['required', 'string', 'max:150'],
            'email' =>['required', 'email', 'max:180', 'unique:service_providers,email'],
            'phone' =>['required', 'string', 'min:9', 'max:20', 'unique:service_providers,phone'],
            'service_type' =>['required', 'string', Rule::in(ProviderServiceType::values())],
            'property_kind' =>['nullable', 'string', 'max:60'],
            'custom_service_name' =>['nullable', 'required_if:service_type,other', 'string', 'max:150'],
            'service_description' =>['required', 'string', 'min:10', 'max:1000'],
            'city' =>['nullable', 'string', 'max:100'],
            'commercial_register' =>['required', 'string', 'min:5', 'max:100'],
            'national_id_number' =>['required', 'string', 'regex:/^[0-9]{10,14}$/'],
            'bank_name' =>['required', 'string', 'max:120'],
            'bank_account_name' =>['required', 'string', 'max:150'],
            'iban' =>['required', 'string', 'min:15', 'max:50'],
            'bank_owner_confirmed'=>$serviceType === 'serviced_suites' ? ['accepted'] : ['nullable'],
            'legal_accepted' =>['accepted'],
            'password' =>['required', 'confirmed', Password::min(8)],

            // KYC Document Uploads (images or PDF, max 5MB each)
            'national_id_front' =>['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'national_id_back' =>$serviceType === 'serviced_suites'
                ? ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120']
                : ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'tourism_license' =>$serviceType === 'serviced_suites'
                ? ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120']
                : ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'commercial_doc' =>['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'photography_license' =>$serviceType === 'photography'
                ? ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120']
                : ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ];

        $validated = $request->validate($rules, [
            'name.required' =>'يرجى إدخال اسم الشخص أو المسؤول.',
            'business_name.required' =>'يرجى إدخال اسم المنشأة أو اسم الشخص/العلامة التجارية.',
            'email.required' =>'يرجى إدخال البريد الإلكتروني.',
            'email.email' =>'صيغة البريد الإلكتروني غير صحيحة.',
            'email.unique' =>'هذا البريد الإلكتروني مسجل مسبقاً.',
            'phone.required' =>'يرجى إدخال رقم الجوال.',
            'phone.unique' =>'رقم الجوال هذا مسجل مسبقاً.',
            'service_type.required' =>'يرجى اختيار نوع الخدمة التي تقدمها.',
            'custom_service_name.required_if' =>'يرجى كتابة اسم الخدمة عند اختيار (أخرى).',
            'service_description.required' =>'يرجى كتابة وصف واضح للخدمة التي تقدمها.',
            'service_description.min' =>'يرجى كتابة وصف لا يقل عن 10 أحرف عن خدمتك.',
            'national_id_number.required' =>'رقم الهوية الوطنية / الإقامة إجباري.',
            'national_id_number.regex' =>'رقم الهوية يجب أن يتكون من 10 إلى 14 رقماً.',
            'commercial_register.required' =>'رقم السجل التجاري أو وثيقة العمل الحر إجباري.',
            'commercial_register.min' =>'يرجى إدخال رقم سجل تجاري صحيح.',
            'bank_name.required' =>'يرجى إدخال اسم البنك.',
            'bank_account_name.required' =>'يرجى إدخال اسم صاحب الحساب البنكي.',
            'iban.required' =>'يرجى إدخال رقم الآيبان (IBAN).',
            'iban.min' =>'يرجى إدخال رقم آيبان صحيح.',
            'bank_owner_confirmed.accepted' =>'يجب الإقرار بأن الحساب البنكي بنفس اسم صاحب النشاط.',
            'legal_accepted.accepted' =>'يجب الموافقة على سياسة الخصوصية والشروط والأحكام لإتمام التسجيل.',
            'national_id_front.required' =>'يرجى إرفاق صورة الهوية الوطنية (الوجه الأمامي).',
            'national_id_back.required' =>'يرجى إرفاق صورة الهوية الوطنية (الوجه الخلفي) لأصحاب العقارات والأجنحة الفندقية.',
            'tourism_license.required' =>'يرجى إرفاق رخصة السياحة للأجنحة الفندقية / العقار.',
            'commercial_doc.required' =>'يرجى إرفاق وثيقة العمل الحر أو السجل التجاري.',
            'photography_license.required' =>'يرجى إرفاق ترخيص التصوير للمصورين.',
            '*.mimes' =>'صيغة الملف يجب أن تكون صورة (JPG / PNG / WEBP) أو PDF.',
            '*.max' =>'حجم الملف الواحد يجب أن لا يتجاوز 5 ميجابايت.',
            'password.required' =>'يرجى إدخال كلمة المرور.',
            'password.confirmed' =>'تأكيد كلمة المرور غير مطابق.',
            'password.min' =>'كلمة المرور يجب أن لا تقل عن 8 أحرف.',
        ]);

        $provider = ServiceProvider::create([
            'name' =>trim($validated['name']),
            'business_name' =>trim($validated['business_name']),
            'email' =>$validated['email'],
            'phone' =>$validated['phone'],
            'password' =>Hash::driver('argon2id')->make($validated['password']),
            'service_type' =>$validated['service_type'],
            'property_kind' =>$validated['service_type'] === 'serviced_suites'
                ? ($validated['property_kind'] ?? null)
                : null,
            'custom_service_name' =>$validated['service_type'] === 'other'
                ? trim((string) $validated['custom_service_name'])
                : null,
            'service_description' =>trim($validated['service_description']),
            'city' =>$validated['city'] ?? null,
            'commercial_register' =>$validated['commercial_register'] ?? null,
            'national_id_number' =>$validated['national_id_number'] ?? null,
            'bank_name' =>trim($validated['bank_name']),
            'bank_account_name' =>trim($validated['bank_account_name']),
            'iban' =>strtoupper(preg_replace('/\s+/', '', $validated['iban'])),
            'bank_owner_confirmed' =>$request->boolean('bank_owner_confirmed'),
            'is_active' => true,
            'approval_status' => 'pending',
            'subscription_status' => 'inactive',
            'wallet_balance' =>0.00,
            'total_earned' =>0.00,
            'total_settled' =>0.00,
            'last_login_at' =>now(),
        ]);

        // Store uploaded KYC documents securely on the private local disk
        $docDir = "provider-documents/{$provider->id}";
        $docPaths = [];
        $fileMap = [
            'national_id_front' =>'national_id_front_path',
            'national_id_back' =>'national_id_back_path',
            'tourism_license' =>'tourism_license_path',
            'commercial_doc' =>'commercial_doc_path',
            'photography_license' =>'photography_license_path',
        ];
        foreach ($fileMap as $inputName =>$columnName) {
            if ($request->hasFile($inputName)) {
                $docPaths[$columnName] = ProviderDocumentService::store($request->file($inputName), $docDir, $inputName);
            }
        }
        if (!empty($docPaths)) {
            $provider->update($docPaths);
        }

        Auth::guard('provider')->login($provider);
        $request->session()->regenerate();
        $request->session()->put('auth_provider_session_version', (int) ($provider->session_version ?? 1));

        // Clear cached admin pending-accounts badge & metrics
        \Illuminate\Support\Facades\Cache::forget('admin.pending_accounts_count');
        \Illuminate\Support\Facades\Cache::forget('admin.providers.dashboard_metrics');

        return redirect()->route('provider.dashboard')
            ->with('success', 'تم تسجيل حسابك ورفع وثائقك بنجاح! حسابك الآن بانتظار اعتماد الإدارة، وفور الاعتماد سيبدأ شهرك الأول التجريبي مجاناً تلقائياً، وبعدها يمكنك الاستمرار بالاشتراك.');
    }

    /* ── Logout ── */

    public function logout(Request $request)
    {
        Auth::guard('provider')->logout();
        $request->session()->regenerateToken();

        return redirect()->route('login')
            ->with('success', 'تم تسجيل الخروج بنجاح.');
    }

    /* ── Hardened 256-Bit Password Reset Flow (Zero Enumeration, Constant-Time, Queued, Argon2id) ── */

    public function showForgotPassword()
    {
        return view('provider.auth.forgot-password');
    }

    /**
     * Constant-time, enumeration-safe password reset request handler for Service Providers.
     * Immediately enqueues lookup + 256-bit hashed token + email delivery into background queue.
     */
    public function sendOtp(Request $request)
    {
        $rawEmail = (string) ($request->input('email') ?: $request->input('identifier', ''));
        $request->merge(['email' => strtolower(trim($rawEmail))]);

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ], [
            'email.required' => 'يرجى إدخال البريد الإلكتروني.',
            'email.email'    => 'يرجى إدخال بريد إلكتروني صحيح.',
        ]);

        // Offload DB lookup, 256-bit token issuance & email sending to async worker (zero timing leak)
        $this->resetService->enqueueResetRequest('provider', $validated['email'], $request->ip());

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'message' => SecurePasswordResetService::UNIFIED_RESPONSE_MESSAGE,
            ], 200);
        }

        return back()->with('success', SecurePasswordResetService::UNIFIED_RESPONSE_MESSAGE);
    }

    public function showResetLinkForm(string $token)
    {
        $usable = $this->resetService->findUsableToken('provider', $token);

        return view('provider.auth.reset-password', [
            'token'      => $token,
            'tokenValid' => $usable !== null,
        ]);
    }

    public function submitResetLink(Request $request)
    {
        $validated = $request->validate([
            'token'    => ['required', 'string', 'size:64'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [
            'token.required'     => 'رابط إعادة التعيين غير صالح.',
            'token.size'         => 'رابط إعادة التعيين غير صالح.',
            'password.required'  => 'يرجى إدخال كلمة المرور الجديدة.',
            'password.confirmed' => 'تأكيد كلمة المرور غير مطابق.',
            'password.min'       => 'كلمة المرور يجب أن لا تقل عن 8 أحرف.',
        ]);

        $result = $this->resetService->consumeAndResetPassword(
            'provider',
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

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'message' => 'تم تحديث كلمة المرور بنجاح وإنهاء جميع الجلسات السابقة.',
            ], 200);
        }

        return redirect()->route('login')
            ->with('success', 'تم تحديث كلمة المرور بنجاح وإنهاء جميع الجلسات السابقة. يمكنك الآن تسجيل الدخول.');
    }

    /**
     * Legacy OTP path redirect to hardened 256-bit reset flow.
     */
    public function showVerifyReset(Request $request)
    {
        return redirect()->route('provider.password.request');
    }

    public function resendOtp(Request $request)
    {
        return redirect()->route('provider.password.request');
    }

    public function resetPassword(Request $request)
    {
        return redirect()->route('provider.password.request');
    }
}
