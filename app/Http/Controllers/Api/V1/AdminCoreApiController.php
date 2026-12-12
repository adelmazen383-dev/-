<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ContractStatus;
use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\ContractTemplate;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\ProviderInvoice;
use App\Models\ServiceProvider;
use App\Models\Setting;
use App\Models\User;
use App\Services\ContractGeneratorService;
use App\Services\ContractService;
use App\Services\TamaraService;
use App\Services\TelrService;
use App\Services\WhatsAppConfigService;
use App\Services\WhatsAppHealthMonitorService;
use App\Support\MobileApiPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AdminCoreApiController extends Controller
{
    public function __construct(
        private TelrService $telrService,
        private TamaraService $tamaraService,
        private ContractService $contractService,
        private ContractGeneratorService $contractGenerator
    ) {
    }

    public function dashboard(): JsonResponse
    {
        $user = Auth::guard('web')->user();
        $isAdmin = $user && $user->hasRole('admin');

        $contractStats = Contract::query()->selectRaw("
            COUNT(*) as total,
            SUM(CASE WHEN status = 'signed' THEN 1 ELSE 0 END) as signed,
            SUM(CASE WHEN status IN ('draft','sent','viewed','signed_by_lessee') THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected,
            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
            COALESCE(SUM(CASE WHEN status = 'signed' THEN rent_amount ELSE 0 END), 0) as total_rent_signed,
            COALESCE(SUM(site_profit), 0) as total_site_profit
        ")->first();

        $invoiceStats = Invoice::query()->selectRaw("
            COUNT(*) as total,
            SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) as paid,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
            COALESCE(SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END), 0) as paid_volume
        ")->first();

        $providerSummary     = null;
        $whatsappAlerts      = null;
        $overdueHeldInvoices = [];

        if ($isAdmin) {
            $now          = now()->toDateTimeString();
            $overdueHours = WhatsAppConfigService::overdueHeldHours();
            $cutoff       = now()->subHours($overdueHours)->toDateTimeString();

            $spAgg = ServiceProvider::query()->selectRaw("
                COUNT(*) as total_providers,
                SUM(CASE WHEN approval_status = 'pending' THEN 1 ELSE 0 END) as pending_approval,
                SUM(CASE WHEN is_active = 1 AND subscription_status = 'active' AND subscription_ends_at > ? THEN 1 ELSE 0 END) as active_subscribers,
                COALESCE(SUM(wallet_balance), 0) as total_wallet_owed,
                COALESCE(SUM(total_settled), 0) as total_settled
            ", [$now])->first();

            $pInvAgg = ProviderInvoice::query()->selectRaw("
                COUNT(*) as total_invoices,
                SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) as paid_invoices,
                COALESCE(SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END), 0) as paid_volume,
                COALESCE(SUM(CASE WHEN status = 'paid' AND attendance_verification_required = 1 AND wallet_credited_at IS NULL THEN amount ELSE 0 END), 0) as total_held_balance,
                SUM(CASE WHEN status = 'paid' AND attendance_verification_required = 1 AND wallet_credited_at IS NULL THEN 1 ELSE 0 END) as held_invoices_count,
                COALESCE(SUM(CASE WHEN status = 'paid' AND attendance_verification_required = 1 AND wallet_credited_at IS NULL AND COALESCE(paid_at, updated_at) <= ? THEN amount ELSE 0 END), 0) as overdue_held_balance,
                SUM(CASE WHEN status = 'paid' AND attendance_verification_required = 1 AND wallet_credited_at IS NULL AND COALESCE(paid_at, updated_at) <= ? THEN 1 ELSE 0 END) as overdue_held_count,
                SUM(CASE WHEN attendance_verification_required = 1 AND attendance_verified_at IS NULL AND attendance_code_delivery_status = 'failed' AND status != 'cancelled' THEN 1 ELSE 0 END) as failed_delivery_count
            ", [$cutoff, $cutoff])->first();

            $providerSummary = [
                'total_providers'       => (int) ($spAgg->total_providers ?? 0),
                'pending_approval'      => (int) ($spAgg->pending_approval ?? 0),
                'active_subscribers'    => (int) ($spAgg->active_subscribers ?? 0),
                'total_wallet_owed'     => round((float) ($spAgg->total_wallet_owed ?? 0), 2),
                'total_settled'         => round((float) ($spAgg->total_settled ?? 0), 2),
                'total_invoices'        => (int) ($pInvAgg->total_invoices ?? 0),
                'paid_invoices'         => (int) ($pInvAgg->paid_invoices ?? 0),
                'paid_volume'           => round((float) ($pInvAgg->paid_volume ?? 0), 2),
                'total_held_balance'    => round((float) ($pInvAgg->total_held_balance ?? 0), 2),
                'held_invoices_count'   => (int) ($pInvAgg->held_invoices_count ?? 0),
                'overdue_held_balance'  => round((float) ($pInvAgg->overdue_held_balance ?? 0), 2),
                'overdue_held_count'    => (int) ($pInvAgg->overdue_held_count ?? 0),
                'overdue_held_hours'    => $overdueHours,
                'failed_delivery_count' => (int) ($pInvAgg->failed_delivery_count ?? 0),
            ];

            $whatsappAlerts = app(WhatsAppHealthMonitorService::class)->getAdminAlertSummary();

            if ($providerSummary['overdue_held_count'] > 0) {
                $overdueHeldInvoices = ProviderInvoice::with('provider:id,name,business_name,phone,city,service_type')
                    ->overdueHeldBalance($overdueHours)
                    ->orderByRaw('COALESCE(paid_at, updated_at) ASC')
                    ->take(10)
                    ->get()
                    ->map(fn ($inv) => MobileApiPresenter::providerInvoice($inv, true, true))
                    ->values()
                    ->all();
            }
        }

        $recentContracts = Contract::with('customer:id,name,phone', 'lessor:id,name,phone')
            ->latest()->take(5)->get()
            ->map(fn ($c) => MobileApiPresenter::coreContract($c))
            ->values();

        $recentInvoices = Invoice::latest()->take(5)->get()
            ->map(fn ($i) => MobileApiPresenter::coreInvoice($i))
            ->values();

        return response()->json([
            'is_admin' => $isAdmin,
            'core'     => [
                'total_contracts'    => (int) ($contractStats->total ?? 0),
                'signed_contracts'   => (int) ($contractStats->signed ?? 0),
                'pending_contracts'  => (int) ($contractStats->pending ?? 0),
                'rejected_contracts' => (int) ($contractStats->rejected ?? 0),
                'cancelled_contracts'=> (int) ($contractStats->cancelled ?? 0),
                'total_rent_signed'  => round((float) ($contractStats->total_rent_signed ?? 0), 2),
                'total_site_profit'  => round((float) ($contractStats->total_site_profit ?? 0), 2),
                'total_customers'    => Customer::count(),
                'total_invoices'     => (int) ($invoiceStats->total ?? 0),
                'paid_invoices'      => (int) ($invoiceStats->paid ?? 0),
                'pending_invoices'   => (int) ($invoiceStats->pending ?? 0),
                'paid_invoice_volume'=> round((float) ($invoiceStats->paid_volume ?? 0), 2),
            ],
            'providers_overview'    => $providerSummary,
            'whatsapp_alerts'       => $whatsappAlerts,
            'overdue_held_invoices' => $overdueHeldInvoices,
            'recent_contracts'      => $recentContracts,
            'recent_invoices'       => $recentInvoices,
        ]);
    }

    /* ── Core Invoices ── */

    public function invoicesIndex(Request $request): JsonResponse
    {
        $query = Invoice::latest();

        if ($request->filled('search')) {
            $s = trim((string) $request->query('search'));
            $query->where(function ($q) use ($s) {
                $q->where('invoice_number', 'like', "%{$s}%")
                    ->orWhere('customer_name', 'like', "%{$s}%")
                    ->orWhere('national_id', 'like', "%{$s}%")
                    ->orWhere('apartment_number', 'like', "%{$s}%")
                    ->orWhere('suite_number', 'like', "%{$s}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        $paginator = $query->paginate(min(50, max(5, (int) $request->query('per_page', 15))));

        return response()->json([
            'data' => $paginator->getCollection()->map(fn ($i) => MobileApiPresenter::coreInvoice($i))->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }

    public function invoicesStore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_name'     => ['required', 'string', 'max:255'],
            'phone'             => ['required', 'string', 'regex:/^[0-9+\s\-]{7,20}$/'],
            'national_id'       => ['required', 'string', 'regex:/^[0-9]{10,14}$/'],
            'apartment_number'  => ['required', 'string', 'max:50'],
            'suite_number'      => ['nullable', 'string', 'max:50'],
            'check_in_date'     => ['nullable', 'date'],
            'check_out_date'    => ['nullable', 'date', 'after_or_equal:check_in_date'],
            'amount'            => ['required', 'numeric', 'min:1', 'max:500000'],
            'agreed_amount'     => ['nullable', 'numeric', 'min:0'],
            'amount_paid'       => ['nullable', 'numeric', 'min:0'],
            'deposit_amount'    => ['nullable', 'numeric', 'min:0'],
            'payment_method'    => ['nullable', 'string', 'in:all,standard,apple_pay,tabby,tamara'],
            'property_name'     => ['nullable', 'string', 'max:255'],
            'property_location' => ['nullable', 'string', 'max:255'],
            'property_phone'    => ['nullable', 'string', 'max:50'],
            'notes'             => ['nullable', 'string', 'max:1000'],
        ]);

        $user = Auth::guard('web')->user();
        $validated['invoice_number']   = 'INV-' . strtoupper(Str::random(8));
        $validated['status']           = 'pending';
        $agreedAmount                  = (float) ($validated['agreed_amount'] ?? $validated['amount']);
        $amountPaid                    = (float) ($validated['amount_paid'] ?? 0);
        $validated['agreed_amount']    = $agreedAmount;
        $validated['remaining_amount'] = max(0, $agreedAmount - $amountPaid);
        $validated['deposit_amount']   = (float) ($validated['deposit_amount'] ?? 0);

        $paymentMethod = $validated['payment_method'] ?? 'all';
        $baseAmount    = (float) $validated['amount'] + $validated['deposit_amount'];
        $feePercentage = Setting::getFeePercentage($paymentMethod);
        $feeAmount     = $feePercentage > 0 ? round(($baseAmount * $feePercentage) / 100, 2) : 0.00;
        $totalPayable  = round($baseAmount + $feeAmount, 2);

        $validated['payment_method'] = $paymentMethod;
        $validated['fee_percentage'] = $feePercentage;
        $validated['fee_amount']     = $feeAmount;
        $validated['total_payable']  = $totalPayable;
        $validated['user_id']        = $user?->id;
        $validated['template']       = $user?->invoice_template ?? 'taotheeq';

        $invoice = Invoice::create($validated);

        $gatewayWarning = null;
        if ($paymentMethod === 'tamara') {
            $res = $this->tamaraService->createCheckoutSession($invoice);
            if (! empty($res['success'])) {
                $invoice->update([
                    'tamara_url'                => $res['web_url'],
                    'tamara_order_id'           => $res['order_id'] ?? null,
                    'tamara_checkout_id'        => $res['checkout_id'] ?? null,
                    'tamara_order_reference_id' => $res['order_reference_id'] ?? null,
                    'tamara_status'             => $res['status'] ?? 'new',
                ]);
            } else {
                $gatewayWarning = $res['error'] ?? 'تعذر توليد رابط تمارا.';
            }
        } else {
            $res = $this->telrService->createOrder($invoice, $paymentMethod === 'all' ? null : $paymentMethod);
            if (! empty($res['success'])) {
                $invoice->update([
                    'telr_transaction_url' => $res['url'],
                    'telr_order_ref'       => $res['ref'],
                ]);
            } else {
                $gatewayWarning = $res['error'] ?? 'تعذر توليد رابط Telr.';
            }
        }

        return response()->json([
            'message'         => $gatewayWarning
                ? "تم إنشاء الفاتورة، لكن تعذر توليد رابط الدفع ({$gatewayWarning})."
                : 'تم إنشاء الفاتورة وكارت الحجز ورابط الدفع بنجاح.',
            'gateway_warning' => $gatewayWarning,
            'invoice'         => MobileApiPresenter::coreInvoice($invoice->fresh()),
        ], 201);
    }

    public function invoicesShow(Invoice $invoice): JsonResponse
    {
        return response()->json(['invoice' => MobileApiPresenter::coreInvoice($invoice)]);
    }

    public function invoicesCheckStatus(Invoice $invoice): JsonResponse
    {
        $isTamara = $invoice->payment_method === 'tamara'
            || (! $invoice->telr_order_ref && ($invoice->tamara_order_id || $invoice->tamara_order_reference_id));

        if ($isTamara) {
            $res = $this->tamaraService->verifyOrderPayment($invoice);
            if (! empty($res['paid'])) {
                $invoice->update([
                    'status'           => 'paid',
                    'paid_at'          => $invoice->paid_at ?: now(),
                    'payment_method'   => 'tamara',
                    'tamara_order_id'  => $res['order_id'] ?: $invoice->tamara_order_id,
                    'tamara_status'    => $res['status'] ?: 'authorised',
                    'amount_paid'      => $invoice->amount,
                    'remaining_amount' => max(0, ($invoice->agreed_amount ?? $invoice->amount) - $invoice->amount),
                ]);
                return response()->json([
                    'paid'    => true,
                    'message' => 'تم التحقق من سداد الفاتورة عبر تمارا بنجاح.',
                    'invoice' => MobileApiPresenter::coreInvoice($invoice->fresh()),
                ]);
            }
            if (! empty($res['failed'])) {
                $invoice->update(['status' => 'failed', 'tamara_status' => $res['status'] ?? 'declined']);
            }
            return response()->json([
                'paid'    => false,
                'message' => $res['error'] ?? 'العملية لم تكتمل بعد لدى تمارا.',
                'invoice' => MobileApiPresenter::coreInvoice($invoice->fresh()),
            ]);
        }

        if (! $invoice->telr_order_ref) {
            return response()->json(['paid' => false, 'message' => 'لا يوجد رقم مرجعي لدى Telr لهذه الفاتورة.'], 422);
        }

        $res = $this->telrService->checkOrder($invoice->telr_order_ref);
        if (! empty($res['success']) && ($res['code'] ?? 0) == 3) {
            $invoice->update([
                'status'           => 'paid',
                'paid_at'          => $invoice->paid_at ?: now(),
                'amount_paid'      => $invoice->amount,
                'remaining_amount' => max(0, ($invoice->agreed_amount ?? $invoice->amount) - $invoice->amount),
            ]);
            return response()->json([
                'paid'    => true,
                'message' => 'تم التحقق من سداد الفاتورة بنجاح.',
                'invoice' => MobileApiPresenter::coreInvoice($invoice->fresh()),
            ]);
        }

        if (! empty($res['success']) && in_array($res['code'] ?? 0, [-1, -2], true)) {
            $invoice->update(['status' => 'failed']);
        }

        return response()->json([
            'paid'    => false,
            'message' => $res['message'] ?? ($res['error'] ?? 'العملية لا تزال قيد المعالجة.'),
            'invoice' => MobileApiPresenter::coreInvoice($invoice->fresh()),
        ]);
    }

    public function invoicesMarkPaid(Invoice $invoice): JsonResponse
    {
        if ($invoice->isPaid()) {
            return response()->json(['message' => 'هذه الفاتورة مسجلة كمدفوعة بالفعل.', 'invoice' => MobileApiPresenter::coreInvoice($invoice)]);
        }

        $invoice->update([
            'status'           => 'paid',
            'paid_at'          => now(),
            'amount_paid'      => $invoice->amount,
            'remaining_amount' => max(0, ($invoice->agreed_amount ?? $invoice->amount) - $invoice->amount),
        ]);

        return response()->json([
            'message' => 'تم تسجيل الفاتورة كمدفوعة بنجاح.',
            'invoice' => MobileApiPresenter::coreInvoice($invoice->fresh()),
        ]);
    }

    public function invoicesRetryTelr(Invoice $invoice): JsonResponse
    {
        if ($invoice->isPaid()) {
            return response()->json(['message' => 'الفاتورة مدفوعة بالفعل.'], 422);
        }

        if ($invoice->payment_method === 'tamara') {
            return $this->invoicesRetryTamara($invoice);
        }

        $res = $this->telrService->createOrder($invoice);
        if (empty($res['success'])) {
            return response()->json(['message' => $res['error'] ?? 'تعذر إنشاء رابط Telr جديد.'], 422);
        }

        $invoice->update([
            'telr_order_ref'       => $res['ref'] ?? $invoice->telr_order_ref,
            'telr_transaction_url' => $res['url'] ?? $invoice->telr_transaction_url,
            'status'               => 'pending',
        ]);

        return response()->json([
            'message' => 'تم توليد رابط دفع Telr جديد بنجاح.',
            'invoice' => MobileApiPresenter::coreInvoice($invoice->fresh()),
        ]);
    }

    public function invoicesRetryTamara(Invoice $invoice): JsonResponse
    {
        if ($invoice->isPaid()) {
            return response()->json(['message' => 'الفاتورة مدفوعة بالفعل.'], 422);
        }

        $baseAmount    = $invoice->base_amount;
        $feePercentage = Setting::getFeePercentage('tamara');
        $feeAmount     = $feePercentage > 0 ? round(($baseAmount * $feePercentage) / 100, 2) : 0.00;
        $totalPayable  = round($baseAmount + $feeAmount, 2);

        $invoice->update([
            'payment_method' => 'tamara',
            'fee_percentage' => $feePercentage,
            'fee_amount'     => $feeAmount,
            'total_payable'  => $totalPayable,
        ]);

        $res = $this->tamaraService->createCheckoutSession($invoice);
        if (empty($res['success'])) {
            return response()->json(['message' => $res['error'] ?? 'تعذر إنشاء جلسة تمارا جديدة.'], 422);
        }

        $invoice->update([
            'tamara_url'                => $res['web_url'] ?? $invoice->tamara_url,
            'tamara_order_id'           => $res['order_id'] ?? $invoice->tamara_order_id,
            'tamara_checkout_id'        => $res['checkout_id'] ?? $invoice->tamara_checkout_id,
            'tamara_order_reference_id' => $res['order_reference_id'] ?? $invoice->tamara_order_reference_id,
            'tamara_status'             => $res['status'] ?? 'new',
            'status'                    => 'pending',
        ]);

        return response()->json([
            'message' => 'تم توليد رابط تقسيط تمارا جديد بنجاح.',
            'invoice' => MobileApiPresenter::coreInvoice($invoice->fresh()),
        ]);
    }

    public function invoicesUpdatePaymentLink(Request $request, Invoice $invoice): JsonResponse
    {
        $validated = $request->validate([
            'payment_url'          => ['nullable', 'url', 'max:2000'],
            'telr_transaction_url' => ['nullable', 'url', 'max:2000'],
            'tabby_url'            => ['nullable', 'url', 'max:2000'],
            'tamara_url'           => ['nullable', 'url', 'max:2000'],
            'telr_order_ref'       => ['nullable', 'string', 'max:100'],
        ], [
            'payment_url.url'          => 'يرجى إدخال رابط URL صحيح يبدأ بـ https://.',
            'telr_transaction_url.url' => 'يرجى إدخال رابط Telr صحيح يبدأ بـ https://.',
            'tabby_url.url'            => 'يرجى إدخال رابط تابي صحيح يبدأ بـ https://.',
            'tamara_url.url'           => 'يرجى إدخال رابط تمارا صحيح يبدأ بـ https://.',
        ]);

        $telrUrl = $validated['telr_transaction_url'] ?? $validated['payment_url'] ?? null;
        foreach ([$telrUrl, $validated['tabby_url'] ?? null, $validated['tamara_url'] ?? null] as $url) {
            if ($url && ! str_starts_with(strtolower($url), 'https://')) {
                return response()->json(['message' => 'يجب أن تبدأ روابط الدفع بـ https:// للأمان.'], 422);
            }
        }

        if (! $telrUrl && empty($validated['tabby_url']) && empty($validated['tamara_url'])) {
            return response()->json(['message' => 'يرجى إدخال رابط دفع واحد على الأقل.'], 422);
        }

        $invoice->update([
            'telr_transaction_url' => $telrUrl ?: $invoice->telr_transaction_url,
            'tabby_url'            => $validated['tabby_url'] ?? $invoice->tabby_url,
            'tamara_url'           => $validated['tamara_url'] ?? $invoice->tamara_url,
            'telr_order_ref'       => $validated['telr_order_ref'] ?? $invoice->telr_order_ref,
        ]);

        return response()->json([
            'message' => 'تم تحديث روابط الدفع بنجاح.',
            'invoice' => MobileApiPresenter::coreInvoice($invoice->fresh()),
        ]);
    }

    /* ── Core Contracts ── */

    public function contractsIndex(Request $request): JsonResponse
    {
        $query = Contract::with('customer:id,name,phone,national_id', 'lessor:id,name,phone')->latest();

        if ($request->filled('search')) {
            $s = trim((string) $request->query('search'));
            $query->where(function ($q) use ($s) {
                $q->where('contract_number', 'like', "%{$s}%")
                    ->orWhereHas('customer', fn ($sub) => $sub->where('name', 'like', "%{$s}%")->orWhere('national_id', 'like', "%{$s}%"));
            });
        }

        if ($request->filled('status')) {
            if ($request->query('status') === 'pending') {
                $query->whereIn('status', ['draft', 'sent', 'viewed', 'signed_by_lessee']);
            } else {
                $query->where('status', $request->query('status'));
            }
        }

        $paginator = $query->paginate(min(50, max(5, (int) $request->query('per_page', 15))));

        return response()->json([
            'data' => $paginator->getCollection()->map(fn ($c) => MobileApiPresenter::coreContract($c))->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }

    public function contractsShow(Contract $contract): JsonResponse
    {
        $contract->load('customer', 'lessor', 'logs', 'signatures');
        return response()->json(['contract' => MobileApiPresenter::coreContract($contract)]);
    }

    public function contractsStore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'customer_id'            => ['required', 'integer', 'exists:customers,id'],
            'lessor_id'              => ['nullable', 'integer', 'exists:customers,id'],
            'property_details'       => ['required', 'string', 'max:2000'],
            'start_date'             => ['required', 'date'],
            'end_date'               => ['required', 'date', 'after:start_date'],
            'rent_amount'            => ['required', 'numeric', 'min:1'],
            'deposit_amount'         => ['nullable', 'numeric', 'min:0'],
            'tourism_license_number' => ['nullable', 'string', 'max:120'],
            'additional_terms'       => ['nullable', 'string', 'max:5000'],
        ]);

        $templateId = ContractTemplate::where('is_active', true)->orderBy('id')->value('id') ?? 1;
        $validated['template_id']    = $templateId;
        $validated['deposit_amount'] = $validated['deposit_amount'] ?? 0;

        $contract = $this->contractService->createContract($validated, (int) Auth::guard('web')->id());
        $contract->load('customer', 'lessor');

        return response()->json([
            'message'  => 'تم إنشاء العقد بنجاح.',
            'contract' => MobileApiPresenter::coreContract($contract),
        ], 201);
    }

    public function contractsSend(Contract $contract): JsonResponse
    {
        $this->contractService->markAsSent($contract);
        return response()->json([
            'message'  => 'تم تسجيل إرسال رابط التوقيع بنجاح.',
            'contract' => MobileApiPresenter::coreContract($contract->fresh(['customer', 'lessor'])),
        ]);
    }

    public function contractsCancel(Contract $contract): JsonResponse
    {
        $user = Auth::guard('web')->user();
        if (! $user || ! $user->hasRole('admin')) {
            return response()->json(['message' => 'إلغاء العقود متاح للمدير فقط.'], 403);
        }

        try {
            $this->contractService->cancelContract($contract);
            return response()->json([
                'message'  => 'تم إلغاء العقد بنجاح.',
                'contract' => MobileApiPresenter::coreContract($contract->fresh(['customer', 'lessor'])),
            ]);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function contractsRegeneratePdf(Contract $contract): JsonResponse
    {
        if ($contract->status === ContractStatus::SIGNED) {
            $contract->update(['signed_pdf_path' => $this->contractGenerator->generateSignedPdf($contract)]);
        } else {
            $contract->update(['pdf_path' => $this->contractGenerator->generateDraftPdf($contract)]);
        }

        return response()->json([
            'message'  => 'تم تحديث ملف الـ PDF بنجاح.',
            'contract' => MobileApiPresenter::coreContract($contract->fresh(['customer', 'lessor'])),
        ]);
    }

    public function contractsUpdate(Request $request, Contract $contract): JsonResponse
    {
        if (in_array($contract->status, [ContractStatus::SIGNED, ContractStatus::CANCELLED], true)) {
            return response()->json(['message' => 'لا يمكن تعديل عقد موقّع أو ملغى.'], 422);
        }

        $validated = $request->validate([
            'property_details'       => ['required', 'string', 'max:2000'],
            'rent_amount'            => ['required', 'numeric', 'min:1'],
            'deposit_amount'         => ['nullable', 'numeric', 'min:0'],
            'start_date'             => ['required', 'date'],
            'end_date'               => ['required', 'date', 'after_or_equal:start_date'],
            'tourism_license_number' => ['nullable', 'string', 'max:120'],
            'additional_terms'       => ['nullable', 'string', 'max:5000'],
        ]);

        $contract->update([
            'property_details'       => $validated['property_details'],
            'rent_amount'            => $validated['rent_amount'],
            'deposit_amount'         => $validated['deposit_amount'] ?? 0,
            'start_date'             => $validated['start_date'],
            'end_date'               => $validated['end_date'],
            'tourism_license_number' => $validated['tourism_license_number'] ?? $contract->tourism_license_number,
            'additional_terms'       => $validated['additional_terms'] ?? $contract->additional_terms,
        ]);

        return response()->json([
            'message'  => 'تم تحديث بيانات العقد بنجاح.',
            'contract' => MobileApiPresenter::coreContract($contract->fresh(['customer', 'lessor'])),
        ]);
    }

    public function contractsDestroy(Contract $contract): JsonResponse
    {
        if ($contract->status === ContractStatus::SIGNED) {
            return response()->json(['message' => 'لا يمكن حذف عقد موقّع رسمياً.'], 422);
        }

        $contract->delete();

        return response()->json(['message' => 'تم حذف العقد بنجاح.']);
    }

    /* ── Core Clients ── */

    public function clientsIndex(Request $request): JsonResponse
    {
        $query = Customer::latest();
        if ($request->filled('search')) {
            $s = trim((string) $request->query('search'));
            $query->where(fn ($q) => $q->where('name', 'like', "%{$s}%")->orWhere('national_id', 'like', "%{$s}%")->orWhere('phone', 'like', "%{$s}%"));
        }
        if ($request->filled('type') && in_array($request->query('type'), ['lessor', 'lessee'], true)) {
            $query->where('type', $request->query('type'));
        }

        $paginator = $query->paginate(min(50, max(5, (int) $request->query('per_page', 20))));

        return response()->json([
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }

    public function clientsStore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'        => ['required', 'string', 'max:255'],
            'national_id' => ['required', 'string', 'max:30'],
            'phone'       => ['required', 'string', 'max:30'],
            'email'       => ['nullable', 'email', 'max:255'],
            'address'     => ['nullable', 'string', 'max:500'],
            'type'        => ['required', 'in:lessor,lessee'],
        ]);

        $client = Customer::create($validated);

        return response()->json([
            'message' => 'تم إضافة العميل بنجاح.',
            'client'  => $client,
        ], 201);
    }

    public function clientsUpdate(Request $request, Customer $client): JsonResponse
    {
        $validated = $request->validate([
            'name'        => ['required', 'string', 'max:255'],
            'national_id' => ['required', 'string', 'max:30'],
            'phone'       => ['required', 'string', 'max:30'],
            'email'       => ['nullable', 'email', 'max:255'],
            'address'     => ['nullable', 'string', 'max:500'],
            'type'        => ['required', 'in:lessor,lessee'],
        ]);

        $client->update($validated);

        return response()->json([
            'message' => 'تم تحديث بيانات العميل بنجاح.',
            'client'  => $client->fresh(),
        ]);
    }

    public function clientsDestroy(Customer $client): JsonResponse
    {
        if ($client->contracts()->exists()) {
            return response()->json(['message' => 'لا يمكن حذف عميل لديه عقود مرتبطة.'], 422);
        }
        $client->delete();

        return response()->json(['message' => 'تم حذف العميل بنجاح.']);
    }

    /* ── Payment Fee Settings (Admin Only) ── */

    public function getPaymentSettings(): JsonResponse
    {
        return response()->json([
            'fee_visa_percent'      => (float) Setting::get('fee_visa_percent', 5.00),
            'fee_apple_pay_percent' => (float) Setting::get('fee_apple_pay_percent', 5.00),
            'fee_tabby_percent'     => (float) Setting::get('fee_tabby_percent', 15.00),
            'fee_tamara_percent'    => (float) Setting::get('fee_tamara_percent', 15.00),
        ]);
    }

    public function updatePaymentSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'fee_visa_percent'      => ['required', 'numeric', 'min:0', 'max:100'],
            'fee_apple_pay_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'fee_tabby_percent'     => ['required', 'numeric', 'min:0', 'max:100'],
            'fee_tamara_percent'    => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        foreach ($validated as $key => $val) {
            Setting::set($key, number_format((float) $val, 2, '.', ''));
        }

        return response()->json([
            'message'  => 'تم حفظ نسب رسوم الدفع بنجاح.',
            'settings' => [
                'fee_visa_percent'      => (float) $validated['fee_visa_percent'],
                'fee_apple_pay_percent' => (float) $validated['fee_apple_pay_percent'],
                'fee_tabby_percent'     => (float) $validated['fee_tabby_percent'],
                'fee_tamara_percent'    => (float) $validated['fee_tamara_percent'],
            ],
        ]);
    }

    /* ── Staff & Admin Users Management (Admin Only) ── */

    public function usersIndex(): JsonResponse
    {
        $users = User::with('roles')->latest()->paginate(30);

        return response()->json([
            'data' => $users->getCollection()->map(fn ($u) => MobileApiPresenter::user($u))->values(),
            'meta' => [
                'current_page' => $users->currentPage(),
                'last_page'    => $users->lastPage(),
                'per_page'     => $users->perPage(),
                'total'        => $users->total(),
            ],
        ]);
    }

    public function usersStore(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'             => ['required', 'string', 'max:255'],
            'email'            => ['required', 'email', 'unique:users,email'],
            'password'         => ['required', 'confirmed', Password::min(8)],
            'role'             => ['required', 'in:admin,employee'],
            'invoice_template' => ['nullable', 'string', 'in:taotheeq,sindi'],
        ]);

        $user = User::create([
            'name'             => trim($validated['name']),
            'email'            => strtolower(trim($validated['email'])),
            'password'         => Hash::make($validated['password']),
            'invoice_template' => $validated['invoice_template'] ?? 'taotheeq',
            'is_active'        => true,
        ]);

        $user->assignRole($validated['role']);

        return response()->json([
            'message' => 'تم إنشاء حساب المستخدم بنجاح.',
            'user'    => MobileApiPresenter::user($user->fresh('roles')),
        ], 201);
    }

    public function usersToggleActive(User $user): JsonResponse
    {
        if ($user->id === (int) Auth::guard('web')->id()) {
            return response()->json(['message' => 'لا يمكنك تعطيل حسابك الخاص.'], 422);
        }

        $user->update(['is_active' => ! $user->is_active]);

        return response()->json([
            'message' => $user->is_active ? 'تم تفعيل حساب المستخدم.' : 'تم تعطيل حساب المستخدم.',
            'user'    => MobileApiPresenter::user($user->fresh('roles')),
        ]);
    }

    public function usersToggleTemplate(User $user): JsonResponse
    {
        $newTemplate = ($user->invoice_template === 'sindi') ? 'taotheeq' : 'sindi';
        $user->update(['invoice_template' => $newTemplate]);

        return response()->json([
            'message' => $newTemplate === 'sindi'
                ? 'تم التحويل إلى قالب Sindi Residence.'
                : 'تم التحويل إلى قالب توثيق العقود.',
            'user' => MobileApiPresenter::user($user->fresh('roles')),
        ]);
    }

    public function usersDestroy(User $user): JsonResponse
    {
        if ($user->id === (int) Auth::guard('web')->id()) {
            return response()->json(['message' => 'لا يمكنك حذف حسابك الخاص.'], 422);
        }

        $user->delete();

        return response()->json(['message' => 'تم حذف المستخدم بنجاح.']);
    }
}
