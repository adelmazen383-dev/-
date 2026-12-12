<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ProviderSubscriptionOrder;
use App\Models\ServiceProvider;
use App\Services\ProviderDocumentService;
use App\Services\ProviderSubscriptionConfigService;
use App\Services\ProviderSubscriptionPaymentService;
use App\Support\MobileApiPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ProviderDashboardController extends Controller
{
    public function __construct(
        private ProviderSubscriptionPaymentService $subPaymentService
    ) {
    }

    public function dashboard(): JsonResponse
    {
        /** @var ServiceProvider $provider */
        $provider = Auth::guard('provider')->user();

        $agg = $provider->invoices()->selectRaw("
            COUNT(*) as total,
            SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) as paid,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
            COALESCE(SUM(CASE WHEN status = 'paid' AND attendance_verification_required = 1 AND wallet_credited_at IS NULL THEN amount ELSE 0 END), 0) as held_balance,
            SUM(CASE WHEN status = 'paid' AND attendance_verification_required = 1 AND wallet_credited_at IS NULL THEN 1 ELSE 0 END) as held_count
        ")->first();

        $recentInvoices = $provider->invoices()->latest()->take(6)->get()
            ->map(fn ($inv) => MobileApiPresenter::providerInvoice($inv))
            ->values();

        $recentTx = $provider->walletTransactions()->with('invoice:id,invoice_number')->latest()->take(5)->get()
            ->map(fn ($tx) => MobileApiPresenter::walletTransaction($tx))
            ->values();

        $reminders48h = $provider->upcomingRemindersWithin48Hours()
            ->map(fn ($appt) => MobileApiPresenter::appointment($appt))
            ->values();

        $pendingApprovalOrder = $provider->subscriptionOrders()
            ->where('status', ProviderSubscriptionOrder::STATUS_PAID_PENDING_APPROVAL)
            ->latest()
            ->first();

        return response()->json([
            'provider'               => MobileApiPresenter::provider($provider),
            'metrics'                => [
                'wallet_balance'   => round((float) $provider->wallet_balance, 2),
                'held_balance'     => round((float) ($agg->held_balance ?? 0), 2),
                'held_invoices'    => (int) ($agg->held_count ?? 0),
                'total_earned'     => round((float) $provider->total_earned, 2),
                'total_settled'    => round((float) $provider->total_settled, 2),
                'total_invoices'   => (int) ($agg->total ?? 0),
                'paid_invoices'    => (int) ($agg->paid ?? 0),
                'pending_invoices' => (int) ($agg->pending ?? 0),
            ],
            'reminders_48h'          => $reminders48h,
            'recent_invoices'        => $recentInvoices,
            'recent_transactions'    => $recentTx,
            'pending_approval_order' => $pendingApprovalOrder ? MobileApiPresenter::subscriptionOrder($pendingApprovalOrder) : null,
            'whatsapp_subscribe_url' => ProviderSubscriptionConfigService::buildSubscribeWhatsAppUrl($provider),
        ]);
    }

    public function wallet(Request $request): JsonResponse
    {
        /** @var ServiceProvider $provider */
        $provider = Auth::guard('provider')->user();

        $perPage = min(50, max(5, (int) $request->query('per_page', 20)));
        $paginator = $provider->walletTransactions()
            ->with('invoice:id,invoice_number')
            ->latest()
            ->paginate($perPage);

        $heldBalance  = $provider->heldBalance();
        $heldInvoices = $provider->invoices()
            ->heldBalance()
            ->latest('paid_at')
            ->get()
            ->map(fn ($inv) => MobileApiPresenter::providerInvoice($inv))
            ->values();

        return response()->json([
            'summary' => [
                'wallet_balance'    => round((float) $provider->wallet_balance, 2),
                'held_balance'      => $heldBalance,
                'held_invoices_count' => $heldInvoices->count(),
                'total_earned'      => round((float) $provider->total_earned, 2),
                'total_settled'     => round((float) $provider->total_settled, 2),
                'bank_name'         => $provider->bank_name,
                'bank_account_name' => $provider->bank_account_name,
                'iban'              => $provider->iban,
            ],
            'held_invoices' => $heldInvoices,
            'transactions' => $paginator->getCollection()
                ->map(fn ($tx) => MobileApiPresenter::walletTransaction($tx))
                ->values(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page'    => $paginator->lastPage(),
                'per_page'     => $paginator->perPage(),
                'total'        => $paginator->total(),
            ],
        ]);
    }

    public function subscription(): JsonResponse
    {
        /** @var ServiceProvider $provider */
        $provider      = Auth::guard('provider')->user();
        $subConfig     = ProviderSubscriptionConfigService::getConfig();
        $subscriptions = $provider->subscriptions()->latest()->take(15)->get()
            ->map(fn ($s) => MobileApiPresenter::subscriptionRecord($s))
            ->values();
        $orders = $provider->subscriptionOrders()->latest()->take(15)->get()
            ->map(fn ($o) => MobileApiPresenter::subscriptionOrder($o))
            ->values();

        $enabledPlans = array_values(array_filter(
            $subConfig['plans'],
            fn ($p) => ! empty($p['enabled']) && (float) ($p['price'] ?? 0) > 0
        ));

        return response()->json([
            'provider'           => MobileApiPresenter::provider($provider),
            'plans'              => $enabledPlans,
            'features'           => $subConfig['features_list'],
            'contact_note'       => $subConfig['contact_note'],
            'web_portal_url'     => route('provider.subscription'),
            'telr_ready'         => $this->subPaymentService->isTelrConfigured(),
            'tamara_ready'       => $this->subPaymentService->isTamaraConfigured(),
            'orders'             => $orders,
            'subscriptions'      => $subscriptions,
        ]);
    }

    /**
     * Server-priced subscription checkout (for web / enterprise APK distribution).
     * Store builds (App Store / Google Play) keep this feature flag disabled client-side to obey 3.1.1.
     */
    public function subscriptionCheckout(Request $request): JsonResponse
    {
        /** @var ServiceProvider $provider */
        $provider = Auth::guard('provider')->user();

        $validated = $request->validate([
            'duration_months' => ['required', 'integer', 'in:1,3,6,12'],
            'method'          => ['nullable', 'string', 'in:telr,tamara'],
        ]);

        $result = $this->subPaymentService->startCheckout(
            $provider,
            (int) $validated['duration_months'],
            (string) ($validated['method'] ?? 'telr')
        );

        if (! $result['success']) {
            return response()->json(['message' => $result['error']], 422);
        }

        return response()->json([
            'checkout_url' => $result['url'],
            'order'        => MobileApiPresenter::subscriptionOrder($result['order']),
        ]);
    }

    public function checkSubscriptionOrderStatus(ProviderSubscriptionOrder $order): JsonResponse
    {
        /** @var ServiceProvider $provider */
        $provider = Auth::guard('provider')->user();

        if ((int) $order->service_provider_id !== (int) $provider->id) {
            return response()->json(['message' => 'غير مصرح بالوصول لهذا الطلب.'], 403);
        }

        $res = $this->subPaymentService->verifyAndMarkPaid($order);
        $provider->refresh();

        if (! empty($res['paid'])) {
            $msg = $provider->isAccountApproved()
                ? 'تم سداد وتفعيل اشتراكك بنجاح! يمكنك الآن إصدار الفواتير والعقود فوراً.'
                : 'تم سداد وتفعيل اشتراكك بنجاح! حسابك الآن بانتظار اعتماد الإدارة بعد مراجعة الوثائق.';

            return response()->json([
                'paid'     => true,
                'message'  => $msg,
                'order'    => MobileApiPresenter::subscriptionOrder($order->fresh()),
                'provider' => MobileApiPresenter::provider($provider),
            ]);
        }

        return response()->json([
            'paid'     => false,
            'message'  => $res['error'] ?? 'لم يتم تأكيد الدفع بعد.',
            'order'    => MobileApiPresenter::subscriptionOrder($order->fresh()),
            'provider' => MobileApiPresenter::provider($provider),
        ]);
    }

    public function profile(): JsonResponse
    {
        /** @var ServiceProvider $provider */
        $provider = Auth::guard('provider')->user();

        return response()->json([
            'provider'          => MobileApiPresenter::provider($provider),
            'subscriptions'     => $provider->subscriptions()->latest()->take(10)->get()
                ->map(fn ($s) => MobileApiPresenter::subscriptionRecord($s))
                ->values(),
            'whatsapp_edit_url' => ProviderSubscriptionConfigService::buildEditRequestWhatsAppUrl($provider),
            'read_only_notice'  => 'هذه البيانات موثّقة ومقفلة لحماية حسابك ولا يمكن تعديلها إلا عبر التواصل مع الإدارة.',
        ]);
    }

    public function downloadDocument(Request $request, string $docKey)
    {
        /** @var ServiceProvider $provider */
        $provider = Auth::guard('provider')->user();
        $path = $provider->documentPathForKey($docKey);

        if (! $path) {
            return response()->json(['message' => 'المستند غير موجود.'], 404);
        }

        return ProviderDocumentService::streamResponse($path, $request, "provider_{$provider->id}_{$docKey}");
    }
}
