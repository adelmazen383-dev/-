<x-app-layout>
    <x-slot name="header">ملف مقدم الخدمة: {{ $provider->business_name }}</x-slot>

    <div class="space-y-4 sm:space-y-6 min-w-0 max-w-full">
        <!-- Top Header & Account Toggle -->
        <div class="card flex flex-col sm:flex-row sm:items-center justify-between gap-3.5">
            <div class="min-w-0 flex-1">
                <div class="flex items-center gap-1.5 sm:gap-2 flex-wrap">
                    <h2 class="text-base sm:text-lg font-black text-slate-900 break-words">{{ $provider->business_name }}</h2>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] sm:text-xs font-bold border {{ $provider->serviceTypeEnum()->badgeClasses() }}">
                        {{ $provider->service_type_label }}
                    </span>
                    @if($provider->property_kind)
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] sm:text-xs font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">{{ $provider->property_kind }}</span>
                    @endif
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] sm:text-xs font-bold {{ $provider->isAccountApproved() ? 'bg-emerald-100 text-emerald-800' : ($provider->isAccountRejected() ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-900') }}">
                        {{ $provider->approvalStatusLabel() }}
                    </span>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] sm:text-xs font-bold {{ $provider->isOnFreeTrial() ? 'bg-sky-100 text-sky-900' : ($provider->hasActiveSubscription() ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-700') }}">
                        الاشتراك: {{ $provider->subscriptionStatusLabel() }}
                    </span>
                </div>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-600 mt-2 break-words">
                    <span>صاحب النشاط: <strong>{{ $provider->name }}</strong></span>
                    <span>الجوال: <strong dir="ltr">{{ $provider->phone }}</strong></span>
                    <span class="break-all">البريد: <strong dir="ltr">{{ $provider->email }}</strong></span>
                    @if($provider->city) <span>المدينة: <strong>{{ $provider->city }}</strong></span>@endif
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0 pt-2 sm:pt-0 border-t sm:border-t-0 border-slate-100">
                <a href="{{ route('admin.providers.index') }}" class="btn btn-ghost btn-sm flex-1 sm:flex-initial">القائمة</a>
                <form method="POST" action="{{ route('admin.providers.toggle-active', $provider) }}" class="flex-1 sm:flex-initial">
                    @csrf
                    <button type="submit" class="btn {{ $provider->is_active ? 'btn-rose' : 'btn-emerald' }} btn-sm w-full">
                        {{ $provider->is_active ? 'إيقاف الدخول' : 'إعادة فتح الدخول' }}
                    </button>
                </form>
            </div>
        </div>

        <!-- Admin Account Approval & Verification Gate Card -->
        <div class="rounded-xl p-3.5 sm:p-4 {{ $provider->isAccountApproved() ? 'bg-emerald-50 border border-emerald-200' : ($provider->isAccountRejected() ? 'bg-rose-50 border border-rose-300' : 'bg-amber-50 border-2 border-amber-400') }} flex flex-col lg:flex-row lg:items-center justify-between gap-3.5 min-w-0 max-w-full">
            <div class="min-w-0 flex-1">
                <div class="text-sm font-black {{ $provider->isAccountApproved() ? 'text-emerald-950' : ($provider->isAccountRejected() ? 'text-rose-900' : 'text-amber-950') }} leading-snug">
                    حالة اعتماد الحساب (مراجعة الوثائق): {{ $provider->approvalStatusLabel() }}
                </div>
                <p class="text-xs text-slate-700 mt-1 leading-relaxed break-words">
                    @if($provider->isAccountApproved())
                        تم اعتماد الحساب{{ $provider->approvedByAdmin ? ' بواسطة ' . $provider->approvedByAdmin->name : '' }}{{ $provider->approved_at ? ' في ' . $provider->approved_at->format('Y-m-d H:i') : '' }}.
                        {{ $provider->hasActiveSubscription() ? 'يمكنه الآن إصدار الفواتير والعقود.' : 'بمجرد سداد الاشتراك الإلكتروني سيُفتح له إصدار الفواتير والعقود تلقائياً.' }}
                    @elseif($provider->isAccountRejected())
                        سبب الرفض: <strong>{{ $provider->rejection_reason ?: 'غير محدد' }}</strong> — ممنوع من إصدار الفواتير والعقود.
                    @else
                        لا يمكن لمقدم الخدمة إصدار أي فواتير أو عقود قبل موافقتك واعتماد الحساب هنا (حتى لو دفع الاشتراك إلكترونياً). وعند اعتماد الحساب لأول مرة سيتفعّل له الشهر الأول التجريبي المجاني تلقائياً، ثم ينتقل للاشتراك المدفوع بعد انتهائه.
                    @endif
                </p>
            </div>
            <div class="flex flex-col sm:flex-row sm:flex-wrap items-stretch sm:items-center gap-2 w-full lg:w-auto lg:shrink-0">
                @if(! $provider->isAccountApproved())
                    <form method="POST" action="{{ route('admin.providers.approve-account', $provider) }}" class="w-full sm:w-auto"
                          onsubmit="return confirm('تأكيد اعتماد وتفعيل حساب {{ $provider->business_name }}؟')">
                        @csrf
                        <button type="submit" class="btn btn-emerald w-full sm:w-auto whitespace-nowrap">اعتماد وتفعيل الحساب الآن</button>
                    </form>
                @endif
                @if(! $provider->isAccountRejected())
                    <form method="POST" action="{{ route('admin.providers.reject-account', $provider) }}" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 w-full sm:w-auto"
                          onsubmit="return confirm('هل أنت متأكد من رفض اعتماد حساب {{ $provider->business_name }}؟')">
                        @csrf
                        <input type="text" name="rejection_reason" placeholder="سبب الرفض (اختياري)" class="form-input py-2 sm:py-1.5 text-xs w-full sm:w-44">
                        <button type="submit" class="btn btn-rose btn-sm w-full sm:w-auto whitespace-nowrap py-2 sm:py-1.5">رفض الحساب</button>
                    </form>
                @endif
            </div>
        </div>

        <!-- Service Description + KYC Uploaded Documents + Bank Details -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
            <div class="lg:col-span-2 card space-y-4">
                <div>
                    <h3 class="text-sm font-black text-slate-900 mb-1.5">تفاصيل الخدمة المقدمة</h3>
                    <p class="text-xs sm:text-sm text-slate-700 bg-slate-50 border border-slate-100 rounded-xl p-3 leading-relaxed">
                        {{ $provider->service_description ?: 'لا يوجد وصف مضاف.' }}
                    </p>
                    <div class="flex flex-wrap gap-4 mt-2.5 text-xs text-slate-600">
                        @if($provider->national_id_number)
                            <span>رقم الهوية: <strong class="font-mono">{{ $provider->national_id_number }}</strong></span>
                        @endif
                        @if($provider->commercial_register)
                            <span>السجل / وثيقة العمل الحر: <strong class="font-mono">{{ $provider->commercial_register }}</strong></span>
                        @endif
                    </div>
                </div>

                <!-- Uploaded KYC Documents -->
                <div class="pt-3 border-t border-slate-100">
                    <h3 class="text-sm font-black text-slate-900 mb-2.5">الوثائق والمستندات المرفوعة للتحقق</h3>
                    @php $docs = $provider->uploadedDocuments(); @endphp
                    @if(empty($docs))
                        <p class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-xl p-3 font-bold">
                            لم يتم رفع وثائق مرفقة بعد.
                        </p>
                    @else
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            @foreach($docs as $docKey =>$docInfo)
                                @php $docUrl = route('admin.providers.document', [$provider, $docKey]); @endphp
                                <div class="rounded-xl border border-slate-200 bg-slate-50 overflow-hidden flex flex-col">
                                    @if(!empty($docInfo['is_image']))
                                        <a href="{{ $docUrl }}" target="_blank" class="block bg-slate-900/5 h-36 overflow-hidden">
                                            <img src="{{ $docUrl }}" alt="{{ $docInfo['label'] }}" loading="lazy"
                                                 class="w-full h-full object-cover hover:scale-105 transition duration-200">
                                        </a>
                                    @else
                                        <a href="{{ $docUrl }}" target="_blank"
                                           class="h-28 bg-gradient-to-br from-rose-50 to-amber-50 flex flex-col items-center justify-center gap-1 border-b border-slate-200 hover:bg-rose-100/60 transition">
                                            <span class="text-[11px] font-black text-rose-800">ملف PDF جاهز للعرض</span>
                                        </a>
                                    @endif
                                    <div class="p-3 flex flex-wrap items-center justify-between gap-2 bg-white">
                                        <span class="text-xs font-extrabold text-slate-800 min-w-0 break-words">{{ $docInfo['label'] }}</span>
                                        <div class="flex items-center gap-1.5 shrink-0">
                                            <a href="{{ $docUrl }}" target="_blank"
                                               class="px-2.5 py-1 rounded-lg bg-sky-50 text-sky-800 hover:bg-sky-100 text-[11px] font-bold">
                                                فتح
                                            </a>
                                            <a href="{{ $docUrl }}?download=1"
                                               class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 hover:bg-slate-200 text-[11px] font-bold">
                                                تحميل
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <!-- Bank Info Card -->
            <div class="card">
                <h3 class="text-sm font-black text-slate-900 mb-3">بيانات الحساب البنكي للتحويل</h3>
                <div class="space-y-2 text-xs">
                    <div class="p-2.5 rounded-lg bg-slate-50">
                        <span class="text-slate-400 block">اسم البنك</span>
                        <strong class="text-slate-900">{{ $provider->bank_name ?: 'غير محدد' }}</strong>
                    </div>
                    <div class="p-2.5 rounded-lg bg-slate-50">
                        <span class="text-slate-400 block">اسم صاحب الحساب</span>
                        <strong class="text-slate-900">{{ $provider->bank_account_name ?: 'غير محدد' }}</strong>
                    </div>
                    <div class="p-2.5 rounded-lg bg-slate-50">
                        <span class="text-slate-400 block">رقم الآيبان (IBAN)</span>
                        <div class="flex items-center justify-between gap-2 mt-0.5">
                            <strong class="font-mono text-indigo-800 break-all" dir="ltr">{{ $provider->iban ?: 'غير محدد' }}</strong>
                            @if($provider->iban)
                                <button type="button" onclick="navigator.clipboard.writeText('{{ $provider->iban }}').then(() =>alert('تم نسخ رقم الآيبان!'))" class="btn btn-ghost btn-sm">نسخ</button>
                            @endif
                        </div>
                    </div>
                    @if($provider->bank_owner_confirmed)
                        <div class="p-2 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 font-bold text-[11px]">
                            أقرّ مقدم الخدمة أن الحساب البنكي بنفس اسم صاحب النشاط.
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Subscription Management + Wallet Settlement -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <!-- Monthly Subscription Control -->
            <div class="card border-emerald-200">
                <h3 class="text-sm font-black text-slate-900 mb-3">الاشتراك الشهري وسجل الدفع الإلكتروني</h3>

                @if($subscriptionOrders->isNotEmpty())
                    <div class="mb-4 space-y-2">
                        <div class="text-xs font-extrabold text-slate-700">تفاصيل مدفوعات الاشتراك الإلكترونية:</div>
                        @foreach($subscriptionOrders as $ord)
                            <div class="p-3 rounded-xl {{ $ord->isPaid() ? 'bg-emerald-50/70 border border-emerald-200' : 'bg-slate-50 border border-slate-200' }} text-xs space-y-1">
                                <div class="flex items-center justify-between gap-2 flex-wrap">
                                    <strong class="text-slate-900">{{ $ord->plan_name }} — {{ number_format((float) $ord->amount, 2) }} ر.س ({{ $ord->duration_months }} شهر)</strong>
                                    <span class="px-2 py-0.5 rounded-full text-[10.5px] font-bold {{ $ord->isPaid() ? 'bg-emerald-100 text-emerald-800' : ($ord->isPendingPayment() ? 'bg-amber-100 text-amber-900' : 'bg-rose-100 text-rose-800') }}">
                                        {{ $ord->statusLabel() }}
                                    </span>
                                </div>
                                <div class="text-[11px] text-slate-600 break-words">
                                    رقم العملية: <span class="font-mono font-bold break-all">{{ $ord->order_number }}</span> ·
                                    الوسيلة: <strong>{{ $ord->paymentMethodLabel() }}</strong>
                                    @if($ord->gatewayReference())
                                        · مرجع البوابة: <span class="font-mono break-all" dir="ltr">{{ $ord->gatewayReference() }}</span>
                                    @endif
                                </div>
                                <div class="text-[11px] text-slate-600">
                                    @if($ord->paid_at)
                                        تاريخ ووقت الدفع: <strong dir="ltr">{{ $ord->paid_at->format('Y-m-d H:i:s') }}</strong>
                                    @else
                                        تاريخ إنشاء الطلب: <strong dir="ltr">{{ $ord->created_at->format('Y-m-d H:i') }}</strong>
                                    @endif
                                    @if($ord->subscription)
                                        · التفعيل: من {{ $ord->subscription->starts_at->format('Y-m-d') }} إلى {{ $ord->subscription->ends_at->format('Y-m-d') }}
                                    @endif
                                </div>
                                @if($ord->isPendingPayment())
                                    <div class="pt-1">
                                        <form method="POST" action="{{ route('admin.providers.sub-orders.verify', $ord) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-ghost btn-sm">التحقق من حالة الدفع لدى البوابة</button>
                                        </form>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif

                <div class="p-3 rounded-xl mb-4 {{ $provider->isOnFreeTrial() ? 'bg-sky-50 border border-sky-200' : ($provider->hasActiveSubscription() ? 'bg-emerald-50 border border-emerald-200' : 'bg-amber-50 border border-amber-200') }} text-xs">
                    <div>الحالة الحالية: <strong>{{ $provider->subscriptionStatusLabel() }}</strong></div>
                    @if($provider->subscription_ends_at)
                        <div class="mt-0.5">{{ $provider->isOnFreeTrial() ? 'تنتهي الفترة التجريبية في:' : 'ينتهي في:' }} <strong>{{ $provider->subscription_ends_at->format('Y-m-d H:i') }}</strong>
                            @if($provider->hasActiveSubscription()) (متبقي {{ $provider->subscriptionDaysRemaining() }} يوم) @endif
                        </div>
                    @endif
                    @if($provider->hasUsedFreeTrial())
                        <div class="mt-0.5 text-[11px] text-slate-600">
                            استفاد من الشهر التجريبي المجاني بتاريخ: <strong dir="ltr">{{ $provider->trial_used_at->format('Y-m-d') }}</strong>
                        </div>
                    @endif
                </div>

                <form method="POST" action="{{ route('admin.providers.subscription.activate', $provider) }}" class="space-y-3">
                    @csrf
                    @php
                        $planPrices = [
                            1  => (float) ($subConfig['plans'][1]['price'] ?? 199),
                            3  => (float) ($subConfig['plans'][3]['price'] ?? 549),
                            6  => (float) ($subConfig['plans'][6]['price'] ?? 999),
                            12 => (float) ($subConfig['plans'][12]['price'] ?? 1799),
                        ];
                    @endphp
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="form-label">مدة الاشتراك</label>
                            <select name="duration_months" id="admin_sub_duration" class="form-input"
                                    onchange="const m={1:{{ $planPrices[1] }},3:{{ $planPrices[3] }},6:{{ $planPrices[6] }},12:{{ $planPrices[12] }}}; const el=document.getElementById('admin_sub_amount'); if(el && m[this.value]!==undefined) el.value=m[this.value].toFixed(2);">
                                <option value="1">شهر واحد ({{ number_format($planPrices[1], 2) }} ر.س)</option>
                                <option value="3">3 أشهر ({{ number_format($planPrices[3], 2) }} ر.س)</option>
                                <option value="6">6 أشهر ({{ number_format($planPrices[6], 2) }} ر.س)</option>
                                <option value="12">12 شهراً ({{ number_format($planPrices[12], 2) }} ر.س)</option>
                            </select>
                        </div>
                        <div>
                            <label class="form-label">قيمة الاشتراك (ر.س)</label>
                            <input type="number" step="0.01" min="0" id="admin_sub_amount" name="amount" value="{{ number_format($planPrices[1], 2, '.', '') }}" class="form-input font-bold" dir="ltr">
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="form-label">مرجع السداد (اختياري)</label>
                            <input type="text" name="payment_reference" class="form-input" placeholder="رقم الحوالة">
                        </div>
                        <div>
                            <label class="form-label">ملاحظة (اختياري)</label>
                            <input type="text" name="notes" class="form-input" placeholder="ملاحظة إدارية">
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        <button type="submit" class="btn btn-emerald">
                            {{ $provider->hasActiveSubscription() ? 'تجديد / تمديد الاشتراك' : 'تفعيل الاشتراك الشهري الآن' }}
                        </button>
                    </div>
                </form>

                @if($provider->hasActiveSubscription())
                    <form method="POST" action="{{ route('admin.providers.subscription.suspend', $provider) }}" class="mt-3 pt-3 border-t border-slate-100"
                          onsubmit="return confirm('هل أنت متأكد من إيقاف الاشتراك؟ لن يتمكن مقدم الخدمة من إنشاء فواتير جديدة.')">
                        @csrf
                        <button type="submit" class="btn btn-rose btn-sm">إيقاف الاشتراك فوراً</button>
                    </form>
                @endif
            </div>

            <!-- Wallet Settlement & Zeroing -->
            <div class="card border-indigo-200">
                <h3 class="text-sm font-black text-slate-900 mb-3">محفظة مقدم الخدمة والتحويل والتصفير</h3>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 sm:gap-2.5 mb-4 text-center">
                    <div class="p-2 sm:p-3 rounded-xl bg-indigo-50 border border-indigo-200 min-w-0">
                        <div class="text-[10px] sm:text-[11px] font-bold text-indigo-700">الرصيد المتاح</div>
                        <div class="text-sm sm:text-lg font-black text-indigo-900 mt-0.5 truncate" dir="ltr">{{ number_format((float) $provider->wallet_balance, 2) }}</div>
                    </div>
                    <div class="p-2 sm:p-3 rounded-xl bg-amber-50 border border-amber-200 min-w-0">
                        <div class="text-[10px] sm:text-[11px] font-bold text-amber-700">مبلغ معلق (رمز)</div>
                        <div class="text-sm sm:text-lg font-black text-amber-900 mt-0.5 truncate" dir="ltr">{{ number_format((float) ($heldBalance ?? 0), 2) }}</div>
                    </div>
                    <div class="p-2 sm:p-3 rounded-xl bg-slate-50 border border-slate-200 min-w-0">
                        <div class="text-[10px] sm:text-[11px] font-bold text-slate-500">إجمالي الأرباح</div>
                        <div class="text-sm sm:text-lg font-black text-slate-800 mt-0.5 truncate" dir="ltr">{{ number_format((float) $provider->total_earned, 2) }}</div>
                    </div>
                    <div class="p-2 sm:p-3 rounded-xl bg-emerald-50 border border-emerald-200 min-w-0">
                        <div class="text-[10px] sm:text-[11px] font-bold text-emerald-700">تم تحويله</div>
                        <div class="text-sm sm:text-lg font-black text-emerald-800 mt-0.5 truncate" dir="ltr">{{ number_format((float) $provider->total_settled, 2) }}</div>
                    </div>
                </div>

                @if((float) $provider->wallet_balance >0)
                    <form method="POST" action="{{ route('admin.providers.wallet.settle', $provider) }}" class="space-y-3"
                          onsubmit="return confirm('هل تم تحويل المبلغ إلى الحساب البنكي وتريد تصفير/خصم الرصيد من المحفظة؟')">
                        @csrf
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="form-label">طريقة التسوية</label>
                                <select name="settle_mode" id="settle_mode" class="form-input" onchange="document.getElementById('partial-amt-box').classList.toggle('hidden', this.value !== 'partial')">
                                    <option value="full">تحويل كامل الرصيد وتصفير المحفظة ({{ number_format((float) $provider->wallet_balance, 2) }} ر.س)</option>
                                    <option value="partial">تحويل مبلغ جزئي محدد</option>
                                </select>
                            </div>
                            <div id="partial-amt-box" class="hidden">
                                <label class="form-label">المبلغ المحوّل (ر.س)</label>
                                <input type="number" step="0.01" min="0.01" max="{{ (float) $provider->wallet_balance }}" name="amount" class="form-input" dir="ltr">
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="form-label">رقم مرجع الحوالة البنكية</label>
                                <input type="text" name="reference" class="form-input" placeholder="مثال: TRF-20261128">
                            </div>
                            <div>
                                <label class="form-label">ملاحظة التسوية</label>
                                <input type="text" name="notes" class="form-input" placeholder="تسوية نهاية اليوم">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-indigo w-full">
                            تأكيد التحويل وتصفير المحفظة الآن
                        </button>
                    </form>
                @else
                    <div class="p-4 rounded-xl bg-slate-50 text-center text-xs font-bold text-slate-500">
                        رصيد المحفظة مصفّر حالياً (0.00 ر.س)
                    </div>
                @endif
            </div>
        </div>

        <!-- Admin-Only Provider Details Editor -->
        <details class="card">
            <summary class="text-sm font-black text-slate-900 cursor-pointer select-none">
                تعديل بيانات مقدم الخدمة أو نوع خدمته أو حسابه البنكي (صلاحية الإدارة فقط)
            </summary>
            <form method="POST" action="{{ route('admin.providers.update', $provider) }}" class="mt-4 pt-4 border-t border-slate-100 space-y-3.5">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="form-label">اسم صاحب النشاط</label>
                        <input type="text" name="name" value="{{ old('name', $provider->name) }}" required class="form-input">
                    </div>
                    <div>
                        <label class="form-label">اسم المنشأة</label>
                        <input type="text" name="business_name" value="{{ old('business_name', $provider->business_name) }}" required class="form-input">
                    </div>
                    <div>
                        <label class="form-label">نوع الخدمة</label>
                        <select name="service_type" class="form-input">
                            @foreach($serviceTypes as $t)
                                <option value="{{ $t['value'] }}" {{ old('service_type', $provider->service_type) === $t['value'] ? 'selected' : '' }}>{{ $t['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label">نوع العقار (إن وجد)</label>
                        <input type="text" name="property_kind" value="{{ old('property_kind', $provider->property_kind) }}" class="form-input" placeholder="شقة / فيلا / شاليه / جناح فندقي">
                    </div>
                    <div>
                        <label class="form-label">اسم الخدمة المخصصة (لأخرى)</label>
                        <input type="text" name="custom_service_name" value="{{ old('custom_service_name', $provider->custom_service_name) }}" class="form-input">
                    </div>
                    <div>
                        <label class="form-label">المدينة</label>
                        <input type="text" name="city" value="{{ old('city', $provider->city) }}" class="form-input">
                    </div>
                    <div>
                        <label class="form-label">رقم الهوية</label>
                        <input type="text" name="national_id_number" value="{{ old('national_id_number', $provider->national_id_number) }}" class="form-input" dir="ltr">
                    </div>
                    <div>
                        <label class="form-label">رقم السجل / وثيقة العمل الحر</label>
                        <input type="text" name="commercial_register" value="{{ old('commercial_register', $provider->commercial_register) }}" class="form-input" dir="ltr">
                    </div>
                    <div>
                        <label class="form-label">اسم البنك</label>
                        <input type="text" name="bank_name" value="{{ old('bank_name', $provider->bank_name) }}" class="form-input">
                    </div>
                    <div>
                        <label class="form-label">اسم صاحب الحساب البنكي</label>
                        <input type="text" name="bank_account_name" value="{{ old('bank_account_name', $provider->bank_account_name) }}" class="form-input">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="form-label">رقم الآيبان (IBAN)</label>
                        <input type="text" name="iban" value="{{ old('iban', $provider->iban) }}" class="form-input font-mono" dir="ltr">
                    </div>
                </div>
                <div>
                    <label class="form-label">وصف الخدمة</label>
                    <textarea name="service_description" rows="2" required class="form-input">{{ old('service_description', $provider->service_description) }}</textarea>
                </div>
                <button type="submit" class="btn btn-indigo btn-sm">حفظ التعديلات الإدارية</button>
            </form>
        </details>

        <!-- Provider Contracts (Serviced Suites Only) -->
        @if($provider->isServicedSuites())
            <div class="card">
                <h3 class="text-sm font-black text-slate-900 mb-3">العقود الإلكترونية — {{ $provider->business_name }} ({{ $contracts->count() }})</h3>
                @if($contracts->isEmpty())
                    <p class="text-center py-6 text-xs text-slate-400">لم ينشئ مقدم الخدمة أي عقود إلكترونية بعد.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>رقم العقد</th>
                                    <th>المستأجر</th>
                                    <th>الفترة</th>
                                    <th>الإيجار</th>
                                    <th>الحالة</th>
                                    <th>الملف</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($contracts as $c)
                                    <tr>
                                        <td class="font-mono text-xs font-bold text-emerald-800">{{ $c->contract_number }}</td>
                                        <td class="font-bold">{{ $c->lessee_name }}</td>
                                        <td class="text-xs text-slate-600">{{ $c->start_date?->format('Y-m-d') }} ← {{ $c->end_date?->format('Y-m-d') }}</td>
                                        <td class="font-black">{{ number_format((float) $c->rent_amount, 2) }} ر.س</td>
                                        <td>
                                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $c->status === \App\Enums\ContractStatus::SIGNED ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                                {{ $c->status->label() }}
                                            </span>
                                        </td>
                                        <td>
                                            @if($c->signed_pdf_path)
                                                <a href="{{ asset($c->signed_pdf_path) }}" target="_blank" class="btn btn-emerald btn-sm">الموقّع PDF</a>
                                            @elseif($c->pdf_path)
                                                <a href="{{ asset($c->pdf_path) }}" target="_blank" class="btn btn-ghost btn-sm">المسودة PDF</a>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endif

        <!-- Provider Invoices -->
        <div class="card">
            <h3 class="text-sm font-black text-slate-900 mb-3">فواتير {{ $provider->business_name }}</h3>
            @if($invoices->isEmpty())
                <p class="text-center py-6 text-xs text-slate-400">لم ينشئ مقدم الخدمة أي فواتير بعد.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>رقم الفاتورة</th>
                                <th>العميل</th>
                                <th>العنوان</th>
                                <th>المبلغ الصافي</th>
                                <th>الحالة</th>
                                <th>المحفظة</th>
                                <th>التاريخ</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($invoices as $inv)
                                <tr>
                                    <td class="font-mono text-xs font-bold text-indigo-700">{{ $inv->invoice_number }}</td>
                                    <td>{{ $inv->customer_name }}</td>
                                    <td>{{ $inv->title }}</td>
                                    <td class="font-black">{{ number_format((float) $inv->amount, 2) }} ر.س</td>
                                    <td>
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $inv->isPaid() ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">
                                            {{ $inv->statusLabel() }}
                                        </span>
                                    </td>
                                    <td class="text-xs font-bold">
                                        @if($inv->isWalletCredited())
                                            <span class="text-indigo-700">أُضيفت</span>
                                        @elseif($inv->isAmountHeld())
                                            <span class="text-amber-700">مبلغ معلق</span>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="text-xs text-slate-500">{{ $inv->created_at->format('Y-m-d') }}</td>
                                    <td><a href="{{ route('admin.providers.invoices.show', $inv) }}" class="btn btn-ghost btn-sm">تفاصيل</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-3">{{ $invoices->links() }}</div>
            @endif
        </div>

        <!-- Wallet Transactions & Subscription History -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
            <div class="card">
                <h3 class="text-sm font-black text-slate-900 mb-3">سجل حركات المحفظة</h3>
                @if($transactions->isEmpty())
                    <p class="text-xs text-slate-400 text-center py-5">لا توجد حركات بعد.</p>
                @else
                    <div class="space-y-2 text-xs">
                        @foreach($transactions as $tx)
                            <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-100 flex items-center justify-between gap-2 min-w-0">
                                <div class="min-w-0 flex-1">
                                    <div class="font-extrabold {{ $tx->type === 'credit' ? 'text-emerald-700' : 'text-indigo-700' }}">{{ $tx->typeLabel() }}</div>
                                    <div class="text-[11px] text-slate-500 break-words">{{ $tx->reference }} · {{ $tx->notes }}</div>
                                    <div class="text-[10px] text-slate-400">{{ $tx->created_at->format('Y-m-d H:i') }}</div>
                                </div>
                                <div class="text-left shrink-0">
                                    <div class="font-black {{ $tx->type === 'credit' ? 'text-emerald-700' : 'text-rose-700' }}" dir="ltr">
                                        {{ $tx->type === 'credit' ? '+' : '-' }}{{ number_format((float) $tx->amount, 2) }} ر.س
                                    </div>
                                    <div class="text-[10.5px] text-slate-500">الرصيد: {{ number_format((float) $tx->balance_after, 2) }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="card">
                <h3 class="text-sm font-black text-slate-900 mb-3">سجل الاشتراكات</h3>
                @if($subscriptions->isEmpty())
                    <p class="text-xs text-slate-400 text-center py-5">لم يتم تفعيل أي اشتراك بعد.</p>
                @else
                    <div class="space-y-2 text-xs">
                        @foreach($subscriptions as $sub)
                            <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-100 flex items-center justify-between gap-2 min-w-0">
                                <div class="min-w-0 flex-1">
                                    <div class="font-extrabold text-slate-900 break-words">{{ $sub->plan_name }}</div>
                                    <div class="text-[11px] text-slate-500 break-words">
                                        {{ $sub->starts_at->format('Y-m-d') }} ← {{ $sub->ends_at->format('Y-m-d') }}
                                        @if($sub->activatedByAdmin) · بواسطة: {{ $sub->activatedByAdmin->name }} @endif
                                    </div>
                                </div>
                                <span class="px-2 py-0.5 rounded-full text-[10.5px] font-bold shrink-0 {{ $sub->status === 'active' ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' }}">
                                    {{ $sub->status === 'active' ? 'نشط' : 'منتهي/ملغي' }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
