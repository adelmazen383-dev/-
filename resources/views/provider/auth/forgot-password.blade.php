@extends('layouts.provider-guest', ['title' => 'استعادة كلمة المرور', 'metaRobots' => 'noindex, nofollow'])

@section('content')
    <div class="mb-5">
        <h2 class="text-lg font-black text-slate-900">استعادة كلمة المرور الآمنة</h2>
        <p class="text-xs text-slate-500 mt-1 leading-relaxed">
            أدخل بريدك الإلكتروني المسجل لدينا، وإذا كان مسجلاً فسنرسل لك رابطاً آمناً لإعادة تعيين كلمة المرور صالحاً لمدة 15 دقيقة ويُستخدم لمرة واحدة فقط.
        </p>
    </div>

    <form method="POST" action="{{ route('provider.password.otp.send') }}" class="space-y-4">
        @csrf

        <div>
            <label for="email" class="block text-xs font-bold text-slate-700 mb-1.5">البريد الإلكتروني</label>
            <input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="email"
                   class="p-input" placeholder="example@domain.com" dir="ltr">
            @error('email')
                <p class="text-rose-600 text-xs font-bold mt-1">{{ $message }}</p>
            @enderror
        </div>

        <button type="submit" class="p-btn-primary">
            إرسال رابط إعادة تعيين كلمة المرور
        </button>
    </form>

    <div class="mt-6 pt-4 border-t border-slate-100 text-center">
        <a href="{{ route('login') }}" class="text-xs font-bold text-slate-600 hover:text-emerald-700">
            العودة إلى تسجيل الدخول
        </a>
    </div>
@endsection
