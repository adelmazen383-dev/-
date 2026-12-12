<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ProviderServiceType;
use App\Http\Controllers\Controller;
use App\Models\ProviderInvoice;
use App\Models\ProviderSubscriptionOrder;
use App\Models\ProviderWalletTransaction;
use App\Models\ServiceProvider;
use App\Models\WhatsAppMessageLog;
use App\Services\MailConfigService;
use App\Services\MobilePushNotificationService;
use App\Services\ProviderAttendanceService;
use App\Services\ProviderDocumentService;
use App\Services\ProviderPaymentService;
use App\Services\ProviderSubscriptionConfigService;
use App\Services\ProviderSubscriptionPaymentService;
use App\Services\ProviderSubscriptionService;
use App\Services\ProviderWalletService;
use App\Services\WhatsAppConfigService;
use App\Services\WhatsAppHealthMonitorService;
use App\Services\WhatsAppService;
use Illuminate\Validation\Rule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class ServiceProviderAdminController extends Controller
{
    public function __construct(
        private ProviderSubscriptionService $subscriptionService,
        private ProviderSubscriptionPaymentService $subPaymentService,
        private ProviderWalletService $walletService,
        private ProviderPaymentService $paymentService,
        private MobilePushNotificationService $pushService,
        private ProviderAttendanceService $attendanceService,
        private WhatsAppService $whatsAppService,
        private WhatsAppHealthMonitorService $healthMonitor
    ) {
    }

    /**
     * Isolated overview dashboard for Service Providers (completely separate from core site Dashboard).
     */
    public function dashboard()
    {
        $overdueHeldHours = WhatsAppConfigService::overdueHeldHours();

        // Single-pass SQL aggregates cached in Redis (invalidated automatically on write via AppServiceProvider)
        $metrics = \Illuminate\Support\Facades\Cache::remember('admin.providers.dashboard_metrics', 120, function () use ($overdueHeldHours) {
            $now    = now()->toDateTimeString();
            $cutoff = now()->subHours($overdueHeldHours)->toDateTimeString();

            $spAgg = ServiceProvider::query()->selectRaw("
                COUNT(*) as total_providers,
                SUM(CASE WHEN is_active = 1 AND subscription_status = 'active' AND subscription_ends_at > ? THEN 1 ELSE 0 END) as active_subscribers,
                COALESCE(SUM(wallet_balance), 0) as total_wallet_owed,
                COALESCE(SUM(total_settled), 0) as total_settled
            ", [$now])->first();

            $invAgg = ProviderInvoice::query()->selectRaw("
                COUNT(*) as total_invoices,
                SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) as paid_invoices,
                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_invoices,
                COALESCE(SUM(CASE WHEN status = 'paid' THEN amount ELSE 0 END), 0) as paid_volume,
                COALESCE(SUM(CASE WHEN status = 'paid' AND attendance_verification_required = 1 AND wallet_credited_at IS NULL THEN amount ELSE 0 END), 0) as total_held_balance,
                SUM(CASE WHEN status = 'paid' AND attendance_verification_required = 1 AND wallet_credited_at IS NULL THEN 1 ELSE 0 END) as held_invoices_count,
                COALESCE(SUM(CASE WHEN status = 'paid' AND attendance_verification_required = 1 AND wallet_credited_at IS NULL AND COALESCE(paid_at, updated_at) <= ? THEN amount ELSE 0 END), 0) as overdue_held_balance,
                SUM(CASE WHEN status = 'paid' AND attendance_verification_required = 1 AND wallet_credited_at IS NULL AND COALESCE(paid_at, updated_at) <= ? THEN 1 ELSE 0 END) as overdue_held_count,
                SUM(CASE WHEN attendance_verification_required = 1 AND attendance_verified_at IS NULL AND attendance_code_delivery_status = 'failed' AND status != 'cancelled' THEN 1 ELSE 0 END) as failed_delivery_count
            ", [$cutoff, $cutoff])->first();

            $typeCounts = ServiceProvider::query()
                ->selectRaw('service_type, COUNT(*) as cnt')
                ->groupBy('service_type')
                ->pluck('cnt', 'service_type')
                ->all();

            $totalProviders    = (int) ($spAgg->total_providers ?? 0);
            $activeSubscribers = (int) ($spAgg->active_subscribers ?? 0);

            return [
                'totalProviders'      => $totalProviders,
                'activeSubscribers'   => $activeSubscribers,
                'pendingSubscribers'  => max(0, $totalProviders - $activeSubscribers),
                'totalWalletOwed'     => (float) ($spAgg->total_wallet_owed ?? 0),
                'totalSettled'        => (float) ($spAgg->total_settled ?? 0),
                'totalInvoices'       => (int) ($invAgg->total_invoices ?? 0),
                'paidInvoices'        => (int) ($invAgg->paid_invoices ?? 0),
                'pendingInvoices'     => (int) ($invAgg->pending_invoices ?? 0),
                'paidVolume'          => (float) ($invAgg->paid_volume ?? 0),
                'totalHeldBalance'    => (float) ($invAgg->total_held_balance ?? 0),
                'heldInvoicesCount'   => (int) ($invAgg->held_invoices_count ?? 0),
                'overdueHeldBalance'  => (float) ($invAgg->overdue_held_balance ?? 0),
                'overdueHeldCount'    => (int) ($invAgg->overdue_held_count ?? 0),
                'failedDeliveryCount' => (int) ($invAgg->failed_delivery_count ?? 0),
                'typeCounts'          => $typeCounts,
            ];
        });

        $totalProviders      = $metrics['totalProviders'];
        $activeSubscribers   = $metrics['activeSubscribers'];
        $pendingSubscribers  = $metrics['pendingSubscribers'];
        $totalWalletOwed     = $metrics['totalWalletOwed'];
        $totalSettled        = $metrics['totalSettled'];
        $totalInvoices       = $metrics['totalInvoices'];
        $paidInvoices        = $metrics['paidInvoices'];
        $pendingInvoices     = $metrics['pendingInvoices'];
        $paidVolume          = $metrics['paidVolume'];
        $totalHeldBalance    = $metrics['totalHeldBalance'] ?? 0.0;
        $heldInvoicesCount   = $metrics['heldInvoicesCount'] ?? 0;
        $overdueHeldBalance  = $metrics['overdueHeldBalance'] ?? 0.0;
        $overdueHeldCount    = $metrics['overdueHeldCount'] ?? 0;
        $failedDeliveryCount = $metrics['failedDeliveryCount'] ?? 0;

        $overdueHeldInvoices = ProviderInvoice::with('provider:id,name,business_name,phone')
            ->overdueHeldBalance($overdueHeldHours)
            ->orderByRaw('COALESCE(paid_at, updated_at) ASC')
            ->take(15)
            ->get();

        $providersWithBalance = ServiceProvider::where('wallet_balance', '>', 0)
            ->orderByDesc('wallet_balance')
            ->take(8)
            ->get();

        $recentProviders = ServiceProvider::latest()->take(6)->get();
        $recentInvoices = ProviderInvoice::with('provider:id,name,business_name')->latest()->take(8)->get();

        // Accounts awaiting Admin KYC verification & activation (bounded + eager-loaded)
        $pendingAccounts = ServiceProvider::where('approval_status', 'pending')
            ->with(['subscriptionOrders' => fn ($q) => $q->whereIn('status', [
                ProviderSubscriptionOrder::STATUS_PAID,
                ProviderSubscriptionOrder::STATUS_APPROVED,
            ])->latest('paid_at')])
            ->latest()
            ->take(30)
            ->get();

        // Complete log of direct online subscription payments (bounded + eager-loaded)
        $recentPaidOrders = ProviderSubscriptionOrder::with(['provider:id,name,business_name', 'subscription'])
            ->whereIn('status', [
                ProviderSubscriptionOrder::STATUS_PAID,
                ProviderSubscriptionOrder::STATUS_APPROVED,
            ])
            ->latest('paid_at')
            ->take(15)
            ->get();

        $byServiceType = [];
        foreach (ProviderServiceType::cases() as $type) {
            $byServiceType[$type->value] = [
                'enum'  => $type,
                'count' => (int) ($metrics['typeCounts'][$type->value] ?? 0),
            ];
        }

        return view('admin.providers.dashboard', compact(
            'totalProviders',
            'activeSubscribers',
            'pendingSubscribers',
            'totalWalletOwed',
            'totalSettled',
            'totalInvoices',
            'paidInvoices',
            'pendingInvoices',
            'paidVolume',
            'totalHeldBalance',
            'heldInvoicesCount',
            'overdueHeldBalance',
            'overdueHeldCount',
            'overdueHeldHours',
            'overdueHeldInvoices',
            'failedDeliveryCount',
            'providersWithBalance',
            'recentProviders',
            'recentInvoices',
            'pendingAccounts',
            'recentPaidOrders',
            'byServiceType'
        ));
    }

    /**
     * List & filter all service providers.
     */
    public function index(Request $request)
    {
        $query = ServiceProvider::withCount([
            'invoices',
            'invoices as paid_invoices_count' =>fn ($q) =>$q->where('status', 'paid'),
        ])->latest();

        if ($request->filled('search')) {
            $s = trim((string) $request->search);
            $query->where(function ($q) use ($s) {
                $q->where('name', 'like', "%{$s}%")
                    ->orWhere('business_name', 'like', "%{$s}%")
                    ->orWhere('email', 'like', "%{$s}%")
                    ->orWhere('phone', 'like', "%{$s}%")
                    ->orWhere('custom_service_name', 'like', "%{$s}%");
            });
        }

        if ($request->filled('service_type') && in_array($request->service_type, ProviderServiceType::values(), true)) {
            $query->where('service_type', $request->service_type);
        }

        if ($request->filled('sub_status')) {
            match ($request->sub_status) {
                'active' =>$query->where('is_active', true)
                    ->where('subscription_status', 'active')
                    ->where('subscription_ends_at', '>', now()),
                'trial' =>$query->where('is_active', true)
                    ->where('subscription_status', 'active')
                    ->where('is_on_trial', true)
                    ->where('subscription_ends_at', '>', now()),
                'expired' =>$query->whereNotNull('subscription_ends_at')
                    ->where('subscription_ends_at', '<=', now()),
                'inactive' =>$query->where('subscription_status', 'inactive'),
                'suspended' =>$query->where(function ($q) {
                    $q->where('is_active', false)->orWhere('subscription_status', 'suspended');
                }),
                default =>null,
            };
        }

        if ($request->filled('approval_status') && in_array($request->approval_status, ['pending', 'approved', 'rejected'], true)) {
            $query->where('approval_status', $request->approval_status);
        }

        $providers = $query->paginate(15)->withQueryString();
        $serviceTypes = ProviderServiceType::options();

        return view('admin.providers.index', compact('providers', 'serviceTypes'));
    }

    /**
     * Full provider dossier: service details, subscription management, wallet settlement, invoices.
     */
    public function show(ServiceProvider $provider)
    {
        $provider->load('approvedByAdmin');
        $subscriptions = $provider->subscriptions()->with('activatedByAdmin')->latest()->take(15)->get();
        $subscriptionOrders = $provider->subscriptionOrders()->with(['approvedByAdmin', 'subscription'])->latest()->take(20)->get();
        $transactions = $provider->walletTransactions()->with(['invoice', 'admin'])->latest()->take(20)->get();
        $invoices = $provider->invoices()->latest()->paginate(10);
        $contracts = $provider->isServicedSuites() ? $provider->contracts()->latest()->take(15)->get() : collect();
        $subConfig = ProviderSubscriptionConfigService::getConfig();
        $serviceTypes = ProviderServiceType::options();
        $heldBalance = $provider->heldBalance();
        $heldInvoicesCount = $provider->heldInvoicesCount();

        return view('admin.providers.show', compact('provider', 'subscriptions', 'subscriptionOrders', 'transactions', 'invoices', 'contracts', 'subConfig', 'serviceTypes', 'heldBalance', 'heldInvoicesCount'));
    }

    /**
     * Admin approves & activates a provider's account (KYC verification gate).
     * Once approved, if their subscription is paid & active, invoices and contracts unlock immediately.
     */
    public function approveAccount(ServiceProvider $provider)
    {
        $provider->update([
            'is_active'        => true,
            'approval_status'  => 'approved',
            'approved_by'      => (int) Auth::id(),
            'approved_at'      => now(),
            'rejection_reason' => null,
        ]);

        $trial = $this->subscriptionService->activateFreeTrial($provider, (int) Auth::id());
        $provider->refresh();

        \Illuminate\Support\Facades\Cache::forget('admin.pending_accounts_count');
        \Illuminate\Support\Facades\Cache::forget('admin.providers.dashboard_metrics');

        $this->pushService->notifyAccountApproved($provider, $trial !== null);

        $extra = $trial
            ? ' وتم تفعيل الشهر الأول المجاني التجريبي تلقائياً حتى تاريخ ' . $trial->ends_at->format('Y-m-d') . '، وبعدها يلزم الاشتراك الشهري.'
            : ($provider->hasActiveSubscription()
                ? ' وبما أن اشتراكه مفعّل مسبقاً، أصبح بإمكانه إصدار الفواتير والعقود فوراً.'
                : ' ويمكنه الآن الاشتراك مباشرة من حسابه لبدء إصدار الفواتير والعقود.');

        return back()->with('success', 'تم اعتماد وتفعيل حساب ' . $provider->business_name . ' بنجاح.' . $extra);
    }

    /**
     * Admin rejects a provider's account (blocks issuing invoices & contracts even if subscription was paid).
     */
    public function rejectAccount(Request $request, ServiceProvider $provider)
    {
        $reason = trim((string) $request->input('rejection_reason', ''));
        $finalReason = $reason !== '' ? $reason : 'البيانات أو الوثائق المرفوعة غير مكتملة.';

        $provider->update([
            'approval_status'  => 'rejected',
            'approved_by'      => (int) Auth::id(),
            'approved_at'      => now(),
            'rejection_reason' => $finalReason,
        ]);

        \Illuminate\Support\Facades\Cache::forget('admin.pending_accounts_count');
        \Illuminate\Support\Facades\Cache::forget('admin.providers.dashboard_metrics');

        $this->pushService->notifyAccountRejected($provider->fresh(), $finalReason);

        return back()->with('success', 'تم رفض اعتماد حساب ' . $provider->business_name . ' ولن يتمكن من إصدار الفواتير أو العقود.');
    }

    /**
     * Admin approves a paid direct subscription order -> activates the provider's subscription immediately.
     */
    public function approveSubscriptionOrder(Request $request, ProviderSubscriptionOrder $order)
    {
        $notes = trim((string) $request->input('admin_notes', ''));
        $res = $this->subPaymentService->approveOrder($order, (int) Auth::id(), $notes !== '' ? $notes : null);

        if (! $res['success']) {
            return back()->with('error', $res['error']);
        }

        $sub = $res['subscription'];
        return back()->with('success', 'تمت الموافقة وتفعيل اشتراك ' . $order->provider->business_name . ' (' . $order->plan_name . ') حتى تاريخ ' . $sub->ends_at->format('Y-m-d') . ' بنجاح.');
    }

    /**
     * Admin rejects a paid subscription order.
     */
    public function rejectSubscriptionOrder(Request $request, ProviderSubscriptionOrder $order)
    {
        $notes = trim((string) $request->input('admin_notes', ''));
        $res = $this->subPaymentService->rejectOrder($order, (int) Auth::id(), $notes !== '' ? $notes : null);

        if (! $res['success']) {
            return back()->with('error', $res['error']);
        }

        return back()->with('success', 'تم رفض طلب الاشتراك رقم ' . $order->order_number . '.');
    }

    /**
     * Admin checks live gateway status for a pending subscription order.
     */
    public function verifySubscriptionOrder(ProviderSubscriptionOrder $order)
    {
        $res = $this->subPaymentService->verifyAndMarkPaid($order);

        if (! empty($res['paid'])) {
            return back()->with('success', 'تم التحقق من سداد الطلب رقم ' . $order->order_number . ' بنجاح وهو الآن جاهز للموافقة والتفعيل.');
        }

        return back()->with('error', $res['error'] ?? 'لم يتم تأكيد سداد هذا الطلب لدى بوابة الدفع بعد.');
    }

    /**
     * Admin-only update of a provider's locked details (profile, service type, bank details).
     */
    public function updateProvider(Request $request, ServiceProvider $provider)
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
            'iban'                => !empty($validated['iban']) ? strtoupper(preg_replace('/\s+/', '', $validated['iban'])) : null,
        ]);

        return back()->with('success', 'تم تحديث بيانات مقدم الخدمة بنجاح من قبل الإدارة.');
    }

    /**
     * Subscription Plans, Pricing & Contact Channels Control Panel.
     */
    public function subscriptionSettings()
    {
        $config = ProviderSubscriptionConfigService::getConfig();
        return view('admin.providers.subscription-settings', compact('config'));
    }

    public function saveSubscriptionSettings(Request $request)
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

        ProviderSubscriptionConfigService::saveConfig([
            'plan_1m_enabled'  => $request->boolean('plan_1m_enabled'),
            'plan_1m_price'    => $validated['plan_1m_price'],
            'plan_1m_label'    => $validated['plan_1m_label'],
            'plan_3m_enabled'  => $request->boolean('plan_3m_enabled'),
            'plan_3m_price'    => $validated['plan_3m_price'],
            'plan_3m_label'    => $validated['plan_3m_label'],
            'plan_6m_enabled'  => $request->boolean('plan_6m_enabled'),
            'plan_6m_price'    => $validated['plan_6m_price'],
            'plan_6m_label'    => $validated['plan_6m_label'],
            'plan_12m_enabled' => $request->boolean('plan_12m_enabled'),
            'plan_12m_price'   => $validated['plan_12m_price'],
            'plan_12m_label'   => $validated['plan_12m_label'],
            'features_text'    => $validated['features_text'] ?? '',
            'whatsapp'         => $validated['whatsapp'] ?? '',
            'phone'            => $validated['phone'] ?? '',
            'email'            => $validated['email'] ?? '',
            'bank_name'        => $validated['bank_name'] ?? '',
            'bank_account'     => $validated['bank_account'] ?? '',
            'bank_iban'        => $validated['bank_iban'] ?? '',
            'contact_note'     => $validated['contact_note'] ?? '',
        ]);

        return back()->with('success', 'تم حفظ إعدادات باقات الاشتراك والأسعار وبيانات التواصل بنجاح وستظهر لمقدمي الخدمات فوراً.');
    }

    /**
     * Securely stream a provider's private KYC document for Admin verification.
     */
    public function downloadDocument(Request $request, ServiceProvider $provider, string $docKey)
    {
        $path = $provider->documentPathForKey($docKey);

        if (!$path) {
            abort(404, 'المستند غير موجود.');
        }

        return ProviderDocumentService::streamResponse($path, $request, "provider_{$provider->id}_{$docKey}");
    }

    /**
     * Activate or extend monthly subscription for a provider.
     */
    public function activateSubscription(Request $request, ServiceProvider $provider)
    {
        $validated = $request->validate([
            'duration_months' =>['required', 'integer', 'min:1', 'max:24'],
            'amount' =>['nullable', 'numeric', 'min:0', 'max:100000'],
            'payment_reference' =>['nullable', 'string', 'max:120'],
            'notes' =>['nullable', 'string', 'max:500'],
        ]);

        $sub = $this->subscriptionService->activate(
            $provider,
            (int) Auth::id(),
            (int) $validated['duration_months'],
            (float) ($validated['amount'] ?? 0),
            $validated['payment_reference'] ?? null,
            $validated['notes'] ?? null
        );

        return back()->with('success', 'تم تفعيل اشتراك ' . $provider->business_name . ' حتى تاريخ ' . $sub->ends_at->format('Y-m-d') . '، وأصبح بإمكانه إنشاء الفواتير فوراً.');
    }

    /**
     * Suspend active subscription (blocks creating new invoices immediately).
     */
    public function suspendSubscription(Request $request, ServiceProvider $provider)
    {
        $this->subscriptionService->suspend($provider, (int) Auth::id(), $request->input('notes'));

        return back()->with('success', 'تم إيقاف اشتراك ' . $provider->business_name . ' ولن يتمكن من إنشاء فواتير جديدة حتى إعادة التفعيل.');
    }

    /**
     * Toggle provider login account active/suspended.
     */
    public function toggleActive(ServiceProvider $provider)
    {
        $provider->update(['is_active' =>!$provider->is_active]);

        return back()->with('success', $provider->is_active
            ? 'تم تفعيل حساب ' . $provider->business_name . '.'
            : 'تم إيقاف دخول حساب ' . $provider->business_name . '.');
    }

    /**
     * Transfer payout to provider and zero (or partially settle) their wallet balance.
     */
    public function settleWallet(Request $request, ServiceProvider $provider)
    {
        $validated = $request->validate([
            'settle_mode' =>['nullable', 'string', 'in:full,partial'],
            'amount' =>['nullable', 'numeric', 'min:0.01', 'max:500000'],
            'reference' =>['nullable', 'string', 'max:120'],
            'notes' =>['nullable', 'string', 'max:500'],
        ]);

        $customAmount = ($validated['settle_mode'] ?? 'full') === 'partial' && !empty($validated['amount'])
            ? (float) $validated['amount']
            : null;

        $res = $this->walletService->settleWallet(
            $provider,
            (int) Auth::id(),
            $customAmount,
            $validated['reference'] ?? null,
            $validated['notes'] ?? null
        );

        if (!$res['success']) {
            return back()->with('error', $res['error']);
        }

        $this->pushService->notifyWalletSettled(
            $provider->fresh(),
            (float) $res['amount'],
            $res['transaction']->reference ?? ($validated['reference'] ?? null)
        );

        return back()->with('success', 'تم تسجيل تحويل مبلغ ' . number_format($res['amount'], 2) . ' ر.س إلى ' . $provider->business_name . '. الرصيد المتبقي في المحفظة: ' . number_format($res['balance_after'], 2) . ' ر.س.');
    }

    /**
     * Admin view of ALL service provider invoices (completely separate from core /invoices).
     */
    public function invoices(Request $request)
    {
        $query = ProviderInvoice::with('provider')->latest();

        if ($request->filled('search')) {
            $s = trim((string) $request->search);
            $query->where(function ($q) use ($s) {
                $q->where('invoice_number', 'like', "%{$s}%")
                    ->orWhere('customer_name', 'like', "%{$s}%")
                    ->orWhere('customer_phone', 'like', "%{$s}%")
                    ->orWhere('title', 'like', "%{$s}%")
                    ->orWhereHas('provider', fn ($pq) =>$pq->where('business_name', 'like', "%{$s}%")->orWhere('name', 'like', "%{$s}%"));
            });
        }

        if ($request->filled('service_type') && in_array($request->service_type, ProviderServiceType::values(), true)) {
            $query->where('service_type', $request->service_type);
        }

        if ($request->filled('status') && in_array($request->status, ['pending', 'paid', 'failed', 'cancelled'], true)) {
            $query->where('status', $request->status);
        }

        $overdueHeldHours = WhatsAppConfigService::overdueHeldHours();

        if ($request->filled('attendance_status')) {
            match ($request->attendance_status) {
                'held'            => $query->heldBalance(),
                'overdue_held'    => $query->overdueHeldBalance($overdueHeldHours)->reorder()->orderByRaw('COALESCE(paid_at, updated_at) ASC'),
                'failed_delivery' => $query->failedAttendanceDelivery(),
                'awaiting'        => $query->awaitingAttendance(),
                'verified'        => $query->whereNotNull('attendance_verified_at'),
                default           => null,
            };
        }

        if ($request->filled('provider_id')) {
            $query->where('service_provider_id', (int) $request->provider_id);
        }

        $invoices = $query->paginate(20)->withQueryString();
        $serviceTypes = ProviderServiceType::options();
        $providers = ServiceProvider::orderBy('business_name')->get(['id', 'business_name', 'name']);
        $overdueHeldCount = ProviderInvoice::overdueHeldBalance($overdueHeldHours)->count();
        $failedDeliveryCount = ProviderInvoice::failedAttendanceDelivery()->count();

        return view('admin.providers.invoices', compact(
            'invoices',
            'serviceTypes',
            'providers',
            'overdueHeldHours',
            'overdueHeldCount',
            'failedDeliveryCount'
        ));
    }

    /**
     * Admin detailed view of a single provider invoice.
     */
    public function showInvoice(ProviderInvoice $invoice)
    {
        $invoice->load(['provider', 'verifiedByAdmin', 'attendanceVerifiedByAdmin', 'walletTransaction']);
        $whatsappLogs = Schema::hasTable('whatsapp_message_logs')
            ? $invoice->whatsappLogs()->with('admin:id,name')->take(10)->get()
            : collect();
        $waConfig = WhatsAppConfigService::getSettingsForView();

        return view('admin.providers.invoice-show', compact('invoice', 'whatsappLogs', 'waConfig'));
    }

    public function downloadInvoiceAttachment(Request $request, ProviderInvoice $invoice)
    {
        if (!$invoice->quote_attachment_path) {
            abort(404);
        }

        return ProviderDocumentService::streamResponse($invoice->quote_attachment_path, $request, "invoice_{$invoice->invoice_number}_attachment");
    }

    /**
     * Admin triggers live gateway status verification (Telr / Tamara) for a provider invoice.
     */
    public function checkInvoiceStatus(ProviderInvoice $invoice)
    {
        if ($invoice->isPaid()) {
            if ($invoice->isAmountHeld()) {
                return back()->with('warning', 'الفاتورة مدفوعة بالفعل، والمبلغ محفوظ حالياً كمبلغ معلق لحين إدخال رمز التحقق من الحضور.');
            }
            return back()->with('success', 'الفاتورة مدفوعة ومضافة إلى محفظة مقدم الخدمة بالفعل.');
        }

        if ($invoice->payment_method === 'tamara' && $invoice->tamara_order_id) {
            $res = $this->paymentService->verifyTamaraOrder($invoice);
            if (!empty($res['paid'])) {
                $updated = $this->paymentService->markPaidAndCreditWallet($invoice, 'tamara', (int) Auth::id(), [
                    'tamara_status' =>$res['status'] ?? 'authorised',
                ]);
                $this->pushService->notifyInvoicePaid($updated);
                if ($updated->isAmountHeld()) {
                    return back()->with('success', 'تم التحقق من الدفع لدى تمارا! المبلغ محفوظ حالياً كمبلغ معلق لحين تأكيد رمز الحضور من مقدم الخدمة.');
                }
                return back()->with('success', 'تم التحقق من الدفع لدى تمارا وتمت إضافة الرصيد إلى محفظة مقدم الخدمة.');
            }
            return back()->with('error', 'لم يتم تأكيد الدفع لدى تمارا بعد. الحالة: ' . ($res['status'] ?? 'غير معروف'));
        }

        if ($invoice->telr_order_ref) {
            $res = $this->paymentService->checkTelrOrder($invoice->telr_order_ref);
            if ($res['success'] && ($res['code'] ?? 0) === 3) {
                $updated = $this->paymentService->markPaidAndCreditWallet($invoice, null, (int) Auth::id());
                $this->pushService->notifyInvoicePaid($updated);
                if ($updated->isAmountHeld()) {
                    return back()->with('success', 'تم التحقق من الدفع عبر البوابة! المبلغ محفوظ حالياً كمبلغ معلق لحين تأكيد رمز الحضور من مقدم الخدمة.');
                }
                return back()->with('success', 'تم التحقق من الدفع عبر البوابة وتمت إضافة الرصيد إلى محفظة مقدم الخدمة.');
            }
            return back()->with('error', 'العملية غير مدفوعة بعد لدى البوابة (' . ($res['message'] ?? 'بانتظار الدفع') . ').');
        }

        return back()->with('error', 'لا توجد جلسة دفع مسجلة لهذه الفاتورة بعد.');
    }

    /**
     * Admin manually confirms a verified payment (holds amount if attendance code not yet verified).
     */
    public function confirmInvoicePaid(Request $request, ProviderInvoice $invoice)
    {
        if ($invoice->isPaid() && $invoice->isWalletCredited()) {
            return back()->with('success', 'الفاتورة مؤكدة ومضافة إلى المحفظة مسبقاً.');
        }

        $method = $request->input('payment_method', $invoice->payment_method ?: 'standard');
        $updated = $this->paymentService->markPaidAndCreditWallet($invoice, $method, (int) Auth::id());
        $this->pushService->notifyInvoicePaid($updated);

        if ($updated->isAmountHeld()) {
            return back()->with('success', 'تم تأكيد سداد الفاتورة رقم ' . $invoice->invoice_number . '. تم تعليق مبلغ ' . number_format((float) $invoice->amount, 2) . ' ر.س كمبلغ معلق لحين إدخال مقدم الخدمة لرمز التحقق من الحضور.');
        }

        return back()->with('success', 'تم تأكيد سداد الفاتورة رقم ' . $invoice->invoice_number . ' وإضافة مبلغ ' . number_format((float) $invoice->amount, 2) . ' ر.س إلى محفظة ' . $invoice->provider->business_name . '.');
    }

    /**
     * Admin resends a fresh confidential 6-digit attendance verification code directly to customer's WhatsApp.
     */
    public function resendAttendanceCode(Request $request, ProviderInvoice $invoice)
    {
        if ($invoice->attendance_verified_at !== null) {
            return back()->with('error', 'تم التحقق من حضور مقدم الخدمة لهذه الفاتورة بالفعل.');
        }

        if ($request->filled('customer_phone')) {
            $validated = $request->validate([
                'customer_phone' => [
                    'required',
                    'string',
                    'min:9',
                    'max:25',
                    function (string $attribute, mixed $value, \Closure $fail): void {
                        if (! ServiceProvider::isValidSaudiPhone((string) $value)) {
                            $fail('يرجى إدخال رقم جوال سعودي صحيح (يبدأ بـ 05 ويتكون من 10 أرقام، مثال: 05xxxxxxxx).');
                        }
                    },
                ],
            ]);
            $invoice->update([
                'customer_phone' => ServiceProvider::normalizePhone((string) $validated['customer_phone']),
            ]);
        }

        $res = $this->attendanceService->issueAndSendCode($invoice, 'admin_resend', (int) Auth::id());

        if ($res['success']) {
            return back()->with('success', 'تم إصدار رمز تحقق جديد وإرساله مباشرةً عبر واتساب إلى رقم العميل (' . $invoice->customer_phone . ') بنجاح.');
        }

        return back()->with('error', 'تم توليد رمز جديد لكن فشل الإرسال عبر بوابة الواتساب: ' . ($res['error'] ?? 'خطأ غير معروف'));
    }

    /**
     * Admin support override: confirm attendance directly and release any held balance into provider wallet.
     */
    public function confirmAttendance(ProviderInvoice $invoice)
    {
        if ($invoice->isAttendanceVerified() && (! $invoice->isPaid() || $invoice->isWalletCredited())) {
            return back()->with('success', 'تم تأكيد الحضور لهذه الفاتورة مسبقاً.');
        }

        $res = $this->attendanceService->confirmByAdmin($invoice, (int) Auth::id());

        if ($res['released_to_wallet']) {
            return back()->with('success', 'تم تأكيد الحضور إدارياً وفك تعليق مبلغ ' . number_format((float) $invoice->amount, 2) . ' ر.س وإضافته إلى محفظة ' . $invoice->provider->business_name . '.');
        }

        return back()->with('success', 'تم تأكيد الحضور إدارياً للفاتورة رقم ' . $invoice->invoice_number . '. سيُضاف المبلغ للمحفظة فور تأكيد سداد العميل.');
    }

    /**
     * Wallets & End-of-Day Settlements center.
     */
    public function wallets()
    {
        $providersWithBalance = ServiceProvider::where('wallet_balance', '>', 0)
            ->orderByDesc('wallet_balance')
            ->paginate(20, ['*'], 'balances_page');

        $totals = ServiceProvider::query()->selectRaw('
            COALESCE(SUM(wallet_balance), 0) as total_owed,
            COALESCE(SUM(total_settled), 0) as total_settled,
            COALESCE(SUM(total_earned), 0) as total_earned
        ')->first();

        $overdueHeldHours = WhatsAppConfigService::overdueHeldHours();

        $heldAgg = ProviderInvoice::heldBalance()->selectRaw('
            COALESCE(SUM(amount), 0) as total_held,
            COUNT(*) as held_count
        ')->first();

        $overdueAgg = ProviderInvoice::overdueHeldBalance($overdueHeldHours)->selectRaw('
            COALESCE(SUM(amount), 0) as overdue_held,
            COUNT(*) as overdue_count
        ')->first();

        $totalOwed         = (float) ($totals->total_owed ?? 0);
        $totalSettled      = (float) ($totals->total_settled ?? 0);
        $totalEarned       = (float) ($totals->total_earned ?? 0);
        $totalHeld         = (float) ($heldAgg->total_held ?? 0);
        $heldInvoicesCount = (int) ($heldAgg->held_count ?? 0);
        $overdueHeldTotal  = (float) ($overdueAgg->overdue_held ?? 0);
        $overdueHeldCount  = (int) ($overdueAgg->overdue_count ?? 0);

        $heldInvoices = ProviderInvoice::with('provider:id,name,business_name')
            ->heldBalance()
            ->orderByRaw('COALESCE(paid_at, updated_at) ASC')
            ->take(25)
            ->get();

        $transactions = ProviderWalletTransaction::with(['provider:id,name,business_name', 'invoice:id,invoice_number', 'admin:id,name'])
            ->latest()
            ->paginate(20);

        return view('admin.providers.wallets', compact(
            'providersWithBalance',
            'totalOwed',
            'totalSettled',
            'totalEarned',
            'totalHeld',
            'heldInvoicesCount',
            'overdueHeldTotal',
            'overdueHeldCount',
            'overdueHeldHours',
            'heldInvoices',
            'transactions'
        ));
    }

    /**
     * Automated Direct WhatsApp Settings & Sandbox Outbox for Attendance Verification Codes.
     */
    public function whatsappSettings()
    {
        $wa = WhatsAppConfigService::getSettingsForView();
        $defaultTemplate = WhatsAppConfigService::defaultTemplate();
        $logs = Schema::hasTable('whatsapp_message_logs')
            ? WhatsAppMessageLog::with(['invoice:id,invoice_number,customer_name', 'provider:id,business_name', 'admin:id,name'])
                ->latest()
                ->paginate(20)
            : collect();

        return view('admin.providers.whatsapp-settings', compact('wa', 'defaultTemplate', 'logs'));
    }

    public function saveWhatsappSettings(Request $request)
    {
        $validated = $request->validate([
            'message_template'     => ['nullable', 'string', 'max:1500'],
            'local_bridge_url'     => ['required', 'url', 'max:300'],
            'local_bridge_secret'  => ['nullable', 'string', 'max:300'],
            'alert_email'          => ['nullable', 'email', 'max:180'],
            'overdue_held_hours'   => ['nullable', 'integer', 'min:1', 'max:720'],
        ], [
            'local_bridge_url.required' => 'يرجى إدخال عنوان بوابة الواتساب المدمجة (مثال: http://127.0.0.1:3001).',
            'local_bridge_url.url'      => 'عنوان بوابة الواتساب غير صالح.',
            'alert_email.email'         => 'يرجى إدخال بريد إلكتروني صحيح لتنبيهات الإدارة.',
            'overdue_held_hours.min'    => 'مدة تنبيه المبالغ المعلقة المتأخرة يجب أن لا تقل عن ساعة واحدة.',
        ]);

        WhatsAppConfigService::saveSettings($validated);
        $this->healthMonitor->clearAlertCache();
        \Illuminate\Support\Facades\Cache::forget('admin.providers.dashboard_metrics');

        return back()->with('success', 'تم حفظ إعدادات بوابة الواتساب والتنبيهات بنجاح.');
    }

    public function whatsappBridgeStatus()
    {
        $status = $this->whatsAppService->getLocalBridgeStatus();
        $this->healthMonitor->recordGatewayHealth($status, alertIfDisconnected: false);

        return response()->json($status);
    }

    public function whatsappBridgeConnect(Request $request)
    {
        $res = $this->whatsAppService->connectLocalBridge();
        $this->healthMonitor->recordGatewayHealth($res, alertIfDisconnected: false);

        if ($request->expectsJson()) {
            return response()->json($res);
        }

        return back()->with(
            ! empty($res['online']) ? 'success' : 'error',
            ! empty($res['online'])
                ? 'تم تشغيل الاتصال ببوابة الواتساب المدمجة — امسح رمز QR الظاهر أدناه.'
                : ($res['last_error'] ?? 'خدمة بوابة الواتساب غير مشغّلة حالياً.')
        );
    }

    public function whatsappBridgeLogout(Request $request)
    {
        $res = $this->whatsAppService->logoutLocalBridge();
        if (! empty($res['ok'])) {
            $this->healthMonitor->recordGatewayHealth([
                'online'     => true,
                'state'      => 'disconnected',
                'last_error' => 'تم فصل رقم واتساب الإدارة يدوياً.',
            ], alertIfDisconnected: false);
        }

        if ($request->expectsJson()) {
            return response()->json($res);
        }

        return back()->with(
            ! empty($res['ok']) ? 'success' : 'error',
            ! empty($res['ok'])
                ? 'تم فصل رقم واتساب الإدارة بنجاح. يمكنك الآن مسح QR جديد لربط رقم آخر.'
                : ($res['error'] ?? 'تعذر فصل رقم الواتساب.')
        );
    }

    public function testWhatsappSettings(Request $request)
    {
        $validated = $request->validate([
            'test_phone' => ['required', 'string', 'min:9', 'max:25'],
        ], [
            'test_phone.required' => 'يرجى إدخال رقم واتساب لإرسال رسالة الاختبار إليه.',
        ]);

        $res = $this->whatsAppService->sendTestMessage((string) $validated['test_phone']);
        $this->attendanceService->logAdminTest($res, (int) Auth::id());
        $this->healthMonitor->recordSendOutcome($res);

        if ($res['success']) {
            return back()->with('success', 'تم إرسال رسالة الاختبار عبر الواتساب بنجاح إلى: ' . $res['recipient_phone']);
        }

        return back()->with('error', 'فشل إرسال رسالة الواتساب: ' . ($res['error'] ?? 'خطأ غير معروف'));
    }

    /**
     * SMTP & OTP Mail Settings for Service Providers password recovery.
     */
    public function mailSettings()
    {
        $mail = MailConfigService::getSettingsForView();
        return view('admin.providers.mail-settings', compact('mail'));
    }

    public function saveMailSettings(Request $request)
    {
        $validated = $request->validate([
            'smtp_enabled' =>['nullable', 'boolean'],
            'smtp_host' =>['nullable', 'required_if:smtp_enabled,1', 'string', 'max:200'],
            'smtp_port' =>['nullable', 'required_if:smtp_enabled,1', 'integer', 'min:1', 'max:65535'],
            'smtp_encryption' =>['nullable', 'string', 'in:tls,ssl,none'],
            'smtp_username' =>['nullable', 'string', 'max:200'],
            'smtp_password' =>['nullable', 'string', 'max:300'],
            'smtp_from_address' =>['nullable', 'required_if:smtp_enabled,1', 'email', 'max:200'],
            'smtp_from_name' =>['nullable', 'string', 'max:150'],
        ], [
            'smtp_host.required_if' =>'يرجى إدخال عنوان خادم SMTP عند التفعيل.',
            'smtp_port.required_if' =>'يرجى إدخال المنفذ (Port) عند التفعيل.',
            'smtp_from_address.required_if' =>'يرجى إدخال بريد المرسل عند التفعيل.',
        ]);

        MailConfigService::saveSettings([
            'smtp_enabled' =>$request->boolean('smtp_enabled'),
            'smtp_host' =>$validated['smtp_host'] ?? '',
            'smtp_port' =>$validated['smtp_port'] ?? 587,
            'smtp_encryption' =>$validated['smtp_encryption'] ?? 'tls',
            'smtp_username' =>$validated['smtp_username'] ?? '',
            'smtp_password' =>$validated['smtp_password'] ?? '',
            'smtp_from_address' =>$validated['smtp_from_address'] ?? '',
            'smtp_from_name' =>$validated['smtp_from_name'] ?? 'بوابة مقدمي الخدمات',
        ]);

        return back()->with('success', 'تم حفظ إعدادات البريد الإلكتروني (SMTP) لرموز OTP بنجاح.');
    }

    public function testMailSettings(Request $request)
    {
        $validated = $request->validate([
            'test_email' =>['required', 'email', 'max:200'],
        ], [
            'test_email.required' =>'يرجى إدخال البريد الإلكتروني لإرسال رسالة الاختبار إليه.',
        ]);

        try {
            MailConfigService::apply();
            Mail::raw(
                "رسالة اختبار من بوابة مقدمي الخدمات — إعدادات البريد (SMTP) لرموز التحقق OTP تعمل بنجاح! (" . now()->format('Y-m-d H:i') . ")",
                function ($msg) use ($validated) {
                    $msg->to($validated['test_email'])
                        ->subject('اختبار إرسال البريد ورموز OTP — بوابة مقدمي الخدمات');
                }
            );
            return back()->with('success', 'تم إرسال رسالة الاختبار بنجاح إلى: ' . $validated['test_email']);
        } catch (\Throwable $e) {
            return back()->with('error', 'فشل إرسال رسالة الاختبار: ' . $e->getMessage());
        }
    }
}
