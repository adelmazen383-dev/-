@extends('layouts.provider', ['title' => 'تعديل موعد', 'header' => 'تعديل بيانات الموعد'])

@section('content')
    <div class="max-w-2xl mx-auto">
        <div class="p-card">
            <div class="flex items-center justify-between gap-2 pb-3 mb-4 border-b border-slate-100">
                <h2 class="text-sm sm:text-base font-black text-slate-900">تعديل الموعد</h2>
                <a href="{{ route('provider.appointments.index') }}" class="text-xs font-bold text-slate-500 hover:text-slate-800">
                    العودة لمواعيدي
                </a>
            </div>

            <form method="POST" action="{{ route('provider.appointments.update', $appointment) }}" class="space-y-4">
                @csrf
                @method('PUT')

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label for="title" class="block text-xs font-bold text-slate-700 mb-1">عنوان الموعد <span class="text-rose-500">*</span></label>
                        <input type="text" id="title" name="title" value="{{ old('title', $appointment->title) }}" required class="p-input">
                        @error('title') <p class="text-rose-600 text-xs font-bold mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="appointment_at" class="block text-xs font-bold text-slate-700 mb-1">تاريخ ووقت الموعد <span class="text-rose-500">*</span></label>
                        <input type="datetime-local" id="appointment_at" name="appointment_at"
                               value="{{ old('appointment_at', $appointment->appointment_at?->format('Y-m-d\TH:i')) }}"
                               data-placeholder="اختر تاريخ ووقت الموعد" required class="p-input">
                        @error('appointment_at') <p class="text-rose-600 text-xs font-bold mt-1">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="customer_name" class="block text-xs font-bold text-slate-700 mb-1">اسم العميل (اختياري)</label>
                        <input type="text" id="customer_name" name="customer_name" value="{{ old('customer_name', $appointment->customer_name) }}" class="p-input">
                    </div>

                    <div>
                        <label for="customer_phone" class="block text-xs font-bold text-slate-700 mb-1">جوال العميل (اختياري)</label>
                        <input type="tel" id="customer_phone" name="customer_phone" value="{{ old('customer_phone', $appointment->customer_phone) }}" class="p-input" dir="ltr">
                    </div>

                    <div>
                        <label for="location" class="block text-xs font-bold text-slate-700 mb-1">الموقع (اختياري)</label>
                        <input type="text" id="location" name="location" value="{{ old('location', $appointment->location) }}" class="p-input">
                    </div>

                    <div>
                        <label for="status" class="block text-xs font-bold text-slate-700 mb-1">حالة الموعد</label>
                        <select id="status" name="status" class="p-input">
                            <option value="upcoming" {{ old('status', $appointment->status) === 'upcoming' ? 'selected' : '' }}>قادم</option>
                            <option value="completed" {{ old('status', $appointment->status) === 'completed' ? 'selected' : '' }}>مكتمل</option>
                            <option value="cancelled" {{ old('status', $appointment->status) === 'cancelled' ? 'selected' : '' }}>ملغي</option>
                        </select>
                    </div>

                    <div class="sm:col-span-2">
                        <label for="notes" class="block text-xs font-bold text-slate-700 mb-1">ملاحظات إضافية</label>
                        <textarea id="notes" name="notes" rows="3" class="p-input">{{ old('notes', $appointment->notes) }}</textarea>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2 pt-3 border-t border-slate-100">
                    <a href="{{ route('provider.appointments.index') }}" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold">إلغاء</a>
                    <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#064e3b] hover:bg-emerald-900 text-white text-xs sm:text-sm font-black shadow transition">
                        حفظ التعديلات
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection
