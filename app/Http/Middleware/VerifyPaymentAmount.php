<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class VerifyPaymentAmount
{
    public const MIN_AMOUNT = 1;
    public const MAX_AMOUNT = 500000;

    public function handle(Request $request, Closure $next)
    {
        if (! $request->is('*/pay', 'payment/*', '*/payment/*', 'invoices*', '*/invoices*', '*/subscription/checkout')) {
            return $next($request);
        }

        $amountFields = ['amount', 'base_amount', 'total_payable', 'agreed_amount'];

        foreach ($amountFields as $field) {
            if (! $request->has($field)) {
                continue;
            }

            $raw = $request->input($field);
            if ($raw === null || $raw === '') {
                continue;
            }

            if (! is_numeric($raw)) {
                return $this->reject($request, $field, (string) $raw);
            }

            $amount = (float) $raw;
            if (! is_finite($amount) || $amount < self::MIN_AMOUNT || $amount > self::MAX_AMOUNT) {
                return $this->reject($request, $field, (string) $amount);
            }
        }

        return $next($request);
    }

    private function reject(Request $request, string $field, string $value)
    {
        Log::channel('security')->warning('INVALID_PAYMENT_AMOUNT_DETECTED', [
            'ip'      => $request->ip(),
            'field'   => $field,
            'value'   => substr($value, 0, 60),
            'path'    => $request->path(),
            'user_id' => auth('web')->id(),
        ]);

        if ($request->wantsJson() || $request->expectsJson()) {
            return response()->json(['error' => 'مبلغ الدفع غير صالح.'], 422);
        }

        return back()->with('error', 'مبلغ الدفع غير صالح. يجب أن يكون بين ' . self::MIN_AMOUNT . ' و ' . self::MAX_AMOUNT . ' ريال.');
    }
}
