<?php

namespace App\Http\Middleware;

use App\Models\ServiceProvider;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureMobileProviderCanOperate
{
    public function handle(Request $request, Closure $next)
    {
        /** @var ServiceProvider|null $provider */
        $provider = Auth::guard('provider')->user();

        if (! $provider) {
            return response()->json(['message' => 'غير مصرح بالوصول.', 'code' => 'UNAUTHENTICATED'], 401);
        }

        if (! $provider->isAccountApproved()) {
            if ($provider->isAccountRejected()) {
                $message = 'تم رفض اعتماد حسابك من قبل الإدارة.'
                    . ($provider->rejection_reason ? ' السبب: ' . $provider->rejection_reason : '');
                $code = 'ACCOUNT_REJECTED';
            } elseif ($provider->hasActiveSubscription()) {
                $message = 'اشتراكك مفعّل بنجاح، ولكن حسابك لا يزال بانتظار اعتماد وتفعيل الإدارة بعد مراجعة الوثائق.';
                $code = 'ACCOUNT_PENDING_APPROVAL';
            } else {
                $message = 'حسابك بانتظار اعتماد وتفعيل الإدارة بعد مراجعة الوثائق. فور الاعتماد سيبدأ شهرك الأول مجاناً تلقائياً.';
                $code = 'ACCOUNT_PENDING_APPROVAL';
            }

            return response()->json(['message' => $message, 'code' => $code], 403);
        }

        if (! $provider->hasActiveSubscription()) {
            $status = $provider->effectiveSubscriptionStatus();
            if ($provider->isFreeTrialExpired()) {
                $message = 'انتهت فترتك التجريبية المجانية (الشهر الأول). يرجى الاشتراك في إحدى الباقات لمتابعة إصدار الفواتير والعقود.';
            } else {
                $message = match ($status) {
                    'expired'   => 'انتهت مدة اشتراكك الشهري. يرجى تجديد الاشتراك لفتح إصدار الفواتير والعقود.',
                    'suspended' => 'تم إيقاف اشتراكك مؤقتاً من قبل الإدارة.',
                    default     => 'يجب تفعيل الاشتراك الشهري أولاً لتتمكن من إصدار الفواتير أو العقود.',
                };
            }

            return response()->json(['message' => $message, 'code' => 'SUBSCRIPTION_REQUIRED'], 403);
        }

        return $next($request);
    }
}
