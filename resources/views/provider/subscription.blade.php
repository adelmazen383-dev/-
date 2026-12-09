@extends('layouts.provider', ['title' => 'باقات الاشتراك', 'header' => 'باقات الاشتراك الشهري'])

@section('content')
    @php
        $activeSub      = $provider->hasActiveSubscription();
        $isOnTrial      = $provider->isOnFreeTrial();
        $isTrialExpired = $provider->isFreeTrialExpired();
        $isApproved     = $provider->isAccountApproved();
        $enabledPlans   = array_filter($subConfig['plans'], fn ($p) => ! empty($p['enabled']) && (float) ($p['price'] ?? 0) > 0);
    @endphp

    <div class="space-y-5">
        <!-- Account Approval Notice (if still pending or rejected) -->
        @if(! $isApproved)
            <div class="rounded-xl p-4 {{ $provider->isAccountRejected() ? 'bg-rose-50 border border-rose-300 text-rose-900' : 'bg-amber-50 border border-amber-300 text-amber-950' }}">
                <div class="text-sm font-black">
                    {{ $provider->isAccountRejected() ? 'تم رفض اعتماد الحساب من الإدارة' : 'حسابك بانتظار اعتماد وتفعيل الإدارة بعد مراجعة الوثائق' }}
                </div>
                <p class="text-xs mt-1 leading-relaxed">
                    @if($provider->isAccountRejected())
                        {{ $provider->rejection_reason ?: 'يرجى مراجعة الإدارة بخصوص وثائق الحساب.' }}
                    @elseif($activeSub)
                        تم سداد وتفعيل اشتراكك بنجاح، وسيتم فتح إصدار الفواتير والعقود تلقائياً فور اعتماد الإدارة لحسابك.
                    @else
                        فور اعتماد الإدارة لحسابك، سيبدأ شهرك الأول التجريبي المجاني تلقائياً بدون أي رسوم، وبعد انتهائه يمكنك الاشتراك في أي باقة أدناه. كما يمكنك الاشتراك مسبقاً الآن عبر الدفع الإلكتروني إذا رغبت.
                    @endif
                </p>
            </div>
        @endif

        <!-- Current Subscription & Free Trial Status Strip -->
        <div class="rounded-xl p-4 sm:p-5 bg-[#064e3b] border border-emerald-700/40 text-white shadow-sm">
            <div class="flex flex-wrap items-center gap-2 mb-2">
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-extrabold {{ $isApproved ? 'bg-emerald-400/20 text-emerald-100' : 'bg-amber-400/20 text-amber-200' }}">
                    الحساب: {{ $provider->approvalStatusLabel() }}
                </span>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-extrabold {{ $isOnTrial ? 'bg-sky-400/25 text-sky-100' : ($activeSub ? 'bg-emerald-400/20 text-emerald-100' : 'bg-white/15 text-emerald-100') }}">
                    الاشتراك: {{ $provider->subscriptionStatusLabel() }}
                </span>
            </div>
            <h2 class="text-base sm:text-lg font-black">
                @if($isOnTrial)
                    أنت الآن في الفترة التجريبية المجانية (الشهر الأول) — متبقي {{ $provider->subscriptionDaysRemaining() }} يوم
                @elseif($activeSub)
                    اشتراكك نشط حتى {{ $provider->subscription_ends_at->format('Y-m-d') }} (متبقي {{ $provider->subscriptionDaysRemaining() }} يوم)
                @elseif($isTrialExpired)
                    انتهت فترتك التجريبية المجانية — اختر باقتك واشترك الآن لمتابعة العمل
                @else
                    اختر باقتك واشترك مباشرة بالتفعيل الفوري
                @endif
            </h2>
            <p class="text-xs sm:text-sm text-emerald-100/85 mt-1 leading-relaxed">
                @if($isOnTrial)
                    فترتك التجريبية المجانية سارية حتى <strong>{{ $provider->subscription_ends_at->format('Y-m-d') }}</strong>، وبعدها يلزم الاشتراك لمتابعة إصدار الفواتير والعقود. وإذا اشتركت الآن تُضاف مدة الباقة تلقائياً بعد نهاية فترتك التجريبية بدون خسارة أي يوم.
                @else
                    ادفع قيمة الباقة مباشرة عبر Apple Pay أو مدى أو البطاقات البنكية أو تمارا، وسيتفعّل اشتراكك تلقائياً فور إتمام الدفع بدون الحاجة للتواصل معنا.
                @endif
            </p>
        </div>

        <!-- Subscription Plans with Direct Self-Service Checkout -->
        <div>
            <div class="flex items-center justify-between gap-2 mb-3">
                <h3 class="text-base font-black text-slate-900">باقات الاشتراك المتاحة</h3>
                <span class="text-[11px] font-bold text-slate-500">تفعيل فوري بعد الدفع الإلكتروني</span>
            </div>

            @if(empty($enabledPlans))
                <div class="p-card text-center text-sm text-slate-500 py-8">
                    لا توجد باقات مفعّلة حالياً.
                </div>
            @else
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach($enabledPlans as $plan)
                        @php $planPrice = (float) $plan['price']; @endphp
                        <div class="p-card border {{ $plan['months'] === 1 ? 'border-emerald-500 ring-1 ring-emerald-500/20' : 'border-slate-200' }} flex flex-col justify-between">
                            <div>
                                <div class="flex items-center justify-between gap-2 mb-2">
                                    <h4 class="text-base font-black text-slate-900">{{ $plan['label'] }}</h4>
                                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-800">
                                        {{ $plan['months'] === 1 ? 'شهر واحد' : $plan['months'] . ' أشهر' }}
                                    </span>
                                </div>

                                <div class="my-3">
                                    <span class="text-3xl font-black text-emerald-700 tabular-nums">{{ number_format($planPrice, 2) }}</span>
                                    <span class="text-xs font-bold text-slate-500">ر.س</span>
                                </div>

                                @if(! empty($subConfig['features_list']))
                                    <ul class="space-y-1.5 text-xs text-slate-600 mt-3 mb-5 border-t border-slate-100 pt-3">
                                        @foreach($subConfig['features_list'] as $feat)
                                            <li class="flex items-start gap-2">
                                                <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 mt-1.5 shrink-0"></span>
                                                <span>{{ $feat }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </div>

                            <div class="space-y-2 pt-2">
                                @if($telrReady)
                                    <form method="POST" action="{{ route('provider.subscription.checkout') }}">
                                        @csrf
                                        <input type="hidden" name="duration_months" value="{{ $plan['months'] }}">
                                        <input type="hidden" name="method" value="telr">
                                        <button type="submit"
                                                class="w-full py-3 px-4 rounded-xl bg-[#064e3b] hover:bg-emerald-800 text-white font-black text-xs sm:text-sm shadow-sm transition cursor-pointer">
                                            {{ ($activeSub && ! $isOnTrial) ? 'تمديد الاشتراك — ادفع ' : 'اشترك الآن — ادفع ' }}{{ number_format($planPrice, 2) }} ر.س
                                        </button>
                                    </form>

                                    @if($tamaraReady && $planPrice >= 100)
                                        <form method="POST" action="{{ route('provider.subscription.checkout') }}">
                                            @csrf
                                            <input type="hidden" name="duration_months" value="{{ $plan['months'] }}">
                                            <input type="hidden" name="method" value="tamara">
                                            <button type="submit"
                                                    class="w-full py-2.5 px-4 rounded-xl bg-amber-50 hover:bg-amber-100 border border-amber-300 text-amber-950 font-extrabold text-xs transition cursor-pointer">
                                                أو اشترك بالتقسيط عبر تمارا (4 دفعات × {{ number_format($planPrice / 4, 2) }} ر.س)
                                            </button>
                                        </form>
                                    @endif

                                    <p class="text-[11px] text-slate-500 text-center pt-0.5">
                                        دفع مباشر (Apple Pay · مدى · فيزا · ماستركارد) — تفعيل تلقائي فوري للاشتراك
                                    </p>
                                @elseif($tamaraReady && $planPrice >= 100)
                                    <form method="POST" action="{{ route('provider.subscription.checkout') }}">
                                        @csrf
                                        <input type="hidden" name="duration_months" value="{{ $plan['months'] }}">
                                        <input type="hidden" name="method" value="tamara">
                                        <button type="submit"
                                                class="w-full py-3 px-4 rounded-xl bg-[#064e3b] hover:bg-emerald-800 text-white font-black text-xs sm:text-sm shadow-sm transition cursor-pointer">
                                            اشترك الآن عبر تمارا — {{ number_format($planPrice, 2) }} ر.س
                                        </button>
                                    </form>
                                @else
                                    <div class="w-full text-center py-2.5 px-4 rounded-xl bg-slate-100 text-slate-600 font-bold text-xs">
                                        بوابة الدفع غير مهيأة حالياً
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        <!-- Direct Online Payments Log -->
        @if($subOrders->isNotEmpty())
            <div class="bg-white rounded-xl border border-slate-200/90 overflow-hidden shadow-xs">
                <div class="px-4 py-3 border-b border-slate-100">
                    <h3 class="text-sm font-black text-slate-900">سجل مدفوعات الاشتراك</h3>
                </div>
                <div class="divide-y divide-slate-100 text-xs">
                    @foreach($subOrders as $ord)
                        <div class="px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                            <div>
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="font-mono font-black text-emerald-800">{{ $ord->order_number }}</span>
                                    <span class="font-extrabold text-slate-900">{{ $ord->plan_name }}</span>
                                    <span class="font-black text-emerald-700 tabular-nums">{{ number_format((float) $ord->amount, 2) }} ر.س</span>
                                </div>
                                <div class="text-[11px] text-slate-500 mt-0.5">
                                    {{ $ord->paymentMethodLabel() }} ·
                                    {{ $ord->paid_at ? 'تاريخ الدفع: ' . $ord->paid_at->format('Y-m-d H:i') : 'تاريخ الطلب: ' . $ord->created_at->format('Y-m-d H:i') }}
                                </div>
                            </div>
                            <div class="flex items-center gap-2 shrink-0">
                                <span class="px-2.5 py-1 rounded-full text-[11px] font-bold
                                    {{ $ord->isPaid() ? 'bg-emerald-100 text-emerald-800' : ($ord->isPendingPayment() ? 'bg-amber-100 text-amber-900' : 'bg-rose-100 text-rose-800') }}">
                                    {{ $ord->statusLabel() }}
                                </span>
                                @if($ord->isPendingPayment())
                                    <form method="POST" action="{{ route('provider.subscription.check-status', $ord) }}">
                                        @csrf
                                        <button type="submit" class="px-3 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-emerald-800 text-[11px] font-extrabold">
                                            تحديث حالة الدفع
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <!-- Activated Subscriptions History -->
        @if($subscriptions->isNotEmpty())
            <div class="p-card">
                <h3 class="text-sm font-black text-slate-900 mb-3">سجل اشتراكاتي المفعّلة</h3>
                <div class="space-y-2 text-xs">
                    @foreach($subscriptions as $sub)
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-100 flex items-center justify-between gap-3">
                            <div>
                                <div class="font-extrabold text-slate-900">{{ $sub->plan_name }} — {{ number_format((float) $sub->amount, 2) }} ر.س</div>
                                <div class="text-slate-500 mt-0.5">من {{ $sub->starts_at->format('Y-m-d') }} إلى {{ $sub->ends_at->format('Y-m-d') }}</div>
                            </div>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $sub->status === 'active' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' }}">
                                {{ $sub->status === 'active' ? 'نشط' : 'منتهي / ملغي' }}
                            </span>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
@endsection
