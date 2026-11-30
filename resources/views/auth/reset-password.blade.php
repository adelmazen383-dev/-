<x-guest-layout>
    <div dir="rtl">
        @if(isset($tokenValid) && ! $tokenValid)
            <div class="mb-4 rounded-lg bg-rose-50 border border-rose-200 p-3 text-sm font-bold text-rose-800">
                رابط إعادة تعيين كلمة المرور غير صالح أو منتهي الصلاحية (صلاحية الرابط 15 دقيقة ويُستخدم لمرة واحدة فقط).
            </div>
            <a href="{{ route('password.request') }}" class="inline-flex items-center px-4 py-2 bg-emerald-700 text-white rounded-lg text-sm font-bold">
                طلب رابط جديد
            </a>
        @else
            <form method="POST" action="{{ route('password.store') }}">
                @csrf

                <input type="hidden" name="token" value="{{ $token ?? $request->route('token') }}">

                @error('token')
                    <div class="mb-3 rounded-lg bg-rose-50 border border-rose-200 p-3 text-xs font-bold text-rose-800">{{ $message }}</div>
                @enderror

                <div>
                    <x-input-label for="password" value="كلمة المرور الجديدة" />
                    <x-text-input id="password" class="block mt-1 w-full" type="password" name="password" required minlength="8" autocomplete="new-password" dir="ltr" />
                    <x-input-error :messages="$errors->get('password')" class="mt-2" />
                </div>

                <div class="mt-4">
                    <x-input-label for="password_confirmation" value="تأكيد كلمة المرور الجديدة" />
                    <x-text-input id="password_confirmation" class="block mt-1 w-full" type="password" name="password_confirmation" required minlength="8" autocomplete="new-password" dir="ltr" />
                    <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
                </div>

                <div class="flex items-center justify-end mt-4">
                    <x-primary-button>
                        تحديث كلمة المرور وتأمين الحساب
                    </x-primary-button>
                </div>
            </form>
        @endif
    </div>
</x-guest-layout>
