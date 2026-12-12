@extends('layouts.provider', ['title' =>'فاتورة ' . $invoice->invoice_number, 'header' =>'تفاصيل الفاتورة ' . $invoice->invoice_number])

@section('content')
    <div class="space-y-5">
        <!-- Action Bar -->
        <div class="p-card flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="font-mono text-sm font-black text-indigo-700">{{ $invoice->invoice_number }}</span>
                    @if($invoice->isPaid())
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800">مدفوعة ومؤكدة</span>
                    @elseif($invoice->status === 'failed')
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-rose-100 text-rose-800">فشلت العملية</span>
                    @else
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-100 text-amber-800">بانتظار سداد العميل</span>
                    @endif
                    @if($invoice->isWalletCredited())
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-indigo-100 text-indigo-800">أُضيفت لمحفظتك ({{ number_format((float) $invoice->amount, 2) }} ر.س)</span>
                    @elseif($invoice->isAmountHeld())
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-extrabold bg-amber-100 text-amber-900 border border-amber-300">مبلغ معلق لحين إدخال رمز التحقق ({{ number_format((float) $invoice->amount, 2) }} ر.س)</span>
                    @elseif($invoice->requiresAttendanceVerification() && $invoice->isAttendanceVerified())
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-100 text-emerald-800">تم تأكيد حضور العميل</span>
                    @elseif($invoice->requiresAttendanceVerification())
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-sky-100 text-sky-900">بانتظار رمز التحقق عند الحضور</span>
                    @endif
                </div>
                <p class="text-xs text-slate-500 mt-1">تاريخ الإصدار: {{ $invoice->created_at->format('Y-m-d H:i') }}</p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button type="button"
                        onclick="navigator.clipboard.writeText('{{ $invoice->public_payment_url }}').then(() =>alert('تم نسخ رابط الفاتورة والدفع للعميل!'))"
                        class="px-3.5 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-extrabold">
                    نسخ رابط الدفع للعميل
                </button>

                @php
                    $waPhone = preg_replace('/[^0-9]/', '', (string) $invoice->customer_phone);
                    if (str_starts_with($waPhone, '05')) { $waPhone = '966' . substr($waPhone, 1); }
                    $waText = urlencode("مرحباً {$invoice->customer_name}،\nإليك رابط فاتورة ({$invoice->title}) بقيمة " . number_format((float) $invoice->amount, 2) . " ر.س:\n{$invoice->public_payment_url}");
                @endphp
                <a href="https://wa.me/{{ $waPhone }}?text={{ $waText }}" target="_blank"
                   class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold">
                    إرسال عبر واتساب
                </a>

                <a href="{{ route('provider.invoices.print', $invoice) }}" target="_blank"
                   class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-800 text-xs font-bold">
                    طباعة
                </a>

                @if($provider->isServicedSuites() && $provider->canOperate())
                    <a href="{{ route('provider.contracts.create', ['invoice_id' => $invoice->id]) }}"
                       class="px-3.5 py-2 rounded-xl bg-[#064e3b] hover:bg-emerald-800 text-white text-xs font-extrabold transition">
                        إنشاء عقد إلكتروني لهذه الفاتورة
                    </a>
                @endif

                @if(!$invoice->isPaid())
                    <form method="POST" action="{{ route('provider.invoices.check-status', $invoice) }}" class="inline">
                        @csrf
                        <button type="submit" class="px-3.5 py-2 rounded-xl bg-amber-100 hover:bg-amber-200 text-amber-900 text-xs font-extrabold">
                            تحديث حالة الدفع
                        </button>
                    </form>
                @endif
            </div>
        </div>

        <!-- Attendance Verification Code Box (Mandatory Before Releasing Funds to Wallet) -->
        @if($invoice->requiresAttendanceVerification())
            <div id="attendance-verify-box"
                 class="p-card {{ $invoice->isAttendanceVerified() ? 'border-emerald-300 bg-emerald-50/50' : ($invoice->isAmountHeld() ? 'border-2 border-amber-400 bg-amber-50/70' : 'border-sky-200 bg-sky-50/40') }}">
                @if($invoice->isAttendanceVerified())
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="w-7 h-7 rounded-lg bg-emerald-600 text-white flex items-center justify-center shrink-0">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                </span>
                                <h3 class="text-sm font-black text-emerald-950">تم التحقق من حضور مقدم الخدمة للعميل بنجاح</h3>
                            </div>
                            <p class="text-xs text-emerald-800 mt-1.5 leading-relaxed">
                                تم التوثيق بتاريخ <strong dir="ltr">{{ $invoice->attendance_verified_at->format('Y-m-d H:i') }}</strong>.
                                @if($invoice->isWalletCredited())
                                    تم تحرير مبلغ <strong>{{ number_format((float) $invoice->amount, 2) }} ر.س</strong> وإضافته إلى رصيد محفظتك.
                                @else
                                    بمجرد سداد العميل للفاتورة سيُضاف المبلغ مباشرة إلى رصيد محفظتك.
                                @endif
                            </p>
                        </div>
                        <a href="{{ route('provider.wallet') }}" class="px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-extrabold text-center shrink-0">
                            عرض محفظتي
                        </a>
                    </div>
                @else
                    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="w-7 h-7 rounded-lg {{ $invoice->isAmountHeld() ? 'bg-amber-500' : 'bg-sky-600' }} text-white flex items-center justify-center shrink-0">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                </span>
                                <h3 class="text-sm font-black {{ $invoice->isAmountHeld() ? 'text-amber-950' : 'text-slate-900' }}">
                                    {{ $invoice->isAmountHeld() ? 'المبلغ معلق (' . number_format((float) $invoice->amount, 2) . ' ر.س) — أدخل رمز التحقق من العميل لإضافته للمحفظة' : 'تأكيد حضور مقدم الخدمة للعميل (رمز التحقق)' }}
                                </h3>
                            </div>
                            <p class="text-xs {{ $invoice->isAmountHeld() ? 'text-amber-900' : 'text-slate-600' }} mt-1.5 leading-relaxed">
                                @if($invoice->isAmountHeld())
                                    تم سداد الفاتورة من العميل بنجاح، والمبلغ محفوظ حالياً <strong>كمبلغ معلق</strong> ولا يُضاف لرصيد محفظتك إلا بعد إدخال رمز التحقق السري المرسل تلقائياً من الإدارة إلى واتساب العميل عند حضورك.
                                @else
                                    أرسلت الإدارة رمز تحقق سري مكون من 6 أرقام تلقائياً إلى واتساب العميل (<span class="font-mono font-bold" dir="ltr">{{ $invoice->customer_phone }}</span>). عند حضورك للعميل، اطلب منه الرمز وأدخله هنا؛ لن ينزل مبلغ الفاتورة في محفظتك حتى لو اندفعت إلا بإدخال هذا الرمز.
                                @endif
                            </p>
                            @if($invoice->isAttendanceLocked())
                                <p class="text-xs font-extrabold text-rose-700 mt-2">
                                    تم إيقاف التحقق مؤقتاً بسبب تكرار المحاولات الخاطئة حتى {{ $invoice->attendance_code_locked_until->format('H:i') }}.
                                </p>
                            @endif
                        </div>

                        <form method="POST" action="{{ route('provider.invoices.verify-attendance', $invoice) }}"
                              class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 shrink-0 w-full lg:w-auto">
                            @csrf
                            <input type="text"
                                   name="verification_code"
                                   value="{{ old('verification_code') }}"
                                   inputmode="numeric"
                                   autocomplete="one-time-code"
                                   maxlength="6"
                                   required
                                   {{ $invoice->isAttendanceLocked() ? 'disabled' : '' }}
                                   placeholder="رمز من 6 أرقام"
                                   dir="ltr"
                                   class="p-input bg-white text-center font-mono text-base font-black tracking-[0.25em] sm:w-44">
                            <button type="submit"
                                    {{ $invoice->isAttendanceLocked() ? 'disabled' : '' }}
                                    class="px-5 py-2.5 rounded-xl {{ $invoice->isAmountHeld() ? 'bg-amber-600 hover:bg-amber-700' : 'bg-[#064e3b] hover:bg-emerald-900' }} text-white text-xs sm:text-sm font-black shadow transition disabled:opacity-50 cursor-pointer whitespace-nowrap">
                                {{ $invoice->isAmountHeld() ? 'تأكيد وتحرير المبلغ للمحفظة' : 'تأكيد رمز الحضور' }}
                            </button>
                        </form>
                    </div>
                    @error('verification_code')
                        <p class="text-rose-700 text-xs font-extrabold mt-2">{{ $message }}</p>
                    @enderror
                @endif
            </div>
        @endif

        <!-- Customer Payment Link Box -->
        <div class="p-card bg-slate-50">
            <label class="block text-xs font-extrabold text-slate-700 mb-1.5">رابط الفاتورة والدفع العام (شاركه مع عميلك):</label>
            <div class="flex flex-col sm:flex-row gap-2">
                <input type="text" readonly value="{{ $invoice->public_payment_url }}" class="p-input bg-white font-mono text-xs" dir="ltr">
                <a href="{{ $invoice->public_payment_url }}" target="_blank"
                   class="px-4 py-2 rounded-xl bg-slate-900 text-white text-xs font-bold text-center shrink-0">
                    معاينة صفحة العميل ↗
                </a>
            </div>
        </div>

        <!-- Invoice Template Preview -->
        <div>
            @include($invoice->templateView(), [
                'invoice' =>$invoice,
                'provider' =>$provider,
                'attachmentUrl' =>$invoice->quote_attachment_path ? route('provider.invoices.attachment', $invoice) : null,
            ])
        </div>
    </div>
@endsection
