<x-app-layout>
    <x-slot name="header">فاتورة مقدم خدمة: {{ $invoice->invoice_number }}</x-slot>

    <div class="space-y-5">
        <div class="card flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="font-mono text-base font-black text-indigo-700">{{ $invoice->invoice_number }}</span>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-bold {{ $invoice->isPaid() ? 'bg-emerald-100 text-emerald-800' : ($invoice->status === 'failed' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800') }}">
                        {{ $invoice->statusLabel() }}
                    </span>
                    @if($invoice->isWalletCredited())
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-indigo-100 text-indigo-800">
                            أُضيفت لمحفظة مقدم الخدمة ({{ number_format((float) $invoice->amount, 2) }} ر.س)
                        </span>
                    @elseif($invoice->isAmountHeld())
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-extrabold bg-amber-100 text-amber-900 border border-amber-300">
                            مبلغ معلق — بانتظار رمز التحقق من الحضور ({{ number_format((float) $invoice->amount, 2) }} ر.س)
                        </span>
                    @elseif($invoice->requiresAttendanceVerification() && $invoice->isAttendanceVerified())
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800">
                            تم التحقق من الحضور
                        </span>
                    @elseif($invoice->requiresAttendanceVerification())
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-sky-100 text-sky-900">
                            بانتظار رمز التحقق من الحضور
                        </span>
                    @endif
                </div>
                <p class="text-xs text-slate-600 mt-1">
                    مقدم الخدمة: <a href="{{ route('admin.providers.show', $invoice->provider) }}" class="font-extrabold text-indigo-700 hover:underline">{{ $invoice->provider->business_name }}</a>
                    · نوع الخدمة: <strong>{{ $invoice->provider->service_type_label }}</strong>
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('admin.providers.invoices.index') }}" class="btn btn-ghost btn-sm">← كل الفواتير</a>
                <a href="{{ $invoice->public_payment_url }}" target="_blank" class="btn btn-ghost btn-sm">رابط العميل ↗</a>

                @if(!$invoice->isPaid())
                    @if($invoice->telr_order_ref || $invoice->tamara_order_id)
                        <form method="POST" action="{{ route('admin.providers.invoices.check-status', $invoice) }}" class="inline">
                            @csrf
                            <button type="submit" class="btn btn-indigo btn-sm">التحقق من البوابة</button>
                        </form>
                    @endif

                    <form method="POST" action="{{ route('admin.providers.invoices.confirm-paid', $invoice) }}" class="inline"
                          onsubmit="return confirm('{{ $invoice->requiresAttendanceVerification() && ! $invoice->isAttendanceVerified() ? 'تأكيد سداد الفاتورة؟ سيُحفظ مبلغ ' . number_format((float) $invoice->amount, 2) . ' ر.س كمبلغ معلق لحين إدخال مقدم الخدمة لرمز التحقق من العميل.' : 'هل تأكدت من سداد الفاتورة وتريد تأكيدها وإضافة ' . number_format((float) $invoice->amount, 2) . ' ر.س إلى محفظة مقدم الخدمة؟' }}')">
                        @csrf
                        <button type="submit" class="btn btn-emerald btn-sm">
                            {{ $invoice->requiresAttendanceVerification() && ! $invoice->isAttendanceVerified() ? 'تأكيد السداد (مع تعليق المبلغ)' : 'تأكيد السداد وإضافة للمحفظة' }}
                        </button>
                    </form>
                @endif
            </div>
        </div>

        <!-- Admin Attendance Verification & Automated WhatsApp Control Card -->
        @if($invoice->requiresAttendanceVerification())
            <div class="card {{ $invoice->isAttendanceVerified() ? 'border-emerald-300 bg-emerald-50/40' : ($invoice->isAmountHeld() ? 'border-2 border-amber-400 bg-amber-50/50' : 'border-sky-200 bg-sky-50/30') }} space-y-4">
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h3 class="text-sm font-black text-slate-900">التحقق من حضور مقدم الخدمة للعميل (واتساب تلقائي)</h3>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold {{ $invoice->isAttendanceVerified() ? 'bg-emerald-100 text-emerald-800' : ($invoice->isAmountHeld() ? 'bg-amber-200 text-amber-950' : 'bg-sky-100 text-sky-900') }}">
                                {{ $invoice->attendanceStatusLabel() }}
                            </span>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $invoice->attendance_code_delivery_status === 'sent' ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-rose-50 text-rose-800 border border-rose-200' }}">
                                {{ $invoice->attendanceDeliveryStatusLabel() }}
                            </span>
                        </div>
                        <div class="text-xs text-slate-600 mt-1.5 flex flex-wrap gap-x-4 gap-y-1">
                            <span>رقم واتساب العميل: <strong class="font-mono" dir="ltr">{{ $invoice->customer_phone }}</strong></span>
                            @if($invoice->attendance_code_sent_at)
                                <span>آخر إرسال: <strong dir="ltr">{{ $invoice->attendance_code_sent_at->format('Y-m-d H:i:s') }}</strong></span>
                            @endif
                            @if($invoice->attendance_verified_at)
                                <span class="text-emerald-800">
                                    تاريخ التحقق: <strong dir="ltr">{{ $invoice->attendance_verified_at->format('Y-m-d H:i') }}</strong>
                                    @if($invoice->attendanceVerifiedByAdmin)
                                        (تأكيد إداري بواسطة {{ $invoice->attendanceVerifiedByAdmin->name }})
                                    @endif
                                </span>
                            @endif
                        </div>
                        @if($invoice->attendance_code_delivery_error)
                            <div class="mt-2 rounded-lg bg-rose-50 border border-rose-200 px-3 py-2 text-xs text-rose-800 font-bold">
                                سبب فشل الإرسال: {{ $invoice->attendance_code_delivery_error }}
                                @if($invoice->isPendingAutoRetry())
                                    <div class="mt-1 text-[11px] text-amber-900">
                                        إعادة المحاولة التلقائية مجدولة ({{ (int) $invoice->attendance_code_retry_count }} / {{ \App\Services\ProviderAttendanceService::MAX_AUTO_RETRIES }})
                                        — المحاولة القادمة: <span dir="ltr">{{ $invoice->attendance_code_next_retry_at?->format('Y-m-d H:i:s') }}</span>
                                    </div>
                                @elseif((int) $invoice->attendance_code_retry_count > 0)
                                    <div class="mt-1 text-[11px] text-rose-700">
                                        استنفد النظام المحاولات التلقائية ({{ (int) $invoice->attendance_code_retry_count }} / {{ \App\Services\ProviderAttendanceService::MAX_AUTO_RETRIES }}). يرجى إعادة الإرسال يدوياً أدناه.
                                    </div>
                                @endif
                            </div>
                        @endif
                        @if($invoice->isHeldOverdue())
                            <div class="mt-2 rounded-lg bg-rose-100 border border-rose-300 px-3 py-2 text-xs text-rose-950 font-extrabold">
                                تنبيه متابعة نزاع: المبلغ معلق {{ $invoice->heldDurationLabel() }} (تجاوز مهلة {{ \App\Services\WhatsAppConfigService::overdueHeldHours() }} ساعة). يرجى التواصل مع الطرفين لحسم الحالة (إعادة إرسال الرمز للعميل أو تأكيد الحضور إدارياً).
                            </div>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-2 shrink-0">
                        <a href="{{ route('admin.providers.whatsapp.index') }}" class="btn btn-ghost btn-sm">إعدادات بوابة الواتساب</a>
                    </div>
                </div>

                @if(! $invoice->isAttendanceVerified())
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-3 pt-2 border-t border-slate-200/70">
                        <!-- Resend New Code via WhatsApp (with optional phone correction) -->
                        <form method="POST" action="{{ route('admin.providers.invoices.resend-attendance-code', $invoice) }}"
                              class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                            @csrf
                            <input type="tel" name="customer_phone" value="{{ $invoice->customer_phone }}"
                                   class="form-input font-mono text-xs flex-1" dir="ltr" placeholder="رقم واتساب العميل">
                            <button type="submit" class="btn btn-indigo btn-sm whitespace-nowrap">
                                إعادة إرسال رمز جديد لواتساب العميل
                            </button>
                        </form>

                        <!-- Admin Emergency Override -->
                        <form method="POST" action="{{ route('admin.providers.invoices.confirm-attendance', $invoice) }}"
                              class="flex items-center justify-end"
                              onsubmit="return confirm('تأكيد حضور مقدم الخدمة إدارياً؟ {{ $invoice->isPaid() ? 'سيتم فك تعليق مبلغ ' . number_format((float) $invoice->amount, 2) . ' ر.س وإضافته فوراً لمحفظة مقدم الخدمة.' : 'سيُضاف المبلغ للمحفظة فور سداد العميل.' }}')">
                            @csrf
                            <button type="submit" class="btn btn-emerald btn-sm w-full sm:w-auto">
                                {{ $invoice->isAmountHeld() ? 'تأكيد الحضور إدارياً وفك تعليق المبلغ' : 'تأكيد الحضور إدارياً' }}
                            </button>
                        </form>
                    </div>
                @endif
            </div>
        @endif

        <!-- Financial & Gateway Breakdown -->
        <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
            <div class="card py-3.5">
                <div class="text-xs text-slate-500 font-bold">صافي مقدم الخدمة (للمحفظة)</div>
                <div class="text-xl font-black text-emerald-700 mt-1">{{ number_format((float) $invoice->amount, 2) }} ر.س</div>
            </div>
            <div class="card py-3.5">
                <div class="text-xs text-slate-500 font-bold">رسوم البوابة</div>
                <div class="text-xl font-black text-slate-800 mt-1">{{ number_format((float) $invoice->gateway_fee_amount, 2) }} ر.س</div>
                <div class="text-[11px] text-slate-400">({{ $invoice->gateway_fee_percentage }}%)</div>
            </div>
            <div class="card py-3.5">
                <div class="text-xs text-slate-500 font-bold">إجمالي ما يدفعه العميل</div>
                <div class="text-xl font-black text-indigo-700 mt-1">{{ number_format((float) $invoice->total_payable, 2) }} ر.س</div>
            </div>
            <div class="card py-3.5">
                <div class="text-xs text-slate-500 font-bold">وسيلة الدفع / المرجع</div>
                <div class="text-sm font-black text-slate-800 mt-1">{{ $invoice->paymentMethodCleanLabel() }}</div>
                <div class="text-[11px] font-mono text-slate-500 truncate">{{ $invoice->tamara_order_id ?: ($invoice->telr_order_ref ?: '—') }}</div>
            </div>
        </div>

        <!-- Invoice Template Preview -->
        <div class="max-w-3xl mx-auto">
            @include($invoice->templateView(), [
                'invoice' =>$invoice,
                'provider' =>$invoice->provider,
                'attachmentUrl' =>$invoice->quote_attachment_path ? route('admin.providers.invoices.attachment', $invoice) : null,
            ])
        </div>
    </div>
</x-app-layout>
