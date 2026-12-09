<?php

namespace App\Http\Middleware;

use App\Models\ServiceProvider;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureMobileProviderServicedSuites
{
    public function handle(Request $request, Closure $next)
    {
        /** @var ServiceProvider|null $provider */
        $provider = Auth::guard('provider')->user();

        if (! $provider || ! $provider->isServicedSuites()) {
            return response()->json([
                'message' => 'خاصية العقود الإلكترونية متاحة حصرياً لمقدمي خدمة الأجنحة الفندقية والشقق والعقارات المخدومة.',
                'code'    => 'SERVICED_SUITES_ONLY',
            ], 403);
        }

        return $next($request);
    }
}
