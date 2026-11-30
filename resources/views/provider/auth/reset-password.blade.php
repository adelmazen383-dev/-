@extends('layouts.provider-guest', ['title' => 'تعيين كلمة مرور جديدة', 'metaRobots' => 'noindex, nofollow'])

@section('content')
    <div class="mb-5">
        <h2 class="text-lg font-black text-slate-900">تعيين كلمة مرور جديدة</h2>
        <p class="text-xs text-slate-500 mt-1 leading-relaxed">
            أدخل كلمة المرور الجديدة (8 أحرف على الأقل). سيتم تلقائياً تسجيل الخروج من جميع الأجهزة الأخرى فور الحفظ لحماية حسابك.
        </p>
    </div>

    @if(! $tokenValid)
        <div class="rounded-xl bg-rose-50 border border-rose-200 text-rose-800 p-4 text-xs font-bold leading-relaxed mb-4">
            رابط إعادة تعيين كلمة المرور غير صالح أو منتهي الصلاحية (صلاحية الرابط 15 دقيقة ويُستخدم لمرة واحدة فقط).
        </div>
        <a href="{{ route('provider.password.request') }}" class="p-btn-primary block text-center">
            طلب رابط إعادة تعيين جديد
        </a>
    @else
        <form method="POST" action="{{ route('provider.password.reset.submit') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            @error('token')
                <div class="rounded-xl bg-rose-50 border border-rose-200 text-rose-800 p-3 text-xs font-bold">{{ $message }}</div>
            @enderror

            <div>
                <label for="password" class="block text-xs font-bold text-slate-700 mb-1.5">كلمة المرور الجديدة</label>
                <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password"
                       class="p-input" placeholder="8 أحرف على الأقل" dir="ltr">
                @error('password')
                    <p class="text-rose-600 text-xs font-bold mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password_confirmation" class="block text-xs font-bold text-slate-700 mb-1.5">تأكيد كلمة المرور الجديدة</label>
                <input type="password" id="password_confirmation" name="password_confirmation" required minlength="8" autocomplete="new-password"
                       class="p-input" placeholder="أعد كتابة كلمة المرور" dir="ltr">
            </div>

            <button type="submit" class="p-btn-primary">
                حفظ كلمة المرور وتأمين الحساب
            </button>
        </form>
    @endif

    <div class="mt-6 pt-4 border-t border-slate-100 text-center">
        <a href="{{ route('login') }}" class="text-xs font-bold text-slate-600 hover:text-emerald-700">
            العودة إلى تسجيل الدخول
        </a>
    </div>
@endsection
