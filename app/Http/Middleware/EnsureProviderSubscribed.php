<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureProviderSubscribed
{
    public function handle(Request $request, Closure $next)
    {
        $provider = Auth::guard('provider')->user();

        if (! $provider) {
            return redirect()->route('login');
        }

        // 1. Admin Account Approval Gate (STRICT — even if provider paid & activated subscription!)
        if (! $provider->isAccountApproved()) {
            if ($provider->isAccountRejected()) {
                $message = 'تم رفض اعتماد حسابك من قبل الإدارة.' . ($provider->rejection_reason ? ' السبب: ' . $provider->rejection_reason : '');
            } elseif ($provider->hasActiveSubscription()) {
                $message = 'اشتراكك مفعّل بنجاح، ولكن حسابك لا يزال بانتظار اعتماد وتفعيل الإدارة بعد مراجعة الوثائق. لا يمكنك إصدار الفواتير أو العقود قبل موافقة الإدارة على الحساب.';
            } else {
                $message = 'حسابك بانتظار اعتماد وتفعيل الإدارة بعد مراجعة الوثائق. فور اعتماد حسابك سيبدأ شهرك التجريبي المجاني تلقائياً وتُفتح لك الفواتير والعقود.';
            }

            if ($request->expectsJson()) {
                return response()->json(['error' => $message], 403);
            }

            return redirect()->route('provider.dashboard')->with('error', $message);
        }

        // 2. Active Subscription / Free Trial Gate
        if (! $provider->hasActiveSubscription()) {
            $status = $provider->effectiveSubscriptionStatus();
            if ($provider->isFreeTrialExpired()) {
                $message = 'انتهت فترتك التجريبية المجانية (الشهر الأول). يُرجى اختيار باقة والاشتراك الآن من صفحة الباقات لمتابعة إصدار الفواتير والعقود.';
            } else {
                $message = match ($status) {
                    'expired'   => 'انتهت مدة اشتراكك الشهري. يُرجى تجديد الاشتراك مباشرة من صفحة الباقات لفتح إصدار الفواتير والعقود.',
                    'suspended' => 'تم إيقاف اشتراكك مؤقتاً من قبل الإدارة.',
                    default     => 'يجب الاشتراك أولاً لتتمكن من إصدار الفواتير أو العقود. يمكنك الاشتراك مباشرة من صفحة الباقات.',
                };
            }

            if ($request->expectsJson()) {
                return response()->json(['error' => $message], 403);
            }

            return redirect()->route('provider.dashboard')->with('error', $message);
        }

        return $next($request);
    }
}
