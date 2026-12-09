<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ContractStatus;
use App\Http\Controllers\Controller;
use App\Models\ProviderContract;
use App\Models\ServiceProvider;
use App\Services\ProviderContractService;
use App\Support\MobileApiPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ProviderContractApiController extends Controller
{
    public function __construct(private ProviderContractService $contractService)
    {
    }

    public function index(Request $request): JsonResponse
    {
        /** @var ServiceProvider $provider */
        $provider = Auth::guard('provider')->user();
        $query    = $provider->contracts()->latest();

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(function ($q) use ($search) {
                $q->where('contract_number', 'like', "%{$search}%")
                    ->orWhere('lessee_name', 'like', "%{$search}%")
                    ->orWhere('lessee_national_id', 'like', "%{$search}%")
                    ->orWhere('lessee_phone', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            if ($request->query('status') === 'pending') {
                $query->whereIn('status', ['draft', 'sent', 'viewed', 'signed_by_lessee']);
            } else {
                $query->where('status', $request->query('status'));
            }
        }

        $perPage   = min(50, max(5, (int) $request->query('per_page', 15)));
        $paginator = $query->paginate($perPage);

        return response()->json([
            'data' => $paginator->getCollection()
                ->map(fn ($c) => MobileApiPresenter::providerContract($c))
                ->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }

    public function prefill(Request $request): JsonResponse
    {
        /** @var ServiceProvider $provider */
        $provider = Auth::guard('provider')->user();

        $prefill = [
            'lessor_name'        => $provider->name,
            'lessor_national_id' => $provider->national_id_number ?: '',
            'lessor_phone'       => $provider->phone,
        ];

        if ($request->filled('invoice_id')) {
            $invoice = $provider->invoices()->find((int) $request->query('invoice_id'));
            if ($invoice) {
                $details = is_array($invoice->service_details) ? $invoice->service_details : [];
                $propertyParts = array_filter([
                    $provider->business_name,
                    ! empty($details['floor_number']) ? 'الدور: ' . $details['floor_number'] : null,
                    ! empty($details['suite_number']) ? 'وحدة / شقة: ' . $details['suite_number'] : null,
                ]);

                $prefill = array_merge($prefill, [
                    'provider_invoice_id' => $invoice->id,
                    'lessee_name'         => $invoice->customer_name,
                    'lessee_national_id'  => $invoice->customer_national_id ?: '',
                    'lessee_phone'        => $invoice->customer_phone,
                    'rent_amount'         => (float) ($invoice->agreed_amount ?: $invoice->amount),
                    'deposit_amount'      => (float) ($invoice->deposit_amount ?? 0),
                    'start_date'          => ! empty($details['check_in_date']) ? $details['check_in_date'] . 'T15:00' : null,
                    'end_date'            => ! empty($details['check_out_date']) ? $details['check_out_date'] . 'T12:00' : null,
                    'property_details'    => count($propertyParts) > 0
                        ? implode(' — ', $propertyParts)
                        : ($invoice->title ?: 'وحدة سكنية فندقية'),
                    'additional_terms'    => $invoice->notes,
                ]);
            }
        }

        return response()->json(['prefill' => $prefill]);
    }

    public function store(Request $request): JsonResponse
    {
        /** @var ServiceProvider $provider */
        $provider  = Auth::guard('provider')->user();
        $validated = $this->validateContract($request);

        if (! empty($validated['provider_invoice_id'])) {
            $owned = $provider->invoices()->find((int) $validated['provider_invoice_id']);
            $validated['provider_invoice_id'] = $owned?->id;
        }

        $contract = $this->contractService->createContract($provider, $validated);
        $contract->load('logs');

        return response()->json([
            'message'  => 'تم إنشاء العقد الإلكتروني بنجاح. يمكنك الآن إرسال رابط التوقيع للمستأجر.',
            'contract' => MobileApiPresenter::providerContract($contract),
        ], 201);
    }

    public function show(ProviderContract $contract): JsonResponse
    {
        if (! $this->owns($contract)) {
            return response()->json(['message' => 'غير مصرح لك بالوصول إلى هذا العقد.'], 403);
        }

        $contract->load('logs', 'signatures');

        return response()->json([
            'contract' => MobileApiPresenter::providerContract($contract),
        ]);
    }

    public function update(Request $request, ProviderContract $contract): JsonResponse
    {
        if (! $this->owns($contract)) {
            return response()->json(['message' => 'غير مصرح لك بالوصول إلى هذا العقد.'], 403);
        }

        if ($contract->isTerminal() || $contract->status === ContractStatus::SIGNED_BY_LESSEE) {
            return response()->json(['message' => 'لا يمكن تعديل العقد في حالته الحالية.'], 422);
        }

        $validated = $this->validateContract($request);
        $updated   = $this->contractService->updateContract($contract, $validated);
        $updated->load('logs');

        return response()->json([
            'message'  => 'تم تحديث العقد وإعادة توليد المسودة بنجاح.',
            'contract' => MobileApiPresenter::providerContract($updated),
        ]);
    }

    public function send(ProviderContract $contract): JsonResponse
    {
        if (! $this->owns($contract)) {
            return response()->json(['message' => 'غير مصرح لك بالوصول إلى هذا العقد.'], 403);
        }

        $this->contractService->markAsSent($contract);

        return response()->json([
            'message'  => 'تم تسجيل إرسال رابط التوقيع بنجاح.',
            'contract' => MobileApiPresenter::providerContract($contract->fresh('logs')),
        ]);
    }

    public function cancel(ProviderContract $contract): JsonResponse
    {
        if (! $this->owns($contract)) {
            return response()->json(['message' => 'غير مصرح لك بالوصول إلى هذا العقد.'], 403);
        }

        try {
            $this->contractService->cancelContract($contract);

            return response()->json([
                'message'  => 'تم إلغاء العقد بنجاح.',
                'contract' => MobileApiPresenter::providerContract($contract->fresh('logs')),
            ]);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function regeneratePdf(ProviderContract $contract): JsonResponse
    {
        if (! $this->owns($contract)) {
            return response()->json(['message' => 'غير مصرح لك بالوصول إلى هذا العقد.'], 403);
        }

        $updated = $this->contractService->regeneratePdf($contract);

        return response()->json([
            'message'  => 'تم تحديث ملف الـ PDF بنجاح ليعكس الحالة الحالية.',
            'contract' => MobileApiPresenter::providerContract($updated->fresh('logs')),
        ]);
    }

    public function destroy(ProviderContract $contract): JsonResponse
    {
        if (! $this->owns($contract)) {
            return response()->json(['message' => 'غير مصرح لك بالوصول إلى هذا العقد.'], 403);
        }

        $contract->delete();

        return response()->json(['message' => 'تم حذف العقد بنجاح.']);
    }

    private function owns(ProviderContract $contract): bool
    {
        /** @var ServiceProvider $provider */
        $provider = Auth::guard('provider')->user();
        return (int) $contract->service_provider_id === (int) $provider->id;
    }

    private function validateContract(Request $request): array
    {
        return $request->validate([
            'provider_invoice_id'    => ['nullable', 'integer'],
            'lessor_name'            => ['required', 'string', 'max:150'],
            'lessor_national_id'     => ['required', 'string', 'max:40'],
            'lessor_phone'           => ['required', 'string', 'max:30'],
            'lessee_name'            => ['required', 'string', 'max:150'],
            'lessee_national_id'     => ['required', 'string', 'max:40'],
            'lessee_phone'           => ['required', 'string', 'max:30'],
            'property_details'       => ['required', 'string', 'max:2000'],
            'start_date'             => ['required', 'date'],
            'end_date'               => ['required', 'date', 'after:start_date'],
            'rent_amount'            => ['required', 'numeric', 'min:1', 'max:99999999.99'],
            'deposit_amount'         => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'tourism_license_number' => ['nullable', 'string', 'max:120'],
            'additional_terms'       => ['nullable', 'string', 'max:5000'],
        ]);
    }
}
