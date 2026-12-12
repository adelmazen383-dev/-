<x-app-layout>
    <x-slot name="header">فواتير مقدمي الخدمات (قسم مستقل)</x-slot>

    <div class="space-y-5">
        <div class="card">
            <form method="GET" class="grid grid-cols-1 sm:grid-cols-6 gap-3">
                <input type="text" name="search" value="{{ request('search') }}" class="form-input" placeholder="رقم الفاتورة، العميل، مقدم الخدمة...">
                <select name="provider_id" class="form-input">
                    <option value="">كل مقدمي الخدمات</option>
                    @foreach($providers as $p)
                        <option value="{{ $p->id }}" {{ (string) request('provider_id') === (string) $p->id ? 'selected' : '' }}>{{ $p->business_name }}</option>
                    @endforeach
                </select>
                <select name="service_type" class="form-input">
                    <option value="">كل أنواع الخدمات</option>
                    @foreach($serviceTypes as $t)
                        <option value="{{ $t['value'] }}" {{ request('service_type') === $t['value'] ? 'selected' : '' }}>{{ $t['icon'] }} {{ $t['label'] }}</option>
                    @endforeach
                </select>
                <select name="status" class="form-input">
                    <option value="">كل حالات الدفع</option>
                    <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>بانتظار الدفع</option>
                    <option value="paid" {{ request('status') === 'paid' ? 'selected' : '' }}>مدفوعة ومؤكدة</option>
                    <option value="failed" {{ request('status') === 'failed' ? 'selected' : '' }}>فشلت</option>
                </select>
                <select name="attendance_status" class="form-input">
                    <option value="">كل حالات الحضور</option>
                    <option value="overdue_held" {{ request('attendance_status') === 'overdue_held' ? 'selected' : '' }}>مبالغ معلقة متأخرة (+{{ $overdueHeldHours ?? 48 }} ساعة)</option>
                    <option value="failed_delivery" {{ request('attendance_status') === 'failed_delivery' ? 'selected' : '' }}>فشل إرسال رمز الواتساب</option>
                    <option value="held" {{ request('attendance_status') === 'held' ? 'selected' : '' }}>مبلغ معلق (بانتظار الرمز)</option>
                    <option value="awaiting" {{ request('attendance_status') === 'awaiting' ? 'selected' : '' }}>بانتظار رمز الحضور</option>
                    <option value="verified" {{ request('attendance_status') === 'verified' ? 'selected' : '' }}>تم التحقق من الحضور</option>
                </select>
                <div class="flex gap-2">
                    <button type="submit" class="btn btn-indigo flex-1">بحث</button>
                    <a href="{{ route('admin.providers.invoices.index') }}" class="btn btn-ghost">إعادة</a>
                </div>
            </form>

            @if(($overdueHeldCount ?? 0) > 0 || ($failedDeliveryCount ?? 0) > 0)
                <div class="flex flex-wrap items-center gap-2 mt-3 pt-3 border-t border-slate-100">
                    <span class="text-[11.5px] font-extrabold text-slate-500">تصفية سريعة للتنبيهات:</span>
                    @if(($overdueHeldCount ?? 0) > 0)
                        <a href="{{ route('admin.providers.invoices.index', ['attendance_status' => 'overdue_held']) }}"
                           class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-extrabold border {{ request('attendance_status') === 'overdue_held' ? 'bg-rose-600 text-white border-rose-600' : 'bg-rose-50 text-rose-900 border-rose-300 hover:bg-rose-100' }}">
                            مبالغ معلقة متأخرة (+{{ $overdueHeldHours ?? 48 }} س)
                            <span class="px-1.5 py-0.2 rounded-full {{ request('attendance_status') === 'overdue_held' ? 'bg-white/25 text-white' : 'bg-rose-200 text-rose-950' }} text-[10.5px] font-black">{{ $overdueHeldCount }}</span>
                        </a>
                    @endif
                    @if(($failedDeliveryCount ?? 0) > 0)
                        <a href="{{ route('admin.providers.invoices.index', ['attendance_status' => 'failed_delivery']) }}"
                           class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-extrabold border {{ request('attendance_status') === 'failed_delivery' ? 'bg-amber-600 text-white border-amber-600' : 'bg-amber-50 text-amber-950 border-amber-300 hover:bg-amber-100' }}">
                            فشل إرسال رمز الواتساب
                            <span class="px-1.5 py-0.2 rounded-full {{ request('attendance_status') === 'failed_delivery' ? 'bg-white/25 text-white' : 'bg-amber-200 text-amber-950' }} text-[10.5px] font-black">{{ $failedDeliveryCount }}</span>
                        </a>
                    @endif
                </div>
            @endif
        </div>

        <div class="card p-0 overflow-hidden">
            @if($invoices->isEmpty())
                <div class="p-10 text-center text-slate-400 text-sm">لا توجد فواتير مطابقة.</div>
            @else
                <div class="overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>رقم الفاتورة</th>
                                <th>مقدم الخدمة</th>
                                <th>النوع</th>
                                <th>العميل</th>
                                <th>صافي المحفظة</th>
                                <th>إجمالي العميل</th>
                                <th>الحالة</th>
                                <th>المحفظة</th>
                                <th>التاريخ</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($invoices as $inv)
                                <tr>
                                    <td class="font-mono text-xs font-extrabold text-indigo-700">{{ $inv->invoice_number }}</td>
                                    <td>
                                        <a href="{{ route('admin.providers.show', $inv->provider) }}" class="font-bold text-slate-900 hover:text-indigo-700">
                                            {{ $inv->provider?->business_name }}
                                        </a>
                                    </td>
                                    <td>
                                        <span class="px-2 py-0.5 rounded-full text-[10.5px] font-bold border {{ $inv->serviceTypeEnum()->badgeClasses() }}">
                                            {{ $inv->serviceTypeEnum()->label() }}
                                        </span>
                                    </td>
                                    <td>
                                        <div class="font-bold text-xs">{{ $inv->customer_name }}</div>
                                        <div class="text-[11px] text-slate-500" dir="ltr">{{ $inv->customer_phone }}</div>
                                    </td>
                                    <td class="font-black text-emerald-700">{{ number_format((float) $inv->amount, 2) }} ر.س</td>
                                    <td class="text-xs font-bold text-slate-600">{{ number_format((float) $inv->total_payable, 2) }} ر.س</td>
                                    <td>
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $inv->isPaid() ? 'bg-emerald-100 text-emerald-800' : ($inv->status === 'failed' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800') }}">
                                            {{ $inv->statusLabel() }}
                                        </span>
                                    </td>
                                    <td class="text-xs font-bold">
                                        @if($inv->isWalletCredited())
                                            <span class="px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-800">أُضيفت</span>
                                        @elseif($inv->isHeldOverdue($overdueHeldHours ?? 48))
                                            <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-900 border border-rose-300 font-extrabold">
                                                متأخر ({{ $inv->heldDurationLabel() }})
                                            </span>
                                        @elseif($inv->isAmountHeld())
                                            <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-900">مبلغ معلق (بانتظار الرمز)</span>
                                        @elseif($inv->requiresAttendanceVerification() && ! $inv->isAttendanceVerified())
                                            <span class="text-slate-500">بانتظار الرمز</span>
                                        @else
                                            —
                                        @endif
                                        @if($inv->requiresAttendanceVerification() && ! $inv->isAttendanceVerified() && $inv->attendance_code_delivery_status === 'failed')
                                            <div class="mt-1">
                                                <span class="px-2 py-0.5 rounded-full bg-rose-50 text-rose-800 border border-rose-200 text-[10px] font-bold">
                                                    {{ $inv->isPendingAutoRetry() ? 'إعادة محاولة واتساب تلقائية' : 'فشل إرسال الواتساب' }}
                                                </span>
                                            </div>
                                        @endif
                                    </td>
                                    <td class="text-xs text-slate-500">{{ $inv->created_at->format('Y-m-d H:i') }}</td>
                                    <td><a href="{{ route('admin.providers.invoices.show', $inv) }}" class="btn btn-indigo btn-sm">عرض</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="p-4 border-t border-slate-100">{{ $invoices->links() }}</div>
            @endif
        </div>
    </div>
</x-app-layout>
