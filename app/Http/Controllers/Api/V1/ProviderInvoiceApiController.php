<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ProviderInvoice;
use App\Models\ServiceProvider;
use App\Services\MobilePushNotificationService;
use App\Services\ProviderAttendanceService;
use App\Services\ProviderDocumentService;
use App\Services\ProviderPaymentService;
use App\Support\MobileApiPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ProviderInvoiceApiController extends Controller
{
    public function __construct(
        private ProviderPaymentService $paymentService,
        private MobilePushNotificationService $pushService,
        private ProviderAttendanceService $attendanceService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        /** @var ServiceProvider $provider */
        $provider = Auth::guard('provider')->user();

        $query = $provider->invoices()->latest();

        if ($request->filled('search')) {
            $s = trim((string) $request->query('search'));
            $query->where(function ($q) use ($s) {
                $q->where('invoice_number', 'like', "%{$s}%")
                    ->orWhere('customer_name', 'like', "%{$s}%")
                    ->orWhere('customer_phone', 'like', "%{$s}%")
                    ->orWhere('title', 'like', "%{$s}%");
            });
        }

        if ($request->filled('status')) {
            if ($request->query('status') === 'held') {
                $query->heldBalance();
            } elseif (in_array($request->query('status'), ['pending', 'paid', 'failed', 'cancelled'], true)) {
                $query->where('status', $request->query('status'));
            }
        }

        $perPage = min(50, max(5, (int) $request->query('per_page', 15)));
        $paginator = $query->paginate($perPage);

        return response()->json([
            'data' => $paginator->getCollection()
                ->map(fn ($inv) => MobileApiPresenter::providerInvoice($inv))
                ->values(),
            'meta' => [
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

        // Defense-in-depth dual gate check
        if (! $provider->canOperate()) {
            return response()->json([
                'message' => 'لا يمكن إصدار فواتير جديدة قبل اعتماد الإدارة وتفعيل الاشتراك الشهري.',
                'code'    => 'CANNOT_OPERATE',
            ], 403);
        }

        // Allow service_details as JSON string in multipart uploads OR array in JSON requests
        if (is_string($request->input('service_details'))) {
            $decoded = json_decode($request->input('service_details'), true);
            if (is_array($decoded)) {
                $request->merge(['service_details' => $decoded]);
            }
        }

        $validated = $request->validate([
            'customer_name'        => ['required', 'string', 'max:180'],
            'customer_phone'       => [
                'required',
                'string',
                'min:9',
                'max:25',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! ServiceProvider::isValidSaudiPhone((string) $value)) {
                        $fail('يرجى إدخال رقم جوال سعودي صحيح للعميل (يبدأ بـ 05 ويتكون من 10 أرقام، مثال: 05xxxxxxxx).');
                    }
                },
            ],
            'customer_email'       => ['nullable', 'email', 'max:180'],
            'customer_national_id' => ['nullable', 'string', 'max:30'],
            'title'                => ['required', 'string', 'max:200'],
            'description'          => ['nullable', 'string', 'max:2000'],
            'amount'               => ['required', 'numeric', 'min:1', 'max:500000'],
            'agreed_amount'        => ['nullable', 'numeric', 'min:1', 'max:500000'],
            'deposit_amount'       => ['nullable', 'numeric', 'min:0', 'max:500000'],
            'paid_previously'      => ['nullable', 'numeric', 'min:0', 'max:500000'],
            'payment_method'       => ['nullable', 'string', 'in:all,standard,apple_pay,tabby,tamara,cash'],
            'payment_type'         => ['nullable', 'string', 'in:full,partial'],
            'notes'                => ['nullable', 'string', 'max:1000'],
            'quote_attachment'     => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
            'service_details'      => ['nullable', 'array'],
            'service_details.*'    => ['nullable', 'string', 'max:500'],
        ], [
            'customer_name.required'  => 'يرجى إدخال اسم العميل / المستأجر.',
            'customer_phone.required' => 'يرجى إدخال رقم الجوال.',
            'title.required'          => 'يرجى إدخال عنوان الخدمة أو الباقة المطلوبة.',
            'amount.required'         => 'يرجى إدخال المبلغ المطلوب دفعه الآن.',
            'amount.min'              => 'المبلغ المطلوب دفعه يجب أن لا يقل عن 1 ريال.',
        ]);

        $amount         = round((float) $validated['amount'], 2);
        $agreedAmount   = isset($validated['agreed_amount']) && $validated['agreed_amount'] !== null
            ? round((float) $validated['agreed_amount'], 2)
            : $amount;
        $depositAmount  = round((float) ($validated['deposit_amount'] ?? 0), 2);
        $paidPreviously = round((float) ($validated['paid_previously'] ?? 0), 2);
        $remainingAmt   = max(0.0, round(($agreedAmount + $depositAmount) - $paidPreviously, 2));

        $details = collect($validated['service_details'] ?? [])
            ->map(fn ($v) => is_string($v) ? trim($v) : $v)
            ->filter(fn ($v) => $v !== null && $v !== '')
            ->all();

        if ($provider->service_type === 'other' && empty($details['custom_service_type']) && $provider->custom_service_name) {
            $details['custom_service_type'] = $provider->custom_service_name;
        }
        if (empty($details['responsible_name'])) {
            $details['responsible_name'] = $provider->name;
        }

        $paymentType = $validated['payment_type'] ?? ($remainingAmt > $amount ? 'partial' : 'full');

        $invoice = ProviderInvoice::create([
            'service_provider_id'    => $provider->id,
            'service_type'           => $provider->service_type,
            'customer_name'          => trim($validated['customer_name']),
            'customer_phone'         => ServiceProvider::normalizePhone($validated['customer_phone']),
            'customer_email'         => $validated['customer_email'] ?? null,
            'customer_national_id'   => ! empty($validated['customer_national_id']) ? trim((string) $validated['customer_national_id']) : null,
            'title'                  => trim($validated['title']),
            'description'            => $validated['description'] ?? null,
            'service_details'        => $details,
            'amount'                 => $amount,
            'agreed_amount'          => $agreedAmount,
            'deposit_amount'         => $depositAmount,
            'paid_previously'        => $paidPreviously,
            'remaining_amount'       => $remainingAmt,
            'gateway_fee_percentage' => 0.00,
            'gateway_fee_amount'     => 0.00,
            'total_payable'          => $amount,
            'payment_method'         => $validated['payment_method'] ?? 'all',
            'payment_type'           => $paymentType,
            'status'                 => 'pending',
            'notes'                  => $validated['notes'] ?? null,
        ]);

        if ($request->hasFile('quote_attachment')) {
            $path = ProviderDocumentService::store(
                $request->file('quote_attachment'),
                "provider-invoice-attachments/{$provider->id}",
                'quote_' . $invoice->id
            );
            $invoice->update(['quote_attachment_path' => $path]);
        }

        // Automatically generate and send confidential attendance verification code directly to customer's WhatsApp
        $this->attendanceService->issueAndSendCode($invoice, 'system_auto');

        return response()->json([
            'message' => 'تم إنشاء الفاتورة رقم ' . $invoice->invoice_number . ' بنجاح وإرسال رمز التحقق من الحضور تلقائياً إلى واتساب العميل. شارك رابط الدفع مع العميل الآن.',
            'invoice' => MobileApiPresenter::providerInvoice($invoice->fresh('provider'), true),
        ], 201);
    }

    public function show(ProviderInvoice $invoice): JsonResponse
    {
        /** @var ServiceProvider $provider */
        $provider = Auth::guard('provider')->user();
        if ((int) $invoice->service_provider_id !== (int) $provider->id) {
            return response()->json(['message' => 'غير مصرح بالوصول لهذه الفاتورة.'], 403);
        }

        $invoice->load('provider', 'walletTransaction');

        return response()->json([
            'invoice'            => MobileApiPresenter::providerInvoice($invoice, true),
            'wallet_transaction' => $invoice->walletTransaction
                ? MobileApiPresenter::walletTransaction($invoice->walletTransaction)
                : null,
        ]);
    }

    public function downloadAttachment(Request $request, ProviderInvoice $invoice)
    {
        /** @var ServiceProvider $provider */
        $provider = Auth::guard('provider')->user();
        if ((int) $invoice->service_provider_id !== (int) $provider->id) {
            return response()->json(['message' => 'غير مصرح بالوصول لهذا المرفق.'], 403);
        }

        if (! $invoice->quote_attachment_path) {
            return response()->json(['message' => 'لا يوجد مرفق لهذه الفاتورة.'], 404);
        }

        return ProviderDocumentService::streamResponse(
            $invoice->quote_attachment_path,
            $request,
            "invoice_{$invoice->invoice_number}_attachment"
        );
    }

    public function verifyAttendance(Request $request, ProviderInvoice $invoice): JsonResponse
    {
        /** @var ServiceProvider $provider */
        $provider = Auth::guard('provider')->user();
        if ((int) $invoice->service_provider_id !== (int) $provider->id) {
            return response()->json(['message' => 'غير مصرح بالوصول لهذه الفاتورة.'], 403);
        }

        $validated = $request->validate([
            'verification_code' => ['required', 'string', 'max:20'],
        ], [
            'verification_code.required' => 'يرجى إدخال رمز التحقق المرسل لواتساب العميل.',
        ]);

        $res = $this->attendanceService->verifyCode($invoice, (string) $validated['verification_code']);

        return response()->json([
            'verified'           => $res['ok'],
            'code'               => $res['code_key'],
            'released_to_wallet' => $res['released_to_wallet'],
            'message'            => $res['message'],
            'invoice'            => MobileApiPresenter::providerInvoice($res['invoice']->load('provider'), true),
        ], $res['status']);
    }

    public function checkStatus(ProviderInvoice $invoice): JsonResponse
    {
        /** @var ServiceProvider $provider */
        $provider = Auth::guard('provider')->user();
        if ((int) $invoice->service_provider_id !== (int) $provider->id) {
            return response()->json(['message' => 'غير مصرح بالوصول لهذه الفاتورة.'], 403);
        }

        if ($invoice->isPaid()) {
            return response()->json([
                'paid'    => true,
                'status'  => 'paid',
                'message' => $invoice->isAmountHeld()
                    ? 'الفاتورة مدفوعة ومؤكدة، والمبلغ محفوظ حالياً كمبلغ معلق لحين إدخال رمز التحقق من الحضور.'
                    : 'الفاتورة مدفوعة ومؤكدة ومضافة إلى رصيد محفظتك بالفعل.',
                'invoice' => MobileApiPresenter::providerInvoice($invoice->fresh('provider'), true),
            ]);
        }

        if ($invoice->payment_method === 'tamara' && $invoice->tamara_order_id) {
            $res = $this->paymentService->verifyTamaraOrder($invoice);
            if (! empty($res['paid'])) {
                $updated = $this->paymentService->markPaidAndCreditWallet($invoice, 'tamara', null, [
                    'tamara_status' => $res['status'] ?? 'authorised',
                ]);
                $this->pushService->notifyInvoicePaid($updated);

                return response()->json([
                    'paid'    => true,
                    'status'  => 'paid',
                    'message' => $updated->isAmountHeld()
                        ? 'تم التحقق من الدفع عبر تمارا بمبلغ ' . number_format((float) $invoice->amount, 2) . ' ر.س! المبلغ معلق حالياً لحين إدخال رمز التحقق من الحضور.'
                        : 'تم التحقق من الدفع عبر تمارا! تمت إضافة ' . number_format((float) $invoice->amount, 2) . ' ر.س إلى محفظتك.',
                    'invoice' => MobileApiPresenter::providerInvoice($updated->load('provider'), true),
                ]);
            }
            if (! empty($res['failed'])) {
                $invoice->update(['status' => 'failed', 'tamara_status' => $res['status'] ?? 'declined']);

                return response()->json([
                    'paid'    => false,
                    'status'  => 'failed',
                    'message' => 'فشلت محاولة الدفع لدى تمارا. يمكن للعميل المحاولة مرة أخرى عبر نفس الرابط.',
                    'invoice' => MobileApiPresenter::providerInvoice($invoice->fresh('provider'), true),
                ]);
            }

            return response()->json([
                'paid'    => false,
                'status'  => 'pending',
                'message' => 'الطلب لا يزال قيد الانتظار لدى تمارا.',
                'invoice' => MobileApiPresenter::providerInvoice($invoice->fresh('provider'), true),
            ]);
        }

        if ($invoice->telr_order_ref) {
            $res = $this->paymentService->checkTelrOrder($invoice->telr_order_ref);
            if ($res['success'] && ($res['code'] ?? 0) === 3) {
                $updated = $this->paymentService->markPaidAndCreditWallet($invoice);
                $this->pushService->notifyInvoicePaid($updated);

                return response()->json([
                    'paid'    => true,
                    'status'  => 'paid',
                    'message' => $updated->isAmountHeld()
                        ? 'تم تأكيد الدفع بمبلغ ' . number_format((float) $invoice->amount, 2) . ' ر.س! المبلغ معلق حالياً لحين إدخال رمز التحقق من الحضور.'
                        : 'تم التحقق من الدفع بنجاح! تمت إضافة ' . number_format((float) $invoice->amount, 2) . ' ر.س إلى محفظتك.',
                    'invoice' => MobileApiPresenter::providerInvoice($updated->load('provider'), true),
                ]);
            }
            if ($res['success'] && in_array($res['code'] ?? 0, [-1, -2], true)) {
                $invoice->update(['status' => 'failed']);

                return response()->json([
                    'paid'    => false,
                    'status'  => 'failed',
                    'message' => 'لم تكتمل عملية الدفع (' . ($res['message'] ?? 'مرفوضة') . ').',
                    'invoice' => MobileApiPresenter::providerInvoice($invoice->fresh('provider'), true),
                ]);
            }

            return response()->json([
                'paid'    => false,
                'status'  => 'pending',
                'message' => 'عملية الدفع لا تزال بانتظار إتمام العميل.',
                'invoice' => MobileApiPresenter::providerInvoice($invoice->fresh('provider'), true),
            ]);
        }

        return response()->json([
            'paid'    => false,
            'status'  => $invoice->status,
            'message' => 'لم يبدأ العميل جلسة دفع إلكتروني لهذه الفاتورة بعد.',
            'invoice' => MobileApiPresenter::providerInvoice($invoice->fresh('provider'), true),
        ]);
    }
}
