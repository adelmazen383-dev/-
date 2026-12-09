<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ProviderAppointment;
use App\Models\ServiceProvider;
use App\Support\MobileApiPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ProviderAppointmentApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        /** @var ServiceProvider $provider */
        $provider = Auth::guard('provider')->user();
        $filter   = (string) $request->query('filter', 'upcoming');

        $reminders48h = $provider->upcomingRemindersWithin48Hours();
        $query        = $provider->appointments();

        if ($filter === 'completed') {
            $query->where('status', ProviderAppointment::STATUS_COMPLETED)->orderByDesc('appointment_at');
        } elseif ($filter === 'cancelled') {
            $query->where('status', ProviderAppointment::STATUS_CANCELLED)->orderByDesc('appointment_at');
        } elseif ($filter === 'all') {
            $query->orderByDesc('appointment_at');
        } else {
            $filter = 'upcoming';
            $query->where('status', ProviderAppointment::STATUS_UPCOMING)->orderBy('appointment_at');
        }

        $perPage = min(50, max(5, (int) $request->query('per_page', 20)));
        $paginator = $query->paginate($perPage);

        $counts = [
            'upcoming'  => $provider->appointments()->where('status', ProviderAppointment::STATUS_UPCOMING)->count(),
            'within48h' => $reminders48h->count(),
            'completed' => $provider->appointments()->where('status', ProviderAppointment::STATUS_COMPLETED)->count(),
            'cancelled' => $provider->appointments()->where('status', ProviderAppointment::STATUS_CANCELLED)->count(),
        ];

        return response()->json([
            'filter'        => $filter,
            'counts'        => $counts,
            'reminders_48h' => $reminders48h->map(fn ($a) => MobileApiPresenter::appointment($a))->values(),
            'data'          => $paginator->getCollection()->map(fn ($a) => MobileApiPresenter::appointment($a))->values(),
            'meta'          => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var ServiceProvider $provider */
        $provider = Auth::guard('provider')->user();
        $validated = $this->validateAppointment($request);

        $appointment = $provider->appointments()->create([
            'title'          => trim($validated['title']),
            'customer_name'  => ! empty($validated['customer_name']) ? trim($validated['customer_name']) : null,
            'customer_phone' => ! empty($validated['customer_phone']) ? trim($validated['customer_phone']) : null,
            'location'       => ! empty($validated['location']) ? trim($validated['location']) : null,
            'appointment_at' => $validated['appointment_at'],
            'notes'          => ! empty($validated['notes']) ? trim($validated['notes']) : null,
            'status'         => ProviderAppointment::STATUS_UPCOMING,
        ]);

        return response()->json([
            'message'     => 'تم إضافة الموعد بنجاح وتفعيل التذكير التلقائي قبل 48 ساعة.',
            'appointment' => MobileApiPresenter::appointment($appointment),
        ], 201);
    }

    public function update(Request $request, ProviderAppointment $appointment): JsonResponse
    {
        /** @var ServiceProvider $provider */
        $provider = Auth::guard('provider')->user();
        if ((int) $appointment->service_provider_id !== (int) $provider->id) {
            return response()->json(['message' => 'غير مصرح بالوصول لهذا الموعد.'], 403);
        }

        $validated = $this->validateAppointment($request);
        $status = $request->input('status');

        $appointment->update([
            'title'          => trim($validated['title']),
            'customer_name'  => ! empty($validated['customer_name']) ? trim($validated['customer_name']) : null,
            'customer_phone' => ! empty($validated['customer_phone']) ? trim($validated['customer_phone']) : null,
            'location'       => ! empty($validated['location']) ? trim($validated['location']) : null,
            'appointment_at' => $validated['appointment_at'],
            'notes'          => ! empty($validated['notes']) ? trim($validated['notes']) : null,
            'status'         => in_array($status, [
                ProviderAppointment::STATUS_UPCOMING,
                ProviderAppointment::STATUS_COMPLETED,
                ProviderAppointment::STATUS_CANCELLED,
            ], true) ? $status : $appointment->status,
        ]);

        return response()->json([
            'message'     => 'تم تحديث بيانات الموعد بنجاح.',
            'appointment' => MobileApiPresenter::appointment($appointment->fresh()),
        ]);
    }

    public function complete(ProviderAppointment $appointment): JsonResponse
    {
        /** @var ServiceProvider $provider */
        $provider = Auth::guard('provider')->user();
        if ((int) $appointment->service_provider_id !== (int) $provider->id) {
            return response()->json(['message' => 'غير مصرح بالوصول لهذا الموعد.'], 403);
        }

        $appointment->update(['status' => ProviderAppointment::STATUS_COMPLETED]);

        return response()->json([
            'message'     => 'تم تحديد الموعد كمكتمل بنجاح.',
            'appointment' => MobileApiPresenter::appointment($appointment->fresh()),
        ]);
    }

    public function cancel(ProviderAppointment $appointment): JsonResponse
    {
        /** @var ServiceProvider $provider */
        $provider = Auth::guard('provider')->user();
        if ((int) $appointment->service_provider_id !== (int) $provider->id) {
            return response()->json(['message' => 'غير مصرح بالوصول لهذا الموعد.'], 403);
        }

        $appointment->update(['status' => ProviderAppointment::STATUS_CANCELLED]);

        return response()->json([
            'message'     => 'تم إلغاء الموعد.',
            'appointment' => MobileApiPresenter::appointment($appointment->fresh()),
        ]);
    }

    public function destroy(ProviderAppointment $appointment): JsonResponse
    {
        /** @var ServiceProvider $provider */
        $provider = Auth::guard('provider')->user();
        if ((int) $appointment->service_provider_id !== (int) $provider->id) {
            return response()->json(['message' => 'غير مصرح بالوصول لهذا الموعد.'], 403);
        }

        $appointment->delete();

        return response()->json(['message' => 'تم حذف الموعد نهائياً.']);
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
        ]);
    }
}
