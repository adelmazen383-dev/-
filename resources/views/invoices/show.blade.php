<x-app-layout>
    <x-slot name="header">تفاصيل الفاتورة #{{ $invoice->invoice_number }}</x-slot>

    <!-- Top Action Bar for Smart Card -->
    <div class="mb-5 p-3.5 rounded-xl bg-amber-50 border border-amber-200 flex flex-col md:flex-row items-center justify-between gap-3">
        <div class="flex items-center gap-2.5">
            <div class="w-9 h-9 rounded-lg bg-amber-100 text-amber-800 flex items-center justify-center text-lg font-bold shrink-0">
                🪪
            </div>
            <div>
                <h2 class="text-sm font-bold text-slate-800 leading-tight">كارت حجز الوحدة السكنية الذكي جاهز</h2>
                <p class="text-xs text-slate-500">تم حفظ الفاتورة تلقائياً ويمكنك استعراض الكارت، طباعته، أو إرساله للعميل</p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('invoices.booking-card', $invoice) }}" target="_blank"
               class="btn btn-sm" style="background: #c59b63; color: white; border: none; font-weight:700;">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                فتح الكارت (طباعة / PNG)
            </a>

            @if($invoice->isSindi())
                <a href="{{ route('invoices.print', $invoice) }}" target="_blank"
                   class="btn btn-sm" style="background: linear-gradient(135deg, #c59b63 0%, #8c734b 100%); color: white; border: none; font-weight:800; box-shadow: 0 2px 6px rgba(197, 155, 99, 0.4);">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    ✨ فاتورة Sindi Residence (طباعة / PNG)
                </a>
                <a href="{{ route('invoices.print', ['invoice' => $invoice, 'design' => 'taotheeq']) }}" target="_blank"
                   class="text-xs text-slate-500 hover:text-slate-800 underline">
                    (معاينة قالب توثيق العقود)
                </a>
            @else
                <a href="{{ route('invoices.print', $invoice) }}" target="_blank"
                   class="btn btn-sm" style="background: #8b6914; color: white; border: none; font-weight:700;">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    فتح الفاتورة (طباعة / PNG)
                </a>
                <a href="{{ route('invoices.print', ['invoice' => $invoice, 'design' => 'sindi']) }}" target="_blank"
                   class="text-xs text-amber-700 hover:text-amber-900 underline">
                    (معاينة قالب Sindi Residence)
                </a>
            @endif

            @php
                $cleanPhone = preg_replace('/[^0-9]/', '', $invoice->phone);
                if (str_starts_with($cleanPhone, '05')) $cleanPhone = '966' . substr($cleanPhone, 1);
                elseif (str_starts_with($cleanPhone, '01')) $cleanPhone = '20' . substr($cleanPhone, 1);
                elseif (str_starts_with($cleanPhone, '5')) $cleanPhone = '966' . $cleanPhone;

                $invoiceLink = route('invoices.public', $invoice->booking_card_token);
                $portalPayLink = route('booking-card.show', $invoice->booking_card_token);

                $brandTitle = $invoice->isSindi() ? 'Sindi Residence - برج داماك الجوهرة 🏢' : 'منصة توثيق العقود 📑';
                $whatsappMessage = "مرحباً أستاذ/ة " . $invoice->customer_name . "،\n"
                                 . "يسعدنا تأكيد حجزكم في *" . $brandTitle . "*\n\n"
                                 . "🧾 *فاتورة وتفاصيل الحجز:*\n" . $invoiceLink . "\n\n";

                if ($invoice->isPending()) {
                    $whatsappMessage .= "💳 *رابط السداد واختيار وسيلة الدفع (Apple Pay / مدى / تابي / تمارا):*\n" . $portalPayLink . "\n\n";
                }
                $whatsappMessage .= "شكراً لاختياركم سكننا.";
                $whatsappLink = "https://wa.me/" . $cleanPhone . "?text=" . urlencode($whatsappMessage);
            @endphp

            <a href="{{ $whatsappLink }}" target="_blank"
               class="btn btn-sm" style="background: #25d366; color: white; border: none; font-weight:700;">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="currentColor"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347z"/><path d="M12 0C5.373 0 0 5.373 0 12c0 2.625.846 5.059 2.284 7.034L.789 23.492a.5.5 0 00.613.613l4.458-1.495A11.952 11.952 0 0012 24c6.627 0 12-5.373 12-12S18.627 0 12 0zm0 22c-2.352 0-4.55-.758-6.336-2.065l-.442-.332-3.262 1.093 1.093-3.262-.332-.442A9.96 9.96 0 012 12C2 6.477 6.477 2 12 2s10 4.477 10 10-4.477 10-10 10z"/></svg>
                واتساب
            </a>

            <button type="button" onclick="navigator.clipboard.writeText('{{ $portalPayLink }}').then(() => alert('تم نسخ رابط بوابة السداد للعميل!'))" class="btn btn-emerald btn-sm" style="background:#059669; color:white;">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                نسخ رابط الدفع للعميل
            </button>

            <button type="button" onclick="navigator.clipboard.writeText('{{ $invoiceLink }}').then(() => alert('تم نسخ رابط الفاتورة!'))" class="btn btn-ghost btn-sm">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3"/></svg>
                نسخ رابط الفاتورة
            </button>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <!-- Main Info -->
        <div class="lg:col-span-2 space-y-5">

            <!-- Status Box -->
            @if($invoice->isPaid())
                <div class="bg-emerald-50 border border-emerald-200 p-3 rounded-xl text-center">
                    <p class="text-emerald-700 text-sm font-bold">✅ تم الدفع بنجاح</p>
                    @if($invoice->paid_at)
                        <p class="text-emerald-600 text-xs mt-0.5">{{ $invoice->paid_at->format('Y/m/d H:i') }}</p>
                    @endif
                </div>
            @elseif($invoice->isPending())
                <div class="bg-amber-50 border border-amber-200 p-3 rounded-xl text-center">
                    <p class="text-amber-800 text-sm font-bold">⏳ بانتظار الدفع</p>
                </div>
            @else
                <div class="bg-rose-50 border border-rose-200 p-3 rounded-xl text-center">
                    <p class="text-rose-700 text-sm font-bold">❌ {{ $invoice->statusLabel() }}</p>
                </div>
            @endif

            <!-- Invoice Details Card -->
            <div class="card">
                <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 mb-6">
                    <div>
                        <p class="text-slate-600 text-sm">رقم الفاتورة</p>
                        <p class="text-2xl font-black text-indigo-500 font-mono">{{ $invoice->invoice_number }}</p>
                    </div>
                    <span class="badge {{ $invoice->statusBadgeClass() }}" style="font-size:14px;padding:6px 16px;">
                        {{ $invoice->statusLabel() }}
                    </span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-y-5 gap-x-6">
                    <div>
                        <p class="text-slate-500 text-xs font-bold mb-1">اسم العميل</p>
                        <p class="text-slate-800 font-semibold">{{ $invoice->customer_name }}</p>
                    </div>
                    <div>
                        <p class="text-slate-500 text-xs font-bold mb-1">رقم الهاتف</p>
                        <p class="text-slate-700 font-mono" dir="ltr">{{ $invoice->phone }}</p>
                    </div>
                    <div>
                        <p class="text-slate-500 text-xs font-bold mb-1">الرقم القومي / الهوية</p>
                        <p class="text-slate-700 font-mono">{{ $invoice->national_id }}</p>
                    </div>

                    <div>
                        <p class="text-slate-500 text-xs font-bold mb-1">رقم الجناح / الشقة</p>
                        <p class="text-slate-800 font-bold text-lg">{{ $invoice->suite_number ?: $invoice->apartment_number }}</p>
                    </div>
                    <div>
                        <p class="text-slate-500 text-xs font-bold mb-1">تاريخ الدخول</p>
                        <p class="text-slate-700 font-semibold">{{ $invoice->check_in_date ? $invoice->check_in_date->format('Y/m/d') : '—' }}</p>
                    </div>
                    <div>
                        <p class="text-slate-500 text-xs font-bold mb-1">تاريخ الخروج</p>
                        <p class="text-slate-700 font-semibold">{{ $invoice->check_out_date ? $invoice->check_out_date->format('Y/m/d') : '—' }}</p>
                    </div>

                    <div>
                        <p class="text-slate-500 text-xs font-bold mb-1">المبلغ المتفق عليه</p>
                        <p class="text-slate-800 font-bold text-lg">{{ number_format($invoice->agreed_amount ?? $invoice->amount, 2) }} ر.س</p>
                    </div>
                    <div>
                        <p class="text-slate-500 text-xs font-bold mb-1">المبلغ المطلوب دفعه (الفاتورة)</p>
                        <p class="text-emerald-500 font-bold text-lg">{{ number_format($invoice->amount, 2) }} ر.س</p>
                    </div>
                    <div>
                        <p class="text-slate-500 text-xs font-bold mb-1">المبلغ المتبقي</p>
                        <p class="text-rose-500 font-bold text-lg">{{ number_format($invoice->remaining_amount, 2) }} ر.س</p>
                    </div>

                    <div>
                        <p class="text-slate-500 text-xs font-bold mb-1">التأمين المسترد</p>
                        <p class="text-amber-600 font-bold">{{ number_format($invoice->deposit_amount ?? 0, 2) }} ر.س</p>
                    </div>

                    <div>
                        <p class="text-slate-500 text-xs font-bold mb-1">طريقة الدفع المحددة</p>
                        <p class="text-indigo-600 font-bold text-sm">{{ $invoice->payment_method_label }}</p>
                    </div>

                    @if(($invoice->fee_amount ?? 0) > 0)
                    <div>
                        <p class="text-slate-500 text-xs font-bold mb-1">رسوم الخدمة والتقسيط (+{{ $invoice->fee_percentage }}%)</p>
                        <p class="text-amber-700 font-bold text-sm">+{{ number_format($invoice->fee_amount, 2) }} ر.س</p>
                    </div>
                    @endif

                    <div>
                        <p class="text-slate-500 text-xs font-bold mb-1">إجمالي رابط بوابة الدفع</p>
                        <p class="text-indigo-700 font-black text-lg font-mono">{{ number_format($invoice->effective_total_payable, 2) }} ر.س</p>
                    </div>

                    <div>
                        <p class="text-slate-500 text-xs font-bold mb-1">تاريخ إنشاء الفاتورة</p>
                        <p class="text-slate-700 text-sm">{{ $invoice->created_at->format('Y/m/d H:i') }}</p>
                    </div>
                </div>

                @if($invoice->notes)
                <div class="mt-5 pt-4 border-t border-slate-100">
                    <p class="text-slate-500 text-xs font-bold mb-1">ملاحظات إضافية</p>
                    <p class="text-slate-700 text-sm">{{ $invoice->notes }}</p>
                </div>
                @endif
            </div>

            <!-- ═══ Actions Card ═══ -->
            <div class="card">
                <h3 class="text-slate-800 font-bold mb-4">إجراءات الدفع والبوابة</h3>
                <div class="flex flex-wrap gap-3">

                    @if($invoice->isPending())
                        <a href="{{ route('booking-card.show', $invoice->booking_card_token) }}" target="_blank" class="btn btn-emerald btn-sm" style="background:#059669; color:white;">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                            فتح صفحة السداد الذكية (Apple Pay / تابي / تمارا)
                        </a>

                        <button type="button" onclick="navigator.clipboard.writeText('{{ route('booking-card.show', $invoice->booking_card_token) }}').then(() => alert('تم نسخ رابط بوابة السداد الذكية للعميل!'))" class="btn btn-ghost btn-sm">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3"/></svg>
                            نسخ رابط السداد للعميل
                        </button>
                    @endif

                    @if($invoice->isPending() && $invoice->telr_transaction_url)
                        <button type="button" onclick="navigator.clipboard.writeText('{{ $invoice->telr_transaction_url }}').then(() => alert('تم نسخ رابط بطاقة الفيزا المباشر!'))" class="btn btn-ghost btn-sm">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z"/></svg>
                            نسخ رابط فيزا المباشر (Telr)
                        </button>
                    @endif

                    @if($invoice->isPending() && $invoice->tamara_url)
                        <button type="button" onclick="navigator.clipboard.writeText('{{ $invoice->tamara_url }}').then(() => alert('تم نسخ رابط تمارا المباشر!'))" class="btn btn-ghost btn-sm">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                            نسخ رابط تمارا المباشر (Tamara)
                        </button>
                    @endif

                    @if(($invoice->isPending() || $invoice->status === 'failed') && ($invoice->telr_order_ref || $invoice->tamara_order_id || $invoice->tamara_order_reference_id))
                        <form method="POST" action="{{ route('invoices.check-status', $invoice) }}" class="inline">
                            @csrf
                            <button type="submit" class="btn btn-indigo btn-sm">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                التحقق من حالة الدفع من البوابة
                            </button>
                        </form>
                    @endif

                    @if($invoice->isPending() && $invoice->payment_method === 'tamara' && !$invoice->tamara_url)
                        <form method="POST" action="{{ route('invoices.retry-tamara', $invoice) }}" class="inline">
                            @csrf
                            <button type="submit" class="btn btn-indigo btn-sm">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                إعادة توليد رابط تمارا
                            </button>
                        </form>
                    @elseif($invoice->isPending() && $invoice->payment_method !== 'tamara' && !$invoice->telr_transaction_url)
                        <form method="POST" action="{{ route('invoices.retry-telr', $invoice) }}" class="inline">
                            @csrf
                            <button type="submit" class="btn btn-indigo btn-sm">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                إعادة توليد رابط الدفع
                            </button>
                        </form>
                    @endif

                    @if($invoice->isPending())
                        <form method="POST" action="{{ route('invoices.mark-as-paid', $invoice) }}" class="inline" onsubmit="return confirm('هل تريد تسجيل هذه الفاتورة كمدفوعة يدوياً؟ سيتم تحديث المبلغ المتبقي.')">
                            @csrf
                            <button type="submit" class="btn btn-sm" style="background:#059669; color:white;">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                تسجيل كمدفوعة يدوياً (كاش / تحويل)
                            </button>
                        </form>
                    @endif

                    @if($invoice->status === 'failed')
                        <form method="POST" action="{{ $invoice->payment_method === 'tamara' ? route('invoices.retry-tamara', $invoice) : route('invoices.retry-telr', $invoice) }}" class="inline">
                            @csrf
                            <button type="submit" class="btn btn-indigo btn-sm">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                إعادة المحاولة — رابط دفع جديد
                            </button>
                        </form>
                    @endif

                    @if($invoice->isPaid())
                        <a href="{{ route('contracts.create', ['invoice_id' => $invoice->id]) }}" class="btn btn-sm" style="background:#059669; color:white;">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            إنشاء عقد إيجار لهذا العميل (تعبئة تلقائية)
                        </a>
                    @endif
                </div>

                {{-- Context message --}}
                @if($invoice->isPending() && ($invoice->telr_transaction_url || $invoice->tamara_url))
                <div class="mt-4 p-3 rounded-xl bg-amber-500/10 border border-amber-500/20">
                    <p class="text-sm font-semibold text-amber-700">
                        📤 يمكنك إرسال الكارت الذكي للعميل عبر الواتساب متضمناً رابط السداد، واضغط "التحقق من حالة الدفع" لتحديث الحالة تلقائياً بعد السداد.
                    </p>
                </div>
                @elseif($invoice->isPending() && !$invoice->telr_transaction_url && !$invoice->tamara_url)
                <div class="mt-4 p-3 rounded-xl bg-rose-500/10 border border-rose-500/20">
                    <p class="text-sm font-semibold text-rose-500">
                        ⚠️ لم يتم توليد رابط الدفع بعد. تأكد من إعدادات بوابة الدفع في ملف .env ثم اضغط "إعادة توليد رابط الدفع".
                    </p>
                </div>
                @elseif($invoice->isPaid())
                <div class="mt-4 p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/20">
                    <p class="text-sm font-semibold text-emerald-600">
                        🎉 تم الدفع بنجاح! يمكنك الآن إنشاء العقد الموثق للعميل.
                    </p>
                </div>
                @endif
            </div>
        </div>

        <!-- Sidebar -->
        <div class="lg:col-span-1 space-y-6">
            <div class="card">
                <h3 class="text-slate-800 font-bold mb-4 flex items-center gap-2">
                    <svg class="w-5 h-5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    بيانات بوابة الدفع (Telr / Tamara)
                </h3>
                <div class="space-y-4 text-sm">
                    <div class="p-3 bg-emerald-50 rounded-lg border border-emerald-200">
                        <p class="text-emerald-800 text-xs font-bold mb-1 flex items-center justify-between">
                            <span>🌐 رابط بوابة سداد العميل (الذكي)</span>
                            <span class="text-[10px] bg-emerald-200 text-emerald-800 px-1.5 py-0.5 rounded font-bold">Apple Pay / تابي / تمارا</span>
                        </p>
                        <a href="{{ route('booking-card.show', $invoice->booking_card_token) }}" target="_blank" class="text-emerald-700 text-xs underline break-all font-bold block mb-2">{{ route('booking-card.show', $invoice->booking_card_token) }}</a>
                        <button type="button" onclick="navigator.clipboard.writeText('{{ route('booking-card.show', $invoice->booking_card_token) }}').then(() => alert('✅ تم نسخ رابط بوابة السداد للعميل!'))" class="btn btn-sm w-full" style="background:#059669; color:white; font-size:11px;">
                            📋 نسخ رابط السداد لإرساله للعميل
                        </button>
                    </div>

                    <div>
                        <p class="text-slate-500 text-xs font-bold mb-1">الرقم المرجعي (Telr Order Ref)</p>
                        <p class="text-slate-700 font-mono text-xs break-all">{{ $invoice->telr_order_ref ?? 'لم يتم التوليد بعد' }}</p>
                    </div>
                    @if($invoice->telr_transaction_url)
                    <div>
                        <p class="text-slate-500 text-xs font-bold mb-1">رابط الدفع المباشر (Telr / مدى / فيزا / Apple Pay)</p>
                        <a href="{{ $invoice->telr_transaction_url }}" target="_blank" class="text-slate-600 text-xs underline break-all font-semibold">{{ Str::limit($invoice->telr_transaction_url, 45) }}</a>
                    </div>
                    @endif
                    @if($invoice->tabby_url)
                    <div>
                        <p class="text-slate-500 text-xs font-bold mb-1">رابط تابي المباشر (Tabby Pay-in-4)</p>
                        <a href="{{ $invoice->tabby_url }}" target="_blank" class="text-emerald-600 text-xs underline break-all font-semibold">{{ Str::limit($invoice->tabby_url, 45) }}</a>
                    </div>
                    @endif
                    @if($invoice->tamara_url || $invoice->tamara_order_id || $invoice->tamara_status)
                    <div class="p-3 bg-amber-50 rounded-lg border border-amber-200 space-y-2">
                        <p class="text-amber-900 text-xs font-bold">🟠 تفاصيل جلسة تمارا (Tamara)</p>
                        @if($invoice->tamara_status)
                        <div>
                            <span class="text-[11px] text-amber-700 block">حالة الطلب في تمارا:</span>
                            <span class="text-xs font-bold text-amber-950">{{ $invoice->tamaraStatusLabel() }}</span>
                        </div>
                        @endif
                        @if($invoice->tamara_order_id)
                        <div>
                            <span class="text-[11px] text-amber-700 block">معرف طلب تمارا (Order ID):</span>
                            <span class="text-[11px] font-mono text-slate-700 break-all">{{ $invoice->tamara_order_id }}</span>
                        </div>
                        @endif
                        @if($invoice->tamara_order_reference_id)
                        <div>
                            <span class="text-[11px] text-amber-700 block">المرجع (Reference ID):</span>
                            <span class="text-[11px] font-mono text-slate-700 break-all">{{ $invoice->tamara_order_reference_id }}</span>
                        </div>
                        @endif
                        @if($invoice->tamara_url)
                        <div>
                            <span class="text-[11px] text-amber-700 block">رابط تمارا المباشر:</span>
                            <a href="{{ $invoice->tamara_url }}" target="_blank" class="text-amber-700 text-xs underline break-all font-semibold">{{ Str::limit($invoice->tamara_url, 45) }}</a>
                        </div>
                        @endif
                    </div>
                    @endif
                    <div>
                        <p class="text-slate-500 text-xs font-bold mb-1">رمز الكارت الذكي (Token)</p>
                        <p class="text-slate-500 font-mono text-[11px] break-all">{{ $invoice->booking_card_token }}</p>
                    </div>

                    <!-- Manual link update form -->
                    <div class="pt-3 border-t border-slate-100">
                        <button type="button" onclick="document.getElementById('manual-link-form').classList.toggle('hidden')" class="text-xs text-indigo-600 hover:text-indigo-800 font-bold flex items-center gap-1">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                            {{ $invoice->telr_transaction_url || $invoice->tabby_url || $invoice->tamara_url ? 'تعديل روابط وإعدادات الدفع يدوياً' : 'إدخال روابط دفع يدوياً' }}
                        </button>
                        <form id="manual-link-form" method="POST" action="{{ route('invoices.update-payment-link', $invoice) }}" class="hidden mt-3 space-y-2">
                            @csrf
                            <div>
                                <label class="text-[11px] text-slate-500 block mb-1">طريقة الدفع للفاتورة:</label>
                                <select name="payment_method" class="w-full text-xs rounded border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">
                                    <option value="all" {{ $invoice->payment_method === 'all' ? 'selected' : '' }}>مرن (العميل يختار في الكارت)</option>
                                    <option value="standard" {{ $invoice->payment_method === 'standard' ? 'selected' : '' }}>مدى / فيزا (+{{ \App\Models\Setting::getFeePercentage('standard') }}% رسوم)</option>
                                    <option value="apple_pay" {{ $invoice->payment_method === 'apple_pay' ? 'selected' : '' }}>Apple Pay (+{{ \App\Models\Setting::getFeePercentage('apple_pay') }}% رسوم)</option>
                                    <option value="tabby" {{ $invoice->payment_method === 'tabby' ? 'selected' : '' }}>تابي Tabby (+{{ \App\Models\Setting::getFeePercentage('tabby') }}% رسوم تقسيط)</option>
                                    <option value="tamara" {{ $invoice->payment_method === 'tamara' ? 'selected' : '' }}>تمارا Tamara (+{{ \App\Models\Setting::getFeePercentage('tamara') }}% رسوم تقسيط)</option>
                                </select>
                            </div>
                            <div>
                                <label class="text-[11px] text-slate-500 block mb-1">رابط الدفع الرئيسي (Telr / بوابة الدفع):</label>
                                <input type="url" name="telr_transaction_url" value="{{ old('telr_transaction_url', $invoice->telr_transaction_url) }}" placeholder="https://..." class="w-full text-xs rounded border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">
                            </div>
                            <div>
                                <label class="text-[11px] text-slate-500 block mb-1">رابط تابي المباشر (اختياري):</label>
                                <input type="url" name="tabby_url" value="{{ old('tabby_url', $invoice->tabby_url) }}" placeholder="https://..." class="w-full text-xs rounded border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">
                            </div>
                            <div>
                                <label class="text-[11px] text-slate-500 block mb-1">رابط تمارا المباشر (اختياري):</label>
                                <input type="url" name="tamara_url" value="{{ old('tamara_url', $invoice->tamara_url) }}" placeholder="https://..." class="w-full text-xs rounded border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">
                            </div>
                            <div>
                                <label class="text-[11px] text-slate-500 block mb-1">الرقم المرجعي (اختياري):</label>
                                <input type="text" name="telr_order_ref" value="{{ old('telr_order_ref', $invoice->telr_order_ref) }}" placeholder="Ref #..." class="w-full text-xs rounded border-slate-300 focus:border-indigo-500 focus:ring-indigo-500">
                            </div>
                            <div class="flex gap-2 pt-1">
                                <button type="submit" class="btn btn-indigo btn-sm text-xs py-1 px-3">حفظ الإعدادات والروابط</button>
                                <button type="button" onclick="document.getElementById('manual-link-form').classList.add('hidden')" class="btn btn-ghost btn-sm text-xs py-1 px-2">إلغاء</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <div class="card bg-slate-50 border-dashed">
                <h4 class="text-xs font-bold text-slate-700 mb-2">تعليمات الكارت والفاتورة:</h4>
                <ul class="text-xs text-slate-500 space-y-1.5 list-disc list-inside">
                    <li>الكارت محفوظ في النظام تلقائياً.</li>
                    <li>يمكنك تحميله كصورة PNG بجودة عالية لأي عميل.</li>
                    <li>إرسال الكارت للعميل اختياري (عبر الواتساب أو نسخ الرابط).</li>
                    <li>بوابة الدفع تحدث حالة الفاتورة فور اكتمال السداد.</li>
                </ul>
            </div>
        </div>
    </div>
</x-app-layout>
