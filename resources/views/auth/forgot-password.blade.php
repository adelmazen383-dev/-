<x-guest-layout>
    <div class="mb-4 text-sm text-gray-600 text-right" dir="rtl">
        أدخل بريدك الإلكتروني المسجّل، وإذا كان مسجلاً لدينا فسنرسل لك رابط إعادة تعيين كلمة المرور صالحاً لمدة 15 دقيقة ويُستخدم لمرة واحدة فقط.
    </div>

    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('password.email') }}" dir="rtl">
        @csrf

        <!-- Email Address -->
        <div>
            <x-input-label for="email" value="البريد الإلكتروني" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autofocus dir="ltr" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div class="flex items-center justify-end mt-4">
            <x-primary-button>
                إرسال رابط إعادة التعيين
            </x-primary-button>
        </div>
    </form>
</x-guest-layout>
