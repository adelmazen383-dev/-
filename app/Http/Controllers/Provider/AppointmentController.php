<?php

namespace App\Http\Controllers\Provider;

use App\Http\Controllers\Controller;
use App\Models\ProviderAppointment;
use App\Models\ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AppointmentController extends Controller
{
    private function authorizeOwnership(ProviderAppointment $appointment): ServiceProvider
    {
        /** @var ServiceProvider $provider */
        $provider = Auth::guard('provider')->user();
        abort_unless($appointment->service_provider_id === $provider->id, 403, 'غير مصرح بالوصول لهذا الموعد.');

        return $provider;
    }

    public function index(Request $request)
    {
        /** @var ServiceProvider $provider */
        $provider = Auth::guard('provider')->user();
        $filter   = (string) $request->query('filter', 'upcoming');

        $reminders48h = $provider->upcomingRemindersWithin48Hours();

        $query = $provider->appointments();

        if ($filter === 'completed') {
            $query->where('status', ProviderAppointment::STATUS_COMPLETED)
                ->orderByDesc('appointment_at');
        } elseif ($filter === 'cancelled') {
            $query->where('status', ProviderAppointment::STATUS_CANCELLED)
                ->orderByDesc('appointment_at');
        } elseif ($filter === 'all') {
            $query->orderByDesc('appointment_at');
        } else {
            $filter = 'upcoming';
            $query->where('status', ProviderAppointment::STATUS_UPCOMING)
                ->orderBy('appointment_at');
        }

        $appointments = $query->paginate(15)->withQueryString();

        $counts = [
            'upcoming'  => $provider->appointments()->where('status', ProviderAppointment::STATUS_UPCOMING)->count(),
            'within48h' => $reminders48h->count(),
            'completed' => $provider->appointments()->where('status', ProviderAppointment::STATUS_COMPLETED)->count(),
            'cancelled' => $provider->appointments()->where('status', ProviderAppointment::STATUS_CANCELLED)->count(),
        ];

        return view('provider.appointments.index', compact(
            'provider',
            'appointments',
            'reminders48h',
            'filter',
            'counts'
        ));
    }

    public function store(Request $request)
    {
        /** @var ServiceProvider $provider */
        $provider = Auth::guard('provider')->user();

        $validated = $this->validateAppointment($request);

        $provider->appointments()->create([
            'title'          => trim($validated['title']),
            'customer_name'  => ! empty($validated['customer_name']) ? trim($validated['customer_name']) : null,
            'customer_phone' => ! empty($validated['customer_phone']) ? trim($validated['customer_phone']) : null,
            'location'       => ! empty($validated['location']) ? trim($validated['location']) : null,
            'appointment_at' => $validated['appointment_at'],
            'notes'          => ! empty($validated['notes']) ? trim($validated['notes']) : null,
            'status'         => ProviderAppointment::STATUS_UPCOMING,
        ]);

        return redirect()
            ->route('provider.appointments.index')
            ->with('success', 'تم إضافة الموعد بنجاح. سيظهر لك تنبيه تلقائي داخل الموقع خلال 48 ساعة قبل الموعد.');
    }

    public function edit(ProviderAppointment $appointment)
    {
        $provider = $this->authorizeOwnership($appointment);

        return view('provider.appointments.edit', compact('provider', 'appointment'));
    }

    public function update(Request $request, ProviderAppointment $appointment)
    {
        $this->authorizeOwnership($appointment);

        $validated = $this->validateAppointment($request);

        $appointment->update([
            'title'          => trim($validated['title']),
            'customer_name'  => ! empty($validated['customer_name']) ? trim($validated['customer_name']) : null,
            'customer_phone' => ! empty($validated['customer_phone']) ? trim($validated['customer_phone']) : null,
            'location'       => ! empty($validated['location']) ? trim($validated['location']) : null,
            'appointment_at' => $validated['appointment_at'],
            'notes'          => ! empty($validated['notes']) ? trim($validated['notes']) : null,
            'status'         => in_array($request->input('status'), [
                ProviderAppointment::STATUS_UPCOMING,
                ProviderAppointment::STATUS_COMPLETED,
                ProviderAppointment::STATUS_CANCELLED,
            ], true) ? $request->input('status') : $appointment->status,
        ]);

        return redirect()
            ->route('provider.appointments.index')
            ->with('success', 'تم تحديث بيانات الموعد بنجاح.');
    }

    public function markCompleted(ProviderAppointment $appointment)
    {
        $this->authorizeOwnership($appointment);

        $appointment->update(['status' => ProviderAppointment::STATUS_COMPLETED]);

        return back()->with('success', 'تم تحديد الموعد كمكتمل بنجاح.');
    }

    public function cancel(ProviderAppointment $appointment)
    {
        $this->authorizeOwnership($appointment);

        $appointment->update(['status' => ProviderAppointment::STATUS_CANCELLED]);

        return back()->with('success', 'تم إلغاء الموعد.');
    }

    public function destroy(ProviderAppointment $appointment)
    {
        $this->authorizeOwnership($appointment);

        $appointment->delete();

        return redirect()
            ->route('provider.appointments.index')
            ->with('success', 'تم حذف الموعد نهائياً.');
    }

    private function validateAppointment(Request $request): array
    {
        return $request->validate([
            'title'          => ['required', 'string', 'max:200'],
            'appointment_at' => ['required', 'date'],
            'customer_name'  => ['nullable', 'string', 'max:180'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'location'       => ['nullable', 'string', 'max:255'],
            'notes'          => ['nullable', 'string', 'max:1500'],
        ], [
            'title.required'          => 'يرجى إدخال عنوان الموعد.',
            'appointment_at.required' => 'يرجى تحديد تاريخ ووقت الموعد.',
            'appointment_at.date'     => 'صيغة تاريخ ووقت الموعد غير صحيحة.',
        ]);
    }
}
