<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ProviderServiceType;
use App\Http\Controllers\Controller;
use App\Models\MobileApiToken;
use App\Models\MobileDeviceToken;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\ProviderAccountDeletionService;
use App\Services\ProviderDocumentService;
use App\Services\SecurePasswordResetService;
use App\Support\MobileApiPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function __construct(private SecurePasswordResetService $resetService)
    {
    }

    /**
     * Unified Login for Admin/Staff (`web`) and Service Providers (`provider`).
     * Strictly Email + Password, Argon2id transparent upgrade, hashed 256-bit Bearer token.
     */
    public function login(Request $request): JsonResponse
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email', ''))),
        ]);

        $validated = $request->validate([
            'email'       => ['required', 'string', 'email', 'max:255'],
            'password'    => ['required', 'string', 'max:255'],
            'device_name' => ['nullable', 'string', 'max:120'],
            'platform'    => ['nullable', 'string', 'in:ios,android,web'],
        ], [
            'email.required'    => 'يرجى إدخال البريد الإلكتروني.',
            'email.email'       => 'يرجى إدخال بريد إلكتروني صحيح.',
            'password.required' => 'يرجى إدخال كلمة المرور.',
        ]);

        $email = $validated['email'];
        $throttleKey = 'mobile-login:' . sha1($email . '|' . $request->ip());
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return response()->json([
                'message'     => "تم تجاوز عدد محاولات الدخول المسموح بها. يرجى المحاولة بعد {$seconds} ثانية.",
                'retry_after' => $seconds,
            ], 429);
        }

        $password   = $validated['password'];
        $deviceName = $validated['device_name'] ?? 'Thiqa Mobile';
        $platform   = $validated['platform'] ?? null;

        // 1. Check Admin / Staff (`users`)
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();
        if ($user && Hash::check($password, $user->password)) {
            if (! $user->is_active) {
                return response()->json([
                    'message' => 'تم تعطيل حسابك من قبل الإدارة. يرجى مراجعة مدير النظام.',
                ], 403);
            }

            if (Hash::needsRehash($user->password)) {
                $user->forceFill(['password' => Hash::driver('argon2id')->make($password)])->save();
            }

            RateLimiter::clear($throttleKey);

            $issued = MobileApiToken::issueFor('web', $user, $deviceName, $platform, $request->ip());

            return response()->json([
                'message'    => 'أهلاً بك يا ' . $user->name . '!',
                'token'      => $issued['plain_text'],
                'token_type' => 'Bearer',
                'expires_at' => $issued['model']->expires_at->toIso8601String(),
                'guard'      => 'web',
                'user'       => MobileApiPresenter::user($user),
            ]);
        }

        // 2. Check Service Provider (`service_providers`)
        $provider = ServiceProvider::whereRaw('LOWER(email) = ?', [$email])->first();
        if ($provider && Hash::check($password, $provider->password)) {
            if (! $provider->is_active) {
                return response()->json([
                    'message' => 'تم إيقاف هذا الحساب مؤقتاً. يرجى التواصل مع الإدارة.',
                ], 403);
            }

            if (Hash::needsRehash($provider->password)) {
                $provider->forceFill(['password' => Hash::driver('argon2id')->make($password)])->save();
            }

            $provider->forceFill(['last_login_at' => now()])->save();
            RateLimiter::clear($throttleKey);

            $issued = MobileApiToken::issueFor('provider', $provider, $deviceName, $platform, $request->ip());

            return response()->json([
                'message'    => 'أهلاً بك يا ' . $provider->name . '!',
                'token'      => $issued['plain_text'],
                'token_type' => 'Bearer',
                'expires_at' => $issued['model']->expires_at->toIso8601String(),
                'guard'      => 'provider',
                'user'       => MobileApiPresenter::provider($provider),
            ]);
        }

        RateLimiter::hit($throttleKey, 900);

        return response()->json([
            'message' => 'بيانات تسجيل الدخول غير صحيحة. تأكد من البريد الإلكتروني وكلمة المرور.',
        ], 422);
    }

    /**
     * Service Provider Registration with full KYC document upload support.
     */
    public function registerProvider(Request $request): JsonResponse
    {
        $rawPhone = (string) $request->input('phone', '');
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email', ''))),
            'phone' => ServiceProvider::normalizePhone($rawPhone),
        ]);

        $serviceType = (string) $request->input('service_type', '');

        $validated = $request->validate([
            'name'                => ['required', 'string', 'max:150'],
            'business_name'       => ['required', 'string', 'max:150'],
            'email'               => ['required', 'email', 'max:180', 'unique:service_providers,email'],
            'phone'               => ['required', 'string', 'min:9', 'max:20', 'unique:service_providers,phone'],
            'service_type'        => ['required', 'string', Rule::in(ProviderServiceType::values())],
            'property_kind'       => ['nullable', 'string', 'max:60'],
            'custom_service_name' => ['nullable', 'required_if:service_type,other', 'string', 'max:150'],
            'service_description' => ['required', 'string', 'min:10', 'max:1000'],
            'city'                => ['nullable', 'string', 'max:100'],
            'commercial_register' => ['required', 'string', 'min:5', 'max:100'],
            'national_id_number'  => ['required', 'string', 'regex:/^[0-9]{10,14}$/'],
            'bank_name'           => ['required', 'string', 'max:120'],
            'bank_account_name'   => ['required', 'string', 'max:150'],
            'iban'                => ['required', 'string', 'min:15', 'max:50'],
            'bank_owner_confirmed'=> $serviceType === 'serviced_suites' ? ['accepted'] : ['nullable'],
            'password'            => ['required', 'confirmed', Password::min(8)],
            'device_name'         => ['nullable', 'string', 'max:120'],
            'platform'            => ['nullable', 'string', 'in:ios,android,web'],

            'national_id_front'   => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'national_id_back'    => $serviceType === 'serviced_suites'
                ? ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120']
                : ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'tourism_license'     => $serviceType === 'serviced_suites'
                ? ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120']
                : ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'commercial_doc'      => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'photography_license' => $serviceType === 'photography'
                ? ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120']
                : ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ], [
            'name.required'                 => 'يرجى إدخال اسم الشخص أو المسؤول.',
            'business_name.required'        => 'يرجى إدخال اسم المنشأة أو العلامة التجارية.',
            'email.unique'                  => 'هذا البريد الإلكتروني مسجل مسبقاً.',
            'phone.unique'                  => 'رقم الجوال هذا مسجل مسبقاً.',
            'national_id_number.required'   => 'رقم الهوية الوطنية / الإقامة إجباري.',
            'national_id_number.regex'      => 'رقم الهوية يجب أن يتكون من 10 إلى 14 رقماً.',
            'commercial_register.required'  => 'رقم السجل التجاري أو وثيقة العمل الحر إجباري.',
            'commercial_register.min'       => 'يرجى إدخال رقم سجل تجاري صحيح.',
            'service_description.min'       => 'يرجى كتابة وصف لا يقل عن 10 أحرف عن خدمتك.',
            'bank_owner_confirmed.accepted' => 'يجب الإقرار بأن الحساب البنكي بنفس اسم صاحب النشاط.',
            'national_id_front.required'    => 'يرجى إرفاق صورة الهوية الوطنية (الوجه الأمامي).',
            'national_id_back.required'     => 'يرجى إرفاق صورة الهوية الوطنية (الوجه الخلفي).',
            'tourism_license.required'      => 'يرجى إرفاق رخصة السياحة للأجنحة الفندقية / العقار.',
            'commercial_doc.required'       => 'يرجى إرفاق صورة السجل التجاري أو وثيقة العمل الحر (إجباري).',
            'photography_license.required'  => 'يرجى إرفاق ترخيص التصوير للمصورين.',
        ]);

        $provider = ServiceProvider::create([
            'name'                 => trim($validated['name']),
            'business_name'        => trim($validated['business_name']),
            'email'                => $validated['email'],
            'phone'                => $validated['phone'],
            'password'             => Hash::driver('argon2id')->make($validated['password']),
            'service_type'         => $validated['service_type'],
            'property_kind'        => $validated['service_type'] === 'serviced_suites' ? ($validated['property_kind'] ?? null) : null,
            'custom_service_name'  => $validated['service_type'] === 'other' ? trim((string) $validated['custom_service_name']) : null,
            'service_description'  => trim($validated['service_description']),
            'city'                 => $validated['city'] ?? null,
            'commercial_register'  => $validated['commercial_register'] ?? null,
            'national_id_number'   => $validated['national_id_number'] ?? null,
            'bank_name'            => trim($validated['bank_name']),
            'bank_account_name'    => trim($validated['bank_account_name']),
            'iban'                 => strtoupper(preg_replace('/\s+/', '', $validated['iban'])),
            'bank_owner_confirmed' => $request->boolean('bank_owner_confirmed'),
            'is_active'            => true,
            'approval_status'      => 'pending',
            'subscription_status'  => 'inactive',
            'wallet_balance'       => 0.00,
            'total_earned'         => 0.00,
            'total_settled'        => 0.00,
            'last_login_at'        => now(),
        ]);

        $docDir = "provider-documents/{$provider->id}";
        $docPaths = [];
        $fileMap = [
            'national_id_front'   => 'national_id_front_path',
            'national_id_back'    => 'national_id_back_path',
            'tourism_license'     => 'tourism_license_path',
            'commercial_doc'      => 'commercial_doc_path',
            'photography_license' => 'photography_license_path',
        ];

        foreach ($fileMap as $inputName => $columnName) {
            if ($request->hasFile($inputName)) {
                $docPaths[$columnName] = ProviderDocumentService::store($request->file($inputName), $docDir, $inputName);
            }
        }
        if (! empty($docPaths)) {
            $provider->update($docPaths);
        }

        Cache::forget('admin.pending_accounts_count');
        Cache::forget('admin.providers.dashboard_metrics');

        $issued = MobileApiToken::issueFor(
            'provider',
            $provider,
            $validated['device_name'] ?? 'Thiqa Mobile',
            $validated['platform'] ?? null,
            $request->ip()
        );

        return response()->json([
            'message'    => 'تم تسجيل حسابك ورفع الهوية والسجل التجاري بنجاح! حسابك بانتظار مراجعة واعتماد الإدارة، وفور الاعتماد سيُفعّل لك الشهر الأول مجاناً تلقائياً.',
            'token'      => $issued['plain_text'],
            'token_type' => 'Bearer',
            'expires_at' => $issued['model']->expires_at->toIso8601String(),
            'guard'      => 'provider',
            'user'       => MobileApiPresenter::provider($provider->fresh()),
        ], 201);
    }

    /**
     * Constant-time, enumeration-safe password reset request.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email', ''))),
        ]);

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'guard' => ['nullable', 'string', 'in:provider,web,auto'],
        ], [
            'email.required' => 'يرجى إدخال البريد الإلكتروني.',
            'email.email'    => 'يرجى إدخال بريد إلكتروني صحيح.',
        ]);

        $guard = $validated['guard'] ?? 'provider';
        if ($guard === 'auto') {
            $this->resetService->enqueueResetRequest('provider', $validated['email'], $request->ip());
            $this->resetService->enqueueResetRequest('web', $validated['email'], $request->ip());
        } else {
            $this->resetService->enqueueResetRequest($guard, $validated['email'], $request->ip());
        }

        return response()->json([
            'message' => SecurePasswordResetService::UNIFIED_RESPONSE_MESSAGE,
        ], 200);
    }

    /**
     * Consume 256-bit reset token -> Argon2id hash -> revoke ALL web & mobile sessions globally.
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token'    => ['required', 'string', 'size:64'],
            'guard'    => ['nullable', 'string', 'in:provider,web'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ], [
            'token.size'         => 'رابط إعادة التعيين غير صالح.',
            'password.confirmed' => 'تأكيد كلمة المرور غير مطابق.',
            'password.min'       => 'كلمة المرور يجب أن لا تقل عن 8 أحرف.',
        ]);

        $guard  = $validated['guard'] ?? 'provider';
        $result = $this->resetService->consumeAndResetPassword(
            $guard,
            $validated['token'],
            $validated['password'],
            $request->ip()
        );

        if (! $result['success']) {
            return response()->json(['message' => $result['error']], 422);
        }

        $account = $result['account'];
        MobileApiToken::revokeAllFor($guard, (int) $account->id);

        return response()->json([
            'message' => 'تم تحديث كلمة المرور بنجاح وإنهاء جميع الجلسات السابقة. يمكنك الآن تسجيل الدخول.',
        ]);
    }

    /**
     * Return current authenticated user/provider state.
     */
    public function me(Request $request): JsonResponse
    {
        $guard   = (string) $request->attributes->get('mobile_guard');
        $account = $request->user();

        if ($guard === 'provider' && $account instanceof ServiceProvider) {
            return response()->json([
                'guard'                   => 'provider',
                'user'                    => MobileApiPresenter::provider($account),
                'upcoming_48h_count'      => $account->upcomingRemindersWithin48Hours()->count(),
            ]);
        }

        /** @var User $account */
        return response()->json([
            'guard' => 'web',
            'user'  => MobileApiPresenter::user($account),
        ]);
    }

    /**
     * Self-service password update (both guards) with Argon2id + global revocation of all OTHER sessions/tokens.
     */
    public function updatePassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password'         => ['required', 'confirmed', Password::min(8)],
        ], [
            'current_password.required' => 'يرجى إدخال كلمة المرور الحالية.',
            'password.confirmed'        => 'تأكيد كلمة المرور غير مطابق.',
            'password.min'              => 'كلمة المرور الجديدة يجب أن لا تقل عن 8 أحرف.',
        ]);

        $guard   = (string) $request->attributes->get('mobile_guard');
        $account = $request->user();
        /** @var MobileApiToken $currentToken */
        $currentToken = $request->attributes->get('mobile_token');

        if (! Hash::check($validated['current_password'], $account->password)) {
            return response()->json([
                'message' => 'كلمة المرور الحالية غير صحيحة.',
                'errors'  => ['current_password' => ['كلمة المرور الحالية غير صحيحة.']],
            ], 422);
        }

        $account->forceFill([
            'password' => Hash::driver('argon2id')->make($validated['password']),
        ])->save();

        // Revoke all web sessions and all OTHER mobile tokens globally
        $account->revokeAllSessions();
        MobileApiToken::revokeAllFor($guard, (int) $account->id, $currentToken->id);

        // Keep the current mobile device authenticated smoothly with the new session_version
        $newVersion = (int) ($account->fresh()->session_version ?? 1);
        $currentToken->forceFill(['session_version_snapshot' => $newVersion])->save();

        return response()->json([
            'message' => 'تم تغيير كلمة المرور بنجاح وتم تأمين حسابك على جميع الأجهزة الأخرى.',
        ]);
    }

    /**
     * Logout current mobile device.
     */
    public function logout(Request $request): JsonResponse
    {
        /** @var MobileApiToken|null $token */
        $token = $request->attributes->get('mobile_token');
        $token?->revoke();

        $pushToken = (string) $request->input('push_token', '');
        if ($pushToken !== '') {
            MobileDeviceToken::deactivateToken($pushToken);
        }

        return response()->json([
            'message' => 'تم تسجيل الخروج بنجاح.',
        ]);
    }

    /**
     * Logout all devices (mobile tokens + web sessions).
     */
    public function logoutAll(Request $request): JsonResponse
    {
        $guard   = (string) $request->attributes->get('mobile_guard');
        $account = $request->user();

        $account->revokeAllSessions();
        MobileApiToken::revokeAllFor($guard, (int) $account->id);
        MobileDeviceToken::where('guard', $guard)
            ->where('authenticatable_id', $account->id)
            ->update(['is_active' => false]);

        return response()->json([
            'message' => 'تم تسجيل الخروج من جميع الأجهزة بنجاح.',
        ]);
    }

    /**
     * Register or refresh device push notification token.
     */
    public function registerPushToken(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token'       => ['required', 'string', 'min:10', 'max:255'],
            'platform'    => ['required', 'string', 'in:ios,android'],
            'device_name' => ['nullable', 'string', 'max:120'],
        ]);

        $guard   = (string) $request->attributes->get('mobile_guard');
        $account = $request->user();

        MobileDeviceToken::registerOrUpdate(
            $guard,
            (int) $account->id,
            $validated['token'],
            $validated['platform'],
            $validated['device_name'] ?? null
        );

        return response()->json(['message' => 'تم تفعيل الإشعارات لهذا الجهاز بنجاح.']);
    }

    public function unregisterPushToken(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:255'],
        ]);

        MobileDeviceToken::deactivateToken($validated['token']);

        return response()->json(['message' => 'تم إيقاف الإشعارات لهذا الجهاز.']);
    }

    /**
     * Apple App Store Guideline 5.1.1(v) & Google Play Data Deletion compliance:
     * Permanently deletes a self-registered service provider account, revokes all tokens/sessions,
     * and deletes uploaded KYC documents. Preserves anonymized statutory tax/contract records only
     * when financial history exists.
     */
    public function deleteAccount(Request $request, ProviderAccountDeletionService $deletionService): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string', 'max:255'],
        ], [
            'current_password.required' => 'يرجى إدخال كلمة المرور الحالية لتأكيد حذف الحساب نهائياً.',
        ]);

        /** @var ServiceProvider $provider */
        $provider = $request->user();
        $result   = $deletionService->execute($provider, $validated['current_password'], 'mobile_api', $request->ip());

        if (! $result['ok']) {
            $payload = ['message' => $result['message']];
            if (($result['code'] ?? '') === 'invalid_password') {
                $payload['errors'] = ['current_password' => [$result['message']]];
            } elseif (! empty($result['code'])) {
                $payload['code'] = $result['code'];
            }

            return response()->json($payload, $result['status']);
        }

        return response()->json([
            'deleted' => true,
            'mode'    => $result['mode'],
            'message' => $result['message'],
        ]);
    }
}
