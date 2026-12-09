<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ProviderServiceType;
use App\Http\Controllers\Controller;
use App\Models\ProviderInvoice;
use App\Models\ProviderSubscriptionOrder;
use App\Models\ProviderWalletTransaction;
use App\Models\ServiceProvider;
use App\Services\MailConfigService;
use App\Services\MobilePushNotificationService;
use App\Services\ProviderDocumentService;
use App\Services\ProviderPaymentService;
use App\Services\ProviderSubscriptionConfigService;
use App\Services\ProviderSubscriptionPaymentService;
use App\Services\ProviderSubscriptionService;
use App\Services\ProviderWalletService;
use App\Support\MobileApiPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class AdminProvidersApiController extends Controller
{
    public function __construct(
        private ProviderSubscriptionService $subscriptionService,
        private ProviderSubscriptionPaymentService $subPaymentService,
        private ProviderWalletService $walletService,
        private ProviderPaymentService $paymentService,
        private MobilePushNotificationService $pushService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $query = ServiceProvider::withCount([
            'invoices',
            'invoices as paid_invoices_count' => fn ($q) => $q->where('status', 'paid'),
        ])->latest();

        if ($request->filled('search')) {
            $s = trim((string) $request->query('search'));
            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%{$s}%")
                    ->orWhere('business_name', 'like', "%{$s}%")
                    ->orWhere('email', 'like', "%{$s}%")
                    ->orWhere('phone', 'like', "%{$s}%");
            });
        }

        if ($request->filled('service_type') && in_array($request->query('service_type'), ProviderServiceType::values(), true)) {
            $query->where('service_type', $request->query('service_type'));
        }

        if ($request->filled('approval_status') && in_array($request->query('approval_status'), ['pending', 'approved', 'rejected'], true)) {
            $query->where('approval_status', $request->query('approval_status'));
        }

        $paginator = $query->paginate(min(50, max(5, (int) $request->query('per_page', 15))));

        return response()->json([
            'data' => $paginator->getCollection()->map(function ($p) {
                $item = MobileApiPresenter::provider($p);
                $item['invoices_count']      = (int) ($p->invoices_count ?? 0);
                $item['paid_invoices_count'] = (int) ($p->paid_invoices_count ?? 0);
                return $item;
            })->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }

    public function show(ServiceProvider $provider): JsonResponse
    {
        $docs = [];
        foreach ($provider->uploadedDocuments() as $key => $info) {
            $docs[] = [
                'key'      => $key,
                'label'    => $info['label'],
                'is_image' => (bool) $info['is_image'],
                'is_pdf'   => (bool) $info['is_pdf'],
                'url'      => url("/api/v1/admin/providers/{$provider->id}/documents/{$key}"),
            ];
        }

        $providerData = MobileApiPresenter::provider($provider);
        $providerData['documents'] = $docs;

        return response()->json([
            'provider'            => $providerData,
            'subscriptions'       => $provider->subscriptions()->latest()->take(10)->get()
                ->map(fn ($s) => MobileApiPresenter::subscriptionRecord($s))->values(),
            'subscription_orders' => $provider->subscriptionOrders()->latest()->take(10)->get()
                ->map(fn ($o) => MobileApiPresenter::subscriptionOrder($o))->values(),
            'wallet_transactions' => $provider->walletTransactions()->latest()->take(15)->get()
                ->map(fn ($t) => MobileApiPresenter::walletTransaction($t))->values(),
            'recent_invoices'     => $provider->invoices()->latest()->take(10)->get()
                ->map(fn ($i) => MobileApiPresenter::providerInvoice($i))->values(),
        ]);
    }

    public function downloadDocument(Request $request, ServiceProvider $provider, string $docKey)
    {
        $path = $provider->documentPathForKey($docKey);
        if (! $path) {
            return response()->json(['message' => 'المستند غير موجود.'], 404);
        }

        return ProviderDocumentService::streamResponse($path, $request, "provider_{$provider->id}_{$docKey}");
    }

    public function approveAccount(ServiceProvider $provider): JsonResponse
    {
        $adminId = (int) Auth::guard('web')->id();

        $provider->update([
            'is_active'        => true,
            'approval_status'  => 'approved',
            'approved_by'      => $adminId,
            'approved_at'      => now(),
            'rejection_reason' => null,
        ]);

        // Automatically grant ONE-TIME 1st Month Free Trial (race-safe & anti-abuse)
        $trial = $this->subscriptionService->activateFreeTrial($provider, $adminId);
        $grantedFreeTrial = $trial !== null;

        \Illuminate\Support\Facades\Cache::forget('admin.pending_accounts_count');
        \Illuminate\Support\Facades\Cache::forget('admin.providers.dashboard_metrics');

        $this->pushService->notifyAccountApproved($provider->fresh(), $grantedFreeTrial);

        return response()->json([
            'message'            => $grantedFreeTrial
                ? 'تم اعتماد حساب ' . $provider->business_name . ' وتفعيل الشهر الأول المجاني التجريبي تلقائياً حتى تاريخ ' . $trial->ends_at->format('Y-m-d') . '.'
                : 'تم اعتماد وتفعيل حساب ' . $provider->business_name . ' بنجاح.',
            'free_trial_granted' => $grantedFreeTrial,
            'provider'           => MobileApiPresenter::provider($provider->fresh()),
        ]);
    }

    public function rejectAccount(Request $request, ServiceProvider $provider): JsonResponse
    {
        $reason = trim((string) $request->input('rejection_reason', ''));
        $finalReason = $reason !== '' ? $reason : 'البيانات أو الوثائق المرفوعة غير مكتملة.';

        $provider->update([
            'approval_status'  => 'rejected',
            'approved_by'      => (int) Auth::guard('web')->id(),
            'approved_at'      => now(),
            'rejection_reason' => $finalReason,
        ]);

        \Illuminate\Support\Facades\Cache::forget('admin.pending_accounts_count');
        \Illuminate\Support\Facades\Cache::forget('admin.providers.dashboard_metrics');

        $this->pushService->notifyAccountRejected($provider, $finalReason);

        return response()->json([
            'message'  => 'تم رفض اعتماد حساب ' . $provider->business_name . '.',
            'provider' => MobileApiPresenter::provider($provider->fresh()),
        ]);
    }

    public function updateProvider(Request $request, ServiceProvider $provider): JsonResponse
    {
        $validated = $request->validate([
            'name'                => ['required', 'string', 'max:150'],
            'business_name'       => ['required', 'string', 'max:150'],
            'service_type'        => ['required', 'string', Rule::in(ProviderServiceType::values())],
            'property_kind'       => ['nullable', 'string', 'max:60'],
            'custom_service_name' => ['nullable', 'required_if:service_type,other', 'string', 'max:150'],
            'service_description' => ['required', 'string', 'min:5', 'max:1000'],
            'city'                => ['nullable', 'string', 'max:100'],
            'commercial_register' => ['nullable', 'string', 'max:100'],
            'national_id_number'  => ['nullable', 'string', 'max:30'],
            'bank_name'           => ['nullable', 'string', 'max:120'],
            'bank_account_name'   => ['nullable', 'string', 'max:150'],
            'iban'                => ['nullable', 'string', 'max:50'],
        ]);

        $provider->update([
            'name'                => trim($validated['name']),
            'business_name'       => trim($validated['business_name']),
            'service_type'        => $validated['service_type'],
            'property_kind'       => $validated['service_type'] === 'serviced_suites' ? ($validated['property_kind'] ?? null) : null,
            'custom_service_name' => $validated['service_type'] === 'other' ? trim((string) ($validated['custom_service_name'] ?? '')) : null,
            'service_description' => trim($validated['service_description']),
            'city'                => $validated['city'] ?? null,
            'commercial_register' => $validated['commercial_register'] ?? null,
            'national_id_number'  => $validated['national_id_number'] ?? null,
            'bank_name'           => $validated['bank_name'] ?? null,
            'bank_account_name'   => $validated['bank_account_name'] ?? null,
            'iban'                => ! empty($validated['iban']) ? strtoupper(preg_replace('/\s+/', '', $validated['iban'])) : null,
        ]);

        return response()->json([
            'message'  => 'تم تحديث بيانات مقدم الخدمة بنجاح.',
            'provider' => MobileApiPresenter::provider($provider->fresh()),
        ]);
    }

    public function toggleActive(ServiceProvider $provider): JsonResponse
    {
        $provider->update(['is_active' => ! $provider->is_active]);

        return response()->json([
            'message'  => $provider->is_active ? 'تم تفعيل الحساب.' : 'تم إيقاف دخول الحساب.',
            'provider' => MobileApiPresenter::provider($provider->fresh()),
        ]);
    }

    public function activateSubscription(Request $request, ServiceProvider $provider): JsonResponse
    {
        $validated = $request->validate([
            'duration_months'   => ['required', 'integer', 'min:1', 'max:24'],
            'amount'            => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'payment_reference' => ['nullable', 'string', 'max:120'],
            'notes'             => ['nullable', 'string', 'max:500'],
        ]);

        $sub = $this->subscriptionService->activate(
            $provider,
            (int) Auth::guard('web')->id(),
            (int) $validated['duration_months'],
            (float) ($validated['amount'] ?? 0),
            $validated['payment_reference'] ?? null,
            $validated['notes'] ?? null
        );

        return response()->json([
            'message'      => 'تم تفعيل اشتراك ' . $provider->business_name . ' حتى ' . $sub->ends_at->format('Y-m-d') . '.',
            'provider'     => MobileApiPresenter::provider($provider->fresh()),
            'subscription' => MobileApiPresenter::subscriptionRecord($sub),
        ]);
    }

    public function suspendSubscription(Request $request, ServiceProvider $provider): JsonResponse
    {
        $this->subscriptionService->suspend($provider, (int) Auth::guard('web')->id(), $request->input('notes'));

        return response()->json([
            'message'  => 'تم إيقاف اشتراك ' . $provider->business_name . '.',
            'provider' => MobileApiPresenter::provider($provider->fresh()),
        ]);
    }

    public function settleWallet(Request $request, ServiceProvider $provider): JsonResponse
    {
        $validated = $request->validate([
            'settle_mode' => ['nullable', 'string', 'in:full,partial'],
            'amount'      => ['nullable', 'numeric', 'min:0.01', 'max:500000'],
            'reference'   => ['nullable', 'string', 'max:120'],
            'notes'       => ['nullable', 'string', 'max:500'],
        ]);

        $customAmount = ($validated['settle_mode'] ?? 'full') === 'partial' && ! empty($validated['amount'])
            ? (float) $validated['amount']
            : null;

        $res = $this->walletService->settleWallet(
            $provider,
            (int) Auth::guard('web')->id(),
            $customAmount,
            $validated['reference'] ?? null,
            $validated['notes'] ?? null
        );

        if (! $res['success']) {
            return response()->json(['message' => $res['error']], 422);
        }

        $this->pushService->notifyWalletSettled($provider, (float) $res['amount'], $res['transaction']->reference);

        return response()->json([
            'message'     => 'تم تحويل مبلغ ' . number_format((float) $res['amount'], 2) . ' ر.س بنجاح.',
            'provider'    => MobileApiPresenter::provider($provider->fresh()),
            'transaction' => MobileApiPresenter::walletTransaction($res['transaction']),
        ]);
    }

    public function providerInvoices(Request $request): JsonResponse
    {
        $query = ProviderInvoice::with('provider:id,name,business_name,phone,city,service_type')->latest();

        if ($request->filled('search')) {
            $s = trim((string) $request->query('search'));
            $query->where(function ($q) use ($s) {
                $q->where('invoice_number', 'like', "%{$s}%")
                    ->orWhere('customer_name', 'like', "%{$s}%")
                    ->orWhere('title', 'like', "%{$s}%");
            });
        }
        if ($request->filled('status') && in_array($request->query('status'), ['pending', 'paid', 'failed', 'cancelled'], true)) {
            $query->where('status', $request->query('status'));
        }

        $paginator = $query->paginate(min(50, max(5, (int) $request->query('per_page', 20))));

        return response()->json([
            'data' => $paginator->getCollection()->map(fn ($i) => MobileApiPresenter::providerInvoice($i, true))->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }

    public function confirmProviderInvoicePaid(Request $request, ProviderInvoice $invoice): JsonResponse
    {
        $method  = $request->input('payment_method', $invoice->payment_method ?: 'standard');
        $updated = $this->paymentService->markPaidAndCreditWallet($invoice, $method, (int) Auth::guard('web')->id());
        $this->pushService->notifyInvoicePaid($updated);

        return response()->json([
            'message' => 'تم تأكيد سداد الفاتورة وإضافة الرصيد لمحفظة مقدم الخدمة.',
            'invoice' => MobileApiPresenter::providerInvoice($updated->load('provider'), true),
        ]);
    }

    public function checkProviderInvoiceStatus(ProviderInvoice $invoice): JsonResponse
    {
        if ($invoice->isPaid()) {
            return response()->json([
                'paid'    => true,
                'message' => 'الفاتورة مدفوعة ومضافة إلى المحفظة بالفعل.',
                'invoice' => MobileApiPresenter::providerInvoice($invoice->load('provider'), true),
            ]);
        }

        if ($invoice->payment_method === 'tamara' && $invoice->tamara_order_id) {
            $res = $this->paymentService->verifyTamaraOrder($invoice);
            if (! empty($res['paid'])) {
                $updated = $this->paymentService->markPaidAndCreditWallet($invoice, 'tamara', (int) Auth::guard('web')->id(), [
                    'tamara_status' => $res['status'] ?? 'authorised',
                ]);
                $this->pushService->notifyInvoicePaid($updated);
                return response()->json([
                    'paid'    => true,
                    'message' => 'تم التحقق من الدفع لدى تمارا وإضافة الرصيد للمحفظة.',
                    'invoice' => MobileApiPresenter::providerInvoice($updated->load('provider'), true),
                ]);
            }
            return response()->json([
                'paid'    => false,
                'message' => 'لم يتم تأكيد الدفع لدى تمارا بعد (' . ($res['status'] ?? 'pending') . ').',
                'invoice' => MobileApiPresenter::providerInvoice($invoice->load('provider'), true),
            ]);
        }

        if ($invoice->telr_order_ref) {
            $res = $this->paymentService->checkTelrOrder($invoice->telr_order_ref);
            if (! empty($res['success']) && ($res['code'] ?? 0) === 3) {
                $updated = $this->paymentService->markPaidAndCreditWallet($invoice, null, (int) Auth::guard('web')->id());
                $this->pushService->notifyInvoicePaid($updated);
                return response()->json([
                    'paid'    => true,
                    'message' => 'تم التحقق من الدفع عبر البوابة وإضافة الرصيد للمحفظة.',
                    'invoice' => MobileApiPresenter::providerInvoice($updated->load('provider'), true),
                ]);
            }
            return response()->json([
                'paid'    => false,
                'message' => 'العملية غير مدفوعة بعد (' . ($res['message'] ?? 'بانتظار الدفع') . ').',
                'invoice' => MobileApiPresenter::providerInvoice($invoice->load('provider'), true),
            ]);
        }

        return response()->json([
            'paid'    => false,
            'message' => 'لا توجد جلسة دفع مسجلة لهذه الفاتورة بعد.',
        ], 422);
    }

    public function downloadProviderInvoiceAttachment(Request $request, ProviderInvoice $invoice)
    {
        if (! $invoice->quote_attachment_path) {
            return response()->json(['message' => 'لا يوجد مرفق لهذه الفاتورة.'], 404);
        }

        return ProviderDocumentService::streamResponse(
            $invoice->quote_attachment_path,
            $request,
            "invoice_{$invoice->invoice_number}_attachment"
        );
    }

    public function approveSubscriptionOrder(Request $request, ProviderSubscriptionOrder $order): JsonResponse
    {
        $notes = trim((string) $request->input('admin_notes', ''));
        $res   = $this->subPaymentService->approveOrder($order, (int) Auth::guard('web')->id(), $notes !== '' ? $notes : null);

        if (! $res['success']) {
            return response()->json(['message' => $res['error']], 422);
        }

        return response()->json([
            'message'      => 'تمت الموافقة وتفعيل اشتراك ' . $order->provider->business_name . ' بنجاح.',
            'subscription' => MobileApiPresenter::subscriptionRecord($res['subscription']),
        ]);
    }

    public function rejectSubscriptionOrder(Request $request, ProviderSubscriptionOrder $order): JsonResponse
    {
        $notes = trim((string) $request->input('admin_notes', ''));
        $res   = $this->subPaymentService->rejectOrder($order, (int) Auth::guard('web')->id(), $notes !== '' ? $notes : null);

        if (! $res['success']) {
            return response()->json(['message' => $res['error']], 422);
        }

        return response()->json(['message' => 'تم رفض طلب الاشتراك رقم ' . $order->order_number . '.']);
    }

    public function verifySubscriptionOrder(ProviderSubscriptionOrder $order): JsonResponse
    {
        $res = $this->subPaymentService->verifyAndMarkPaid($order);

        return response()->json([
            'paid'    => ! empty($res['paid']),
            'message' => ! empty($res['paid'])
                ? 'تم التحقق من سداد الطلب رقم ' . $order->order_number . ' بنجاح.'
                : ($res['error'] ?? 'لم يتم تأكيد السداد لدى البوابة بعد.'),
            'order'   => MobileApiPresenter::subscriptionOrder($order->fresh()),
        ]);
    }

    public function getSubscriptionSettings(): JsonResponse
    {
        return response()->json(['config' => ProviderSubscriptionConfigService::getConfig()]);
    }

    public function saveSubscriptionSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'plan_1m_enabled'  => ['nullable', 'boolean'],
            'plan_1m_price'    => ['required', 'numeric', 'min:0', 'max:100000'],
            'plan_1m_label'    => ['required', 'string', 'max:120'],
            'plan_3m_enabled'  => ['nullable', 'boolean'],
            'plan_3m_price'    => ['required', 'numeric', 'min:0', 'max:100000'],
            'plan_3m_label'    => ['required', 'string', 'max:120'],
            'plan_6m_enabled'  => ['nullable', 'boolean'],
            'plan_6m_price'    => ['required', 'numeric', 'min:0', 'max:100000'],
            'plan_6m_label'    => ['required', 'string', 'max:120'],
            'plan_12m_enabled' => ['nullable', 'boolean'],
            'plan_12m_price'   => ['required', 'numeric', 'min:0', 'max:100000'],
            'plan_12m_label'   => ['required', 'string', 'max:120'],
            'features_text'    => ['nullable', 'string', 'max:2000'],
            'whatsapp'         => ['nullable', 'string', 'max:30'],
            'phone'            => ['nullable', 'string', 'max:30'],
            'email'            => ['nullable', 'email', 'max:180'],
            'bank_name'        => ['nullable', 'string', 'max:120'],
            'bank_account'     => ['nullable', 'string', 'max:150'],
            'bank_iban'        => ['nullable', 'string', 'max:50'],
            'contact_note'     => ['nullable', 'string', 'max:1000'],
        ]);

        ProviderSubscriptionConfigService::saveConfig(array_merge($validated, [
            'plan_1m_enabled'  => $request->boolean('plan_1m_enabled'),
            'plan_3m_enabled'  => $request->boolean('plan_3m_enabled'),
            'plan_6m_enabled'  => $request->boolean('plan_6m_enabled'),
            'plan_12m_enabled' => $request->boolean('plan_12m_enabled'),
        ]));

        return response()->json([
            'message' => 'تم حفظ إعدادات باقات الاشتراك والأسعار وبيانات التواصل بنجاح.',
            'config'  => ProviderSubscriptionConfigService::getConfig(),
        ]);
    }

    public function getMailSettings(): JsonResponse
    {
        return response()->json(['mail' => MailConfigService::getSettingsForView()]);
    }

    public function saveMailSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'smtp_enabled'      => ['nullable', 'boolean'],
            'smtp_host'         => ['nullable', 'required_if:smtp_enabled,1', 'string', 'max:200'],
            'smtp_port'         => ['nullable', 'required_if:smtp_enabled,1', 'integer', 'min:1', 'max:65535'],
            'smtp_encryption'   => ['nullable', 'string', 'in:tls,ssl,none'],
            'smtp_username'     => ['nullable', 'string', 'max:200'],
            'smtp_password'     => ['nullable', 'string', 'max:300'],
            'smtp_from_address' => ['nullable', 'required_if:smtp_enabled,1', 'email', 'max:200'],
            'smtp_from_name'    => ['nullable', 'string', 'max:150'],
        ]);

        MailConfigService::saveSettings([
            'smtp_enabled'      => $request->boolean('smtp_enabled'),
            'smtp_host'         => $validated['smtp_host'] ?? '',
            'smtp_port'         => $validated['smtp_port'] ?? 587,
            'smtp_encryption'   => $validated['smtp_encryption'] ?? 'tls',
            'smtp_username'     => $validated['smtp_username'] ?? '',
            'smtp_password'     => $validated['smtp_password'] ?? '',
            'smtp_from_address' => $validated['smtp_from_address'] ?? '',
            'smtp_from_name'    => $validated['smtp_from_name'] ?? 'بوابة مقدمي الخدمات',
        ]);

        return response()->json([
            'message' => 'تم حفظ إعدادات البريد الإلكتروني (SMTP) بنجاح.',
            'mail'    => MailConfigService::getSettingsForView(),
        ]);
    }

    public function testMailSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'test_email' => ['required', 'email', 'max:200'],
        ]);

        try {
            MailConfigService::apply();
            Mail::raw(
                'رسالة اختبار من تطبيق ثقة — إعدادات البريد الإلكتروني (SMTP) تعمل بنجاح! (' . now()->format('Y-m-d H:i') . ')',
                function ($msg) use ($validated) {
                    $msg->to($validated['test_email'])
                        ->subject('اختبار إرسال البريد — منصة ثقة');
                }
            );

            return response()->json(['message' => 'تم إرسال رسالة الاختبار بنجاح إلى: ' . $validated['test_email']]);
        } catch (\Throwable $e) {
            return response()->json(['message' => 'فشل إرسال رسالة الاختبار: ' . $e->getMessage()], 422);
        }
    }

    public function wallets(): JsonResponse
    {
        $providersWithBalance = ServiceProvider::where('wallet_balance', '>', 0)
            ->orderByDesc('wallet_balance')
            ->take(50)
            ->get()
            ->map(fn ($p) => MobileApiPresenter::provider($p))
            ->values();

        $totals = ServiceProvider::query()->selectRaw('
            COALESCE(SUM(wallet_balance), 0) as total_owed,
            COALESCE(SUM(total_settled), 0) as total_settled,
            COALESCE(SUM(total_earned), 0) as total_earned
        ')->first();

        $transactions = ProviderWalletTransaction::with('provider:id,name,business_name', 'invoice:id,invoice_number')
            ->latest()
            ->take(30)
            ->get()
            ->map(fn ($t) => MobileApiPresenter::walletTransaction($t))
            ->values();

        return response()->json([
            'totals' => [
                'total_owed'    => round((float) ($totals->total_owed ?? 0), 2),
                'total_settled' => round((float) ($totals->total_settled ?? 0), 2),
                'total_earned'  => round((float) ($totals->total_earned ?? 0), 2),
            ],
            'providers_with_balance' => $providersWithBalance,
            'recent_transactions'    => $transactions,
        ]);
    }
}
