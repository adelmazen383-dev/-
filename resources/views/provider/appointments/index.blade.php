@extends('layouts.provider', ['title' => 'مواعيدي', 'header' => 'مواعيدي والتذكيرات'])

@section('content')
    <div class="space-y-4 min-w-0 max-w-full">
        <!-- Executive Summary Bar -->
        <div class="rounded-xl bg-[#064e3b] border border-emerald-700/40 text-white px-4 py-4 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="min-w-0">
                <div class="flex items-center gap-2 flex-wrap">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-emerald-400/20 text-emerald-200 text-[11px] font-bold">
                        منظّم المواعيد الذكي
                    </span>
                    @if($counts['within48h'] > 0)
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-amber-400 text-slate-950 text-[11px] font-black">
                            {{ $counts['within48h'] }} موعد خلال 48 ساعة
                        </span>
                    @endif
                </div>
                <h2 class="text-sm sm:text-base font-black mt-1">أضف مواعيدك وسنذكّرك بها تلقائياً قبل 48 ساعة في كل زيارة</h2>
                <p class="text-xs text-emerald-100/80 mt-0.5">
                    المواعيد القادمة: <strong>{{ $counts['upcoming'] }}</strong> · المكتملة: <strong>{{ $counts['completed'] }}</strong>
                </p>
            </div>
            <button type="button"
                    onclick="const f=document.getElementById('add-appointment-card'); f.classList.toggle('hidden'); if(!f.classList.contains('hidden')) f.scrollIntoView({behavior:'smooth', block:'start'});"
                    class="inline-flex items-center justify-center gap-1.5 px-4 py-2.5 rounded-lg bg-emerald-400 hover:bg-emerald-300 text-slate-950 font-black text-xs sm:text-sm shadow transition shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/></svg>
                إضافة موعد جديد
            </button>
        </div>

        <!-- Add New Appointment Form -->
        @php
            $showAddForm = $errors->any() || $counts['upcoming'] === 0;
        @endphp
        <div id="add-appointment-card" class="p-card {{ $showAddForm ? '' : 'hidden' }}">
            <div class="flex items-center justify-between gap-2 pb-3 mb-4 border-b border-slate-100">
                <div>
                    <h3 class="text-sm font-black text-slate-900">إضافة موعد جديد</h3>
                    <p class="text-[11.5px] text-slate-500 mt-0.5">يبدأ التنبيه التلقائي داخل الموقع تلقائياً قبل الموعد بـ 48 ساعة.</p>
                </div>
                <button type="button"
                        onclick="document.getElementById('add-appointment-card').classList.add('hidden')"
                        class="text-xs font-bold text-slate-400 hover:text-slate-700 px-2 py-1 rounded-lg">
                    إخفاء
                </button>
            </div>

            <form method="POST" action="{{ route('provider.appointments.store') }}" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label for="title" class="block text-xs font-bold text-slate-700 mb-1">عنوان الموعد <span class="text-rose-500">*</span></label>
                        <input type="text" id="title" name="title" value="{{ old('title') }}" required class="p-input"
                               placeholder="مثال: تسليم شاليه 150، جلسة تصوير، تنسيق قاعة...">
                        @error('title') <p class="text-rose-600 text-xs font-bold mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="appointment_at" class="block text-xs font-bold text-slate-700 mb-1">تاريخ ووقت الموعد <span class="text-rose-500">*</span></label>
                        <input type="datetime-local" id="appointment_at" name="appointment_at" value="{{ old('appointment_at') }}"
                               data-placeholder="اختر تاريخ ووقت الموعد" required class="p-input">
                        @error('appointment_at') <p class="text-rose-600 text-xs font-bold mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="customer_name" class="block text-xs font-bold text-slate-700 mb-1">اسم العميل (اختياري)</label>
                        <input type="text" id="customer_name" name="customer_name" value="{{ old('customer_name') }}" class="p-input"
                               placeholder="الاسم الكامل للعميل">
                        @error('customer_name') <p class="text-rose-600 text-xs font-bold mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="customer_phone" class="block text-xs font-bold text-slate-700 mb-1">جوال العميل (اختياري)</label>
                        <input type="tel" id="customer_phone" name="customer_phone" value="{{ old('customer_phone') }}" class="p-input"
                               placeholder="05xxxxxxxx" dir="ltr">
                        @error('customer_phone') <p class="text-rose-600 text-xs font-bold mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="sm:col-span-2">
                        <label for="location" class="block text-xs font-bold text-slate-700 mb-1">الموقع / رقم الوحدة / القاعة (اختياري)</label>
                        <input type="text" id="location" name="location" value="{{ old('location') }}" class="p-input"
                               placeholder="مثال: حي النرجس، الرياض — شاليه 150">
                        @error('location') <p class="text-rose-600 text-xs font-bold mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div class="sm:col-span-2">
                        <label for="notes" class="block text-xs font-bold text-slate-700 mb-1">ملاحظات إضافية (اختياري)</label>
                        <textarea id="notes" name="notes" rows="2" class="p-input"
                                  placeholder="أي تجهيزات أو تفاصيل مهمة تريد تذكّرها قبل الموعد...">{{ old('notes') }}</textarea>
                        @error('notes') <p class="text-rose-600 text-xs font-bold mt-1">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="flex items-center justify-end pt-2 border-t border-slate-100">
                    <button type="submit" class="w-full sm:w-auto px-5 py-2.5 rounded-xl bg-[#064e3b] hover:bg-emerald-900 text-white text-xs sm:text-sm font-black shadow transition">
                        حفظ الموعد وتفعيل التذكير التلقائي
                    </button>
                </div>
            </form>
        </div>

        <!-- Filter Tabs -->
        <div class="flex items-center gap-2 overflow-x-auto pb-1">
            @php
                $tabs = [
                    'upcoming'  => ['label' => 'القادمة',  'count' => $counts['upcoming']],
                    'completed' => ['label' => 'المكتملة', 'count' => $counts['completed']],
                    'cancelled' => ['label' => 'الملغاة',  'count' => $counts['cancelled']],
                    'all'       => ['label' => 'الكل',     'count' => $counts['upcoming'] + $counts['completed'] + $counts['cancelled']],
                ];
            @endphp
            @foreach($tabs as $key => $tab)
                <a href="{{ route('provider.appointments.index', ['filter' => $key]) }}"
                   class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl text-xs font-extrabold shrink-0 transition {{ $filter === $key ? 'bg-[#064e3b] text-white shadow-xs' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50' }}">
                    <span>{{ $tab['label'] }}</span>
                    <span class="px-1.5 py-0.5 rounded-full text-[10px] font-black {{ $filter === $key ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600' }}">
                        {{ $tab['count'] }}
                    </span>
                </a>
            @endforeach
        </div>

        <!-- Appointments List -->
        @if($appointments->isEmpty())
            <div class="p-card text-center py-10">
                <div class="w-12 h-12 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-700 flex items-center justify-center mx-auto mb-3">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                </div>
                <p class="text-sm font-black text-slate-800">لا توجد مواعيد في هذا القسم حالياً</p>
                <p class="text-xs text-slate-500 mt-1">أضف مواعيدك القادمة وسيقوم النظام بتنبيهك تلقائياً قبل كل موعد بـ 48 ساعة.</p>
            </div>
        @else
            <div class="space-y-3">
                @foreach($appointments as $appt)
                    @php
                        $in48h  = $appt->isWithin48Hours();
                        $urgent = $appt->isUrgent();
                    @endphp
                    <div class="p-card {{ $urgent ? 'border-rose-300 bg-rose-50/30' : ($in48h ? 'border-amber-300 bg-amber-50/30' : '') }}">
                        <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                            <div class="min-w-0 flex-1 space-y-1.5">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <h3 class="text-sm sm:text-base font-black text-slate-900 break-words">{{ $appt->title }}</h3>

                                    @if($urgent)
                                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-black bg-rose-100 text-rose-800 border border-rose-200">
                                            تنبيه عاجل · {{ $appt->remainingLabel() }}
                                        </span>
                                    @elseif($in48h)
                                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-black bg-amber-100 text-amber-900 border border-amber-300">
                                            خلال 48 ساعة · {{ $appt->remainingLabel() }}
                                        </span>
                                    @elseif($appt->isCompleted())
                                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800">مكتمل</span>
                                    @elseif($appt->isCancelled())
                                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-slate-200 text-slate-700">ملغي</span>
                                    @elseif($appt->isOverdue())
                                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600 border border-slate-200">فات موعده</span>
                                    @else
                                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">
                                            {{ $appt->remainingLabel() }}
                                        </span>
                                    @endif
                                </div>

                                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-700">
                                    <span class="inline-flex items-center gap-1 font-extrabold text-emerald-900">
                                        <svg class="w-3.5 h-3.5 text-emerald-700 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        <span>{{ $appt->formattedDateTime() }}</span>
                                    </span>

                                    @if($appt->customer_name)
                                        <span>العميل: <strong>{{ $appt->customer_name }}</strong></span>
                                    @endif

                                    @if($appt->customer_phone)
                                        <a href="tel:{{ $appt->customer_phone }}" class="font-bold text-emerald-700 hover:underline" dir="ltr">
                                            {{ $appt->customer_phone }}
                                        </a>
                                    @endif

                                    @if($appt->location)
                                        <span class="break-words">الموقع: <strong>{{ $appt->location }}</strong></span>
                                    @endif
                                </div>

                                @if($appt->notes)
                                    <p class="text-xs text-slate-600 bg-slate-50 border border-slate-100 rounded-lg px-3 py-2 leading-relaxed break-words">
                                        {{ $appt->notes }}
                                    </p>
                                @endif
                            </div>

                            <div class="flex flex-wrap items-center gap-1.5 shrink-0 pt-2 sm:pt-0 border-t sm:border-t-0 border-slate-100">
                                @if($appt->isUpcoming())
                                    <form method="POST" action="{{ route('provider.appointments.complete', $appt) }}">
                                        @csrf
                                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold transition">
                                            تم الإنجاز
                                        </button>
                                    </form>
                                @endif

                                <a href="{{ route('provider.appointments.edit', $appt) }}"
                                   class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition">
                                    تعديل
                                </a>

                                @if($appt->isUpcoming())
                                    <form method="POST" action="{{ route('provider.appointments.cancel', $appt) }}"
                                          onsubmit="return confirm('هل تريد إلغاء هذا الموعد؟')">
                                        @csrf
                                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 text-xs font-bold transition">
                                            إلغاء
                                        </button>
                                    </form>
                                @endif

                                <form method="POST" action="{{ route('provider.appointments.destroy', $appt) }}"
                                      onsubmit="return confirm('هل أنت متأكد من حذف هذا الموعد نهائياً؟')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="px-3 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-600 text-rose-700 hover:text-white border border-rose-200 text-xs font-bold transition">
                                        حذف
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="mt-3">{{ $appointments->links() }}</div>
        @endif
    </div>
@endsection
