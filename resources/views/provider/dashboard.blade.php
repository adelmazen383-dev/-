@extends('layouts.provider', ['title' => 'لوحة مقدم الخدمة', 'header' => 'لوحة التحكم الرئيسية'])

@section('content')
    @php
        $activeSub      = $provider->hasActiveSubscription();
        $isOnTrial      = $provider->isOnFreeTrial();
        $isTrialExpired = $provider->isFreeTrialExpired();
        $isApproved     = $provider->isAccountApproved();
        $canOperate     = $provider->canOperate();
        $subStatus      = $provider->effectiveSubscriptionStatus();
    @endphp

    <div class="space-y-4">
        <!-- Slim Executive Status Strip (Separates Account Approval vs Free Trial & Subscription) -->
        @if($canOperate)
            <div class="rounded-xl bg-[#064e3b] border border-emerald-700/40 text-white px-4 py-3.5 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        @if($isOnTrial)
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-sky-400/25 text-sky-100 text-[11px] font-bold">حساب معتمد · فترة تجريبية مجانية (الشهر الأول)</span>
                            <span class="text-xs text-emerald-200/90">تنتهي في <strong>{{ $provider->subscription_ends_at->format('Y-m-d') }}</strong> (متبقي {{ $provider->subscriptionDaysRemaining() }} يوم) — بعدها يلزم الاشتراك</span>
                        @else
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-emerald-400/20 text-emerald-200 text-[11px] font-bold">حساب معتمد · اشتراك نشط</span>
                            <span class="text-xs text-emerald-200/90">صالح حتى <strong>{{ $provider->subscription_ends_at->format('Y-m-d') }}</strong> (متبقي {{ $provider->subscriptionDaysRemaining() }} يوم)</span>
                        @endif
                    </div>
                    <h2 class="text-sm sm:text-base font-black mt-1 truncate">
                        {{ $isOnTrial ? 'مرحباً ' . $provider->business_name . ' — شهرك التجريبي المجاني مفعّل بالكامل' : 'مرحباً ' . $provider->business_name . ' — خدمة إصدار الفواتير مفعّلة' }}
                    </h2>
                </div>
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    @if($isOnTrial)
                        <a href="{{ route('provider.subscription') }}"
                           class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-lg bg-amber-400 hover:bg-amber-300 text-slate-950 font-black text-xs sm:text-sm transition">
                            باقات الاشتراك
                        </a>
                    @endif
                    <a href="{{ route('provider.appointments.index') }}"
                       class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-lg bg-white/10 hover:bg-white/20 border border-white/20 text-white font-extrabold text-xs sm:text-sm transition">
                        مواعيدي
                    </a>
                    @if($provider->isServicedSuites())
                        <a href="{{ route('provider.contracts.index') }}"
                           class="inline-flex items-center justify-center gap-1.5 px-3.5 py-2 rounded-lg bg-white/10 hover:bg-white/20 border border-white/20 text-white font-extrabold text-xs sm:text-sm transition">
                            العقود الإلكترونية
                        </a>
                    @endif
                    <a href="{{ route('provider.invoices.create') }}"
                       class="inline-flex items-center justify-center gap-1.5 px-4 py-2 rounded-lg bg-emerald-400 hover:bg-emerald-300 text-slate-950 font-black text-xs sm:text-sm shadow transition">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                        إنشاء فاتورة جديدة
                    </a>
                </div>
            </div>
        @elseif(! $isApproved)
            <div class="rounded-xl bg-[#064e3b] border border-amber-400/45 text-white px-4 py-3.5 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full {{ $provider->isAccountRejected() ? 'bg-rose-500/25 text-rose-200' : 'bg-amber-400/20 text-amber-200' }} text-[11px] font-bold">
                            {{ $provider->approvalStatusLabel() }}
                        </span>
                        @if($activeSub)
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-emerald-400/20 text-emerald-100 text-[11px] font-bold">
                                اشتراكك مفعّل حتى {{ $provider->subscription_ends_at->format('Y-m-d') }}
                            </span>
                        @elseif(! $provider->isAccountRejected() && ! $provider->hasUsedFreeTrial())
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-sky-400/20 text-sky-100 text-[11px] font-bold">
                                الشهر الأول مجاني تجريبياً عند الاعتماد
                            </span>
                        @endif
                    </div>
                    <h2 class="text-sm sm:text-base font-black mt-1">
                        @if($provider->isAccountRejected())
                            تم رفض اعتماد حسابك من الإدارة
                        @elseif($activeSub)
                            اشتراكك مفعّل بنجاح — حسابك بانتظار اعتماد وتفعيل الإدارة
                        @else
                            حسابك بانتظار اعتماد وتفعيل الإدارة بعد مراجعة الوثائق
                        @endif
                    </h2>
                    <p class="text-xs text-emerald-100/85 mt-0.5 leading-relaxed">
                        @if($provider->isAccountRejected() && $provider->rejection_reason)
                            السبب: {{ $provider->rejection_reason }}
                        @elseif($activeSub)
                            تم تسجيل سداد وتفعيل اشتراكك بنجاح. لا يمكن إصدار الفواتير أو العقود قبل اعتماد حسابك من الإدارة.
                        @else
                            بمجرد اعتماد الإدارة لحسابك ووثائقك، سيتفعّل لك الشهر الأول مجاناً (فترة تجريبية) تلقائياً لتبدأ إصدار الفواتير والعقود فوراً، وبعد انتهاء الشهر التجريبي يمكنك الاستمرار بالاشتراك.
                        @endif
                    </p>
                </div>
                @if(! $activeSub && ! $provider->isAccountRejected())
                    <a href="{{ route('provider.subscription') }}"
                       class="inline-flex items-center justify-center px-4 py-2 rounded-lg bg-emerald-400 hover:bg-emerald-300 text-slate-950 font-black text-xs sm:text-sm shadow transition shrink-0">
                        استعراض الباقات
                    </a>
                @endif
            </div>
        @else
            <div class="rounded-xl bg-[#064e3b] border border-emerald-700/50 text-white px-4 py-3.5 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="min-w-0">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-emerald-400/20 text-emerald-100 text-[11px] font-bold">حساب معتمد ومفعّل</span>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full bg-amber-400/20 text-amber-200 text-[11px] font-bold">{{ $provider->subscriptionStatusLabel() }}</span>
                    </div>
                    <h2 class="text-sm sm:text-base font-black mt-1">
                        @if($isTrialExpired)
                            انتهت فترتك التجريبية المجانية (الشهر الأول) — اشترك الآن لمتابعة العمل
                        @elseif($subStatus === 'expired')
                            انتهت مدة اشتراكك — جدّد مباشرة الآن
                        @elseif($subStatus === 'suspended')
                            تم إيقاف اشتراكك مؤقتاً
                        @else
                            حسابك معتمد — اشترك الآن لبدء إصدار الفواتير والعقود فوراً
                        @endif
                    </h2>
                    <p class="text-xs text-emerald-100/80 mt-0.5 leading-relaxed">
                        @if($isTrialExpired)
                            انتهى الشهر التجريبي المجاني. اختر باقتك واشترك إلكترونياً الآن ليُعاد فتح إصدار الفواتير والعقود تلقائياً في نفس اللحظة.
                        @else
                            ادفع قيمة الباقة إلكترونياً وسيتفعل اشتراكك تلقائياً في نفس اللحظة بدون الحاجة للتواصل معنا.
                        @endif
                    </p>
                </div>
                <a href="{{ route('provider.subscription') }}"
                   class="inline-flex items-center justify-center px-4 py-2 rounded-lg bg-emerald-400 hover:bg-emerald-300 text-slate-950 font-black text-xs sm:text-sm shadow transition shrink-0">
                    اشترك الآن
                </a>
            </div>
        @endif

        <!-- Unified Compact Metrics Bar -->
        <div class="bg-white rounded-xl border border-slate-200/90 shadow-xs overflow-hidden">
            <div class="grid grid-cols-2 lg:grid-cols-5 divide-y lg:divide-y-0 divide-slate-100">
                <a href="{{ route('provider.wallet') }}" class="px-4 py-3.5 hover:bg-slate-50 transition block border-l border-slate-100">
                    <div class="text-[11.5px] font-bold text-slate-500">رصيد المحفظة المتاح</div>
                    <div class="text-lg sm:text-xl font-black text-emerald-700 mt-0.5 tabular-nums">
                        {{ number_format((float) $provider->wallet_balance, 2) }} <span class="text-[11px] font-bold text-slate-400">ر.س</span>
                    </div>
                    <div class="text-[10.5px] text-slate-400 mt-0.5">جاهز للتحويل لحسابك</div>
                </a>

                <a href="{{ route('provider.wallet') }}" class="px-4 py-3.5 hover:bg-amber-50/50 transition block lg:border-l border-slate-100">
                    <div class="text-[11.5px] font-bold text-amber-700">مبالغ معلقة (بانتظار الرمز)</div>
                    <div class="text-lg sm:text-xl font-black text-amber-600 mt-0.5 tabular-nums">
                        {{ number_format((float) ($heldBalance ?? 0), 2) }} <span class="text-[11px] font-bold text-amber-500">ر.س</span>
                    </div>
                    <div class="text-[10.5px] text-amber-700/80 mt-0.5">
                        {{ ($heldInvoicesCount ?? 0) > 0 ? ($heldInvoicesCount . ' فاتورة تنتظر رمز الحضور') : 'لا توجد مبالغ معلقة' }}
                    </div>
                </a>

                <div class="px-4 py-3.5 border-l border-slate-100">
                    <div class="text-[11.5px] font-bold text-slate-500">إجمالي ما تم تحويله</div>
                    <div class="text-lg sm:text-xl font-black text-slate-900 mt-0.5 tabular-nums">
                        {{ number_format((float) $provider->total_settled, 2) }} <span class="text-[11px] font-bold text-slate-400">ر.س</span>
                    </div>
                    <div class="text-[10.5px] text-slate-400 mt-0.5">تم تسويته وتصفيره</div>
                </div>

                <a href="{{ route('provider.invoices.index', ['status' => 'paid']) }}" class="px-4 py-3.5 hover:bg-slate-50 transition block lg:border-l border-slate-100">
                    <div class="text-[11.5px] font-bold text-slate-500">الفواتير المدفوعة</div>
                    <div class="text-lg sm:text-xl font-black text-slate-900 mt-0.5 tabular-nums">{{ $paidInvoices }}</div>
                    <div class="text-[10.5px] text-emerald-700 font-bold mt-0.5">من أصل {{ $totalInvoices }} فاتورة</div>
                </a>

                <a href="{{ route('provider.invoices.index', ['status' => 'pending']) }}" class="px-4 py-3.5 hover:bg-slate-50 transition block col-span-2 lg:col-span-1">
                    <div class="text-[11.5px] font-bold text-slate-500">بانتظار الدفع</div>
                    <div class="text-lg sm:text-xl font-black text-amber-600 mt-0.5 tabular-nums">{{ $pendingInvoices }}</div>
                    <div class="text-[10.5px] text-slate-400 mt-0.5">معلقة لحين سداد العميل</div>
                </a>
            </div>
        </div>

        <!-- Recent Invoices & Recent Wallet Activity -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <div class="lg:col-span-2 bg-white rounded-xl border border-slate-200/90 shadow-xs overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between">
                    <h3 class="text-xs sm:text-sm font-black text-slate-900">أحدث الفواتير</h3>
                    <a href="{{ route('provider.invoices.index') }}" class="text-xs font-bold text-emerald-700 hover:underline">عرض الكل ←</a>
                </div>

                @if($recentInvoices->isEmpty())
                    <div class="text-center py-8 px-4 text-slate-400">
                        <p class="text-xs font-bold text-slate-600">لا توجد فواتير بعد</p>
                        <p class="text-[11.5px] mt-1">
                            {{ $activeSub ? 'ابدأ بإنشاء أول فاتورة وأرسل رابط الدفع لعميلك.' : 'فعّل اشتراكك الشهري أولاً لبدء إصدار الفواتير.' }}
                        </p>
                    </div>
                @else
                    <div class="divide-y divide-slate-100">
                        @foreach($recentInvoices as $inv)
                            <a href="{{ route('provider.invoices.show', $inv) }}"
                               class="px-4 py-3 flex items-center justify-between gap-3 hover:bg-slate-50/80 transition">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2 flex-wrap">
                                        <span class="font-mono text-xs font-extrabold text-emerald-800">{{ $inv->invoice_number }}</span>
                                        @if($inv->isPaid())
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">مدفوعة</span>
                                        @elseif($inv->status === 'failed')
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-800 border border-rose-200">فشلت</span>
                                        @else
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-800 border border-amber-200">بانتظار الدفع</span>
                                        @endif
                                    </div>
                                    <div class="text-xs sm:text-sm font-bold text-slate-900 mt-0.5 truncate">{{ $inv->customer_name }} — {{ $inv->title }}</div>
                                    <div class="text-[10.5px] text-slate-400">{{ $inv->created_at->format('Y-m-d H:i') }}</div>
                                </div>
                                <div class="text-left shrink-0">
                                    <div class="text-sm font-black text-slate-900 tabular-nums">{{ number_format((float) $inv->amount, 2) }} ر.س</div>
                                    @if($inv->isWalletCredited())
                                        <div class="text-[10px] font-bold text-emerald-700">أُضيفت للمحفظة</div>
                                    @elseif($inv->isAmountHeld())
                                        <div class="text-[10px] font-extrabold text-amber-700">مبلغ معلق (أدخل الرمز)</div>
                                    @endif
                                </div>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="bg-white rounded-xl border border-slate-200/90 shadow-xs overflow-hidden">
                <div class="px-4 py-3 border-b border-slate-100 flex items-center justify-between">
                    <h3 class="text-xs sm:text-sm font-black text-slate-900">حركات المحفظة الأخيرة</h3>
                    <a href="{{ route('provider.wallet') }}" class="text-xs font-bold text-emerald-700 hover:underline">التفاصيل ←</a>
                </div>

                @if($recentTx->isEmpty())
                    <div class="text-center py-8 px-4 text-slate-400 text-xs">
                        لا توجد حركات مالية في المحفظة حتى الآن
                    </div>
                @else
                    <div class="divide-y divide-slate-100">
                        @foreach($recentTx as $tx)
                            <div class="px-4 py-3">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-xs font-extrabold {{ $tx->type === 'credit' ? 'text-emerald-700' : 'text-slate-700' }}">
                                        {{ $tx->typeLabel() }}
                                    </span>
                                    <span class="text-xs font-black tabular-nums {{ $tx->type === 'credit' ? 'text-emerald-700' : 'text-rose-700' }}" dir="ltr">
                                        {{ $tx->type === 'credit' ? '+' : '-' }}{{ number_format((float) $tx->amount, 2) }}
                                    </span>
                                </div>
                                @if($tx->notes)
                                    <div class="text-[11px] text-slate-500 mt-0.5 truncate">{{ $tx->notes }}</div>
                                @endif
                                <div class="text-[10px] text-slate-400 mt-0.5">{{ $tx->created_at->format('Y-m-d H:i') }}</div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
