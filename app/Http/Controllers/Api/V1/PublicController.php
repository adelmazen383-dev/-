<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ContractStatus;
use App\Enums\ProviderServiceType;
use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\ProviderContract;
use App\Models\ProviderInvoice;
use App\Models\Setting;
use App\Services\ContractService;
use App\Services\ProviderContractService;
use App\Services\ProviderPaymentService;
use App\Services\TamaraService;
use App\Services\TelrService;
use App\Support\MobileApiPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PublicController extends Controller
{
    public function __construct(
        private ProviderPaymentService $providerPaymentService,
        private TelrService $telrService,
        private TamaraService $tamaraService,
        private ContractService $contractService,
        private ProviderContractService $providerContractService
    ) {
    }

    /**
     * Public app configuration: service types, live payment fee percentages, support info.
     */
    public function config(): JsonResponse
    {
        return response()->json([
            'app_name'      => 'منصة ثقة',
            'website_url'   => url('/'),
            'support_email' => 'info@thiqa.me',
            'support_phone' => '+966597819851',
            'currency'      => 'SAR',
            'service_types' => array_values(ProviderServiceType::options()),
            'payment_fees'  => [
                'standard'  => Setting::getFeePercentage('standard'),
                'apple_pay' => Setting::getFeePercentage('apple_pay'),
                'tabby'     => Setting::getFeePercentage('tabby'),
                'tamara'    => Setting::getFeePercentage('tamara'),
            ],
        ]);
    }

    /**
     * Public contract verification (works for both core `RENT-*` and provider `PRENT-*` contracts).
     */
    public function verifyContract(Request $request): JsonResponse
    {
        $number = trim((string) $request->query('contract_number', ''));
        if ($number === '') {
            return response()->json([
                'message' => 'يرجى إدخال رقم العقد للتحقق.',
            ], 422);
        }

        $contract   = Contract::where('contract_number', $number)->with('customer')->first();
        $sourceType = 'core';
        $lesseeName = $contract?->customer?->name;

        if (! $contract) {
            $providerContract = ProviderContract::where('contract_number', $number)->first();
            if ($providerContract) {
                $contract   = $providerContract;
                $sourceType = 'provider';
                $lesseeName = $providerContract->lessee_name;
            }
        }

        if (! $contract) {
            return response()->json([
                'found'   => false,
                'message' => 'لم يتم العثور على عقد بهذا الرقم.',
            ], 404);
        }

        $statusVal = $contract->status instanceof ContractStatus ? $contract->status->value : (string) $contract->status;
        $statusMap = [
            'draft'            => 'مسودة',
            'sent'             => 'مُرسل',
            'viewed'           => 'قيد المراجعة',
            'signed_by_lessee' => 'موقّع من المستأجر (بانتظار المالك)',
            'signed'           => 'عقد صالح وموقّع',
            'rejected'         => 'مرفوض من العميل',
            'cancelled'        => 'ملغى',
        ];

        $isExpired = $contract->end_date ? now()->greaterThan($contract->end_date) : false;

        return response()->json([
            'found'    => true,
            'source'   => $sourceType,
            'contract' => [
                'contract_number' => $contract->contract_number,
                'status'          => $statusVal,
                'status_label'    => $statusMap[$statusVal] ?? $statusVal,
                'is_expired'      => $isExpired,
                'validity_label'  => $isExpired ? 'العقد منتهي الصلاحية' : 'العقد فعال',
                'lessee_masked'   => Str::mask($lesseeName ?: '—', '*', 4),
                'created_at'      => $contract->created_at?->format('Y/m/d'),
                'signed_at'       => $contract->signed_at?->format('Y/m/d H:i'),
                'start_date'      => $contract->start_date?->format('Y/m/d'),
                'end_date'        => $contract->end_date?->format('Y/m/d'),
            ],
        ]);
    }

    /**
     * Public Provider Invoice details + live server-calculated totals for all 4 payment methods.
     */
    public function showProviderInvoice(string $token): JsonResponse
    {
        $invoice = ProviderInvoice::with('provider')
            ->where('public_token', $token)
            ->firstOrFail();

        $methods = [];
        foreach (['apple_pay', 'standard', 'tabby', 'tamara'] as $method) {
            $calc = $invoice->calculateTotalForMethod($method);
            $methods[$method] = array_merge($calc, [
                'installment_4' => in_array($method, ['tabby', 'tamara'], true)
                    ? round($calc['total'] / 4, 2)
                    : null,
            ]);
        }

        return response()->json([
            'invoice' => MobileApiPresenter::providerInvoice($invoice, true),
            'methods' => $methods,
        ]);
    }

    /**
     * Initiate payment gateway session for a Provider Invoice (Telr or Tamara).
     * Never accepts amount from client; uses server-calculated totals strictly.
     */
    public function payProviderInvoice(Request $request, string $token): JsonResponse
    {
        $invoice = ProviderInvoice::with('provider')
            ->where('public_token', $token)
            ->firstOrFail();

        if ($invoice->isPaid()) {
            return response()->json([
                'success' => false,
                'code'    => 'ALREADY_PAID',
                'message' => 'تم سداد هذه الفاتورة بنجاح مسبقاً.',
            ], 409);
        }

        if ($invoice->status === 'cancelled') {
            return response()->json([
                'success' => false,
                'code'    => 'CANCELLED',
                'message' => 'هذه الفاتورة ملغاة ولا يمكن سدادها.',
            ], 422);
        }

        $validated = $request->validate([
            'method' => ['required', 'string', 'in:standard,apple_pay,tabby,tamara'],
        ]);

        $method = $validated['method'];
        $res = $method === 'tamara'
            ? $this->providerPaymentService->createTamaraCheckout($invoice)
            : $this->providerPaymentService->createTelrOrder($invoice, $method);

        if (! empty($res['success'])) {
            $calc = $invoice->calculateTotalForMethod($method);
            return response()->json([
                'success'       => true,
                'checkout_url'  => $res['url'],
                'method'        => $method,
                'base_amount'   => $calc['base'],
                'fee_amount'    => $calc['fee_amount'],
                'total_payable' => $calc['total'],
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => $res['error'] ?? 'تعذر التحويل لبوابة الدفع حالياً.',
        ], 422);
    }

    /**
     * Public Core Booking Card details + server-calculated totals for all 4 methods.
     */
    public function showBookingCard(string $token): JsonResponse
    {
        $invoice = Invoice::where('booking_card_token', $token)->firstOrFail();

        $methods = [];
        foreach (['apple_pay', 'standard', 'tabby', 'tamara'] as $method) {
            $total = round($invoice->getCalculatedTotal($method), 2);
            $methods[$method] = [
                'base'           => round((float) $invoice->base_amount, 2),
                'fee_percentage' => $invoice->getCalculatedFeePercentage($method),
                'fee_amount'     => round($invoice->getCalculatedFee($method), 2),
                'total'          => $total,
                'installment_4'  => in_array($method, ['tabby', 'tamara'], true)
                    ? round($total / 4, 2)
                    : null,
            ];
        }

        return response()->json([
            'invoice' => MobileApiPresenter::coreInvoice($invoice),
            'methods' => $methods,
        ]);
    }

    /**
     * Initiate payment gateway session for a Core Booking Card (Telr or Tamara).
     */
    public function payBookingCard(Request $request, string $token): JsonResponse
    {
        $invoice = Invoice::where('booking_card_token', $token)->firstOrFail();

        if ($invoice->isPaid()) {
            return response()->json([
                'success' => false,
                'code'    => 'ALREADY_PAID',
                'message' => 'الفاتورة مسجلة كمدفوعة بالفعل.',
            ], 409);
        }

        if ($invoice->status === 'cancelled') {
            return response()->json([
                'success' => false,
                'code'    => 'CANCELLED',
                'message' => 'هذه الفاتورة ملغاة ولا يمكن سدادها.',
            ], 422);
        }

        $validated = $request->validate([
            'method' => ['required', 'string', 'in:standard,apple_pay,tabby,tamara'],
        ]);

        $method        = $validated['method'];
        $baseAmount    = (float) $invoice->base_amount;
        $feePercentage = Setting::getFeePercentage($method);
        $feeAmount     = $feePercentage > 0 ? round(($baseAmount * $feePercentage) / 100, 2) : 0.00;
        $totalPayable  = round($baseAmount + $feeAmount, 2);

        $invoice->update([
            'status'         => 'pending',
            'payment_method' => $method,
            'fee_percentage' => $feePercentage,
            'fee_amount'     => $feeAmount,
            'total_payable'  => $totalPayable,
        ]);

        if ($method === 'tamara') {
            $res = $this->tamaraService->createCheckoutSession($invoice);
            if (! empty($res['success'])) {
                $invoice->update([
                    'tamara_url'                => $res['web_url'],
                    'tamara_order_id'           => $res['order_id'] ?? $invoice->tamara_order_id,
                    'tamara_checkout_id'        => $res['checkout_id'] ?? $invoice->tamara_checkout_id,
                    'tamara_order_reference_id' => $res['order_reference_id'] ?? $invoice->tamara_order_reference_id,
                    'tamara_status'             => $res['status'] ?? 'new',
                ]);

                return response()->json([
                    'success'       => true,
                    'checkout_url'  => $res['web_url'],
                    'method'        => 'tamara',
                    'base_amount'   => $baseAmount,
                    'fee_amount'    => $feeAmount,
                    'total_payable' => $totalPayable,
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => $res['error'] ?? 'تعذر إنشاء جلسة تمارا.',
            ], 422);
        }

        $res = $this->telrService->createOrder($invoice, $method);
        if (! empty($res['success'])) {
            $invoice->update([
                'telr_transaction_url' => $res['url'],
                'telr_order_ref'       => $res['ref'],
            ]);

            return response()->json([
                'success'       => true,
                'checkout_url'  => $res['url'],
                'method'        => $method,
                'base_amount'   => $baseAmount,
                'fee_amount'    => $feeAmount,
                'total_payable' => $totalPayable,
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => $res['error'] ?? 'تعذر توليد رابط الدفع حالياً.',
        ], 422);
    }

    /**
     * Public Contract Signing details (`type` = 'core' | 'provider').
     */
    public function showContractForSigning(string $type, string $token): JsonResponse
    {
        if ($type === 'provider') {
            $contract = ProviderContract::where('verification_token', $token)->firstOrFail();
            if (! $contract->isTerminal()) {
                $this->providerContractService->markAsViewed($contract);
            }
            $role = $contract->status === ContractStatus::SIGNED_BY_LESSEE ? 'lessor' : 'lessee';

            return response()->json([
                'type'     => 'provider',
                'role'     => $role,
                'contract' => MobileApiPresenter::providerContract($contract->fresh()),
            ]);
        }

        $contract = Contract::where('verification_token', $token)
            ->with('customer', 'lessor')
            ->firstOrFail();

        if (! $contract->isTerminal()) {
            $this->contractService->markAsViewed($contract);
        }
        $role = $contract->status === ContractStatus::SIGNED_BY_LESSEE ? 'lessor' : 'lessee';

        return response()->json([
            'type'     => 'core',
            'role'     => $role,
            'contract' => MobileApiPresenter::coreContract($contract->fresh(['customer', 'lessor'])),
        ]);
    }

    /**
     * Submit base64 PNG digital signature for public signing.
     */
    public function submitContractSignature(Request $request, string $type, string $token): JsonResponse
    {
        $request->validate([
            'signature' => ['required', 'string', 'max:1048576'],
        ]);

        try {
            if ($type === 'provider') {
                $contract = ProviderContract::where('verification_token', $token)->firstOrFail();
                $contract = $this->providerContractService->processSignature($contract, (string) $request->input('signature'), $request);
                $contract->refresh();
            } else {
                $contract = Contract::where('verification_token', $token)->firstOrFail();
                $contract = $this->contractService->processSignature($contract, (string) $request->input('signature'), $request);
                $contract->refresh();
            }

            if ($contract->status === ContractStatus::SIGNED) {
                return response()->json([
                    'message'      => 'تم توقيع العقد من الطرفين بنجاح — العقد مكتمل وموثّق.',
                    'is_complete'  => true,
                    'download_url' => $contract->signed_pdf_path ? asset($contract->signed_pdf_path) : null,
                ]);
            }

            return response()->json([
                'message'     => 'تم حفظ توقيعك بنجاح. سيتم إرسال العقد للمالك لإتمام التوقيع النهائي.',
                'is_complete' => false,
            ]);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function rejectContractSignature(string $type, string $token): JsonResponse
    {
        try {
            if ($type === 'provider') {
                $contract = ProviderContract::where('verification_token', $token)->firstOrFail();
                $this->providerContractService->rejectContract($contract);
            } else {
                $contract = Contract::where('verification_token', $token)->firstOrFail();
                $this->contractService->rejectContract($contract);
            }

            return response()->json(['message' => 'تم رفض العقد بنجاح.']);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }
    }

    /**
     * Public legal policy documents (`terms`, `privacy`, `refund-policy`).
     */
    public function legal(string $slug): JsonResponse
    {
        $map = [
            'terms'         => ['title' => 'الشروط والأحكام', 'url' => url('/terms')],
            'privacy'       => ['title' => 'سياسة الخصوصية', 'url' => url('/privacy')],
            'refund-policy' => ['title' => 'سياسة الاسترجاع والإلغاء', 'url' => url('/refund-policy')],
        ];

        if (! isset($map[$slug])) {
            abort(404);
        }

        return response()->json([
            'slug'  => $slug,
            'title' => $map[$slug]['title'],
            'url'   => $map[$slug]['url'],
        ]);
    }
}
