<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\Customer;
use Illuminate\Support\Facades\Cache;

class DashboardController extends Controller
{
    public function index()
    {
        if (!auth()->user()->hasRole('admin')) {
            return redirect()->route('contracts.index')->with('error', 'ليس لديك صلاحية للوصول إلى لوحة التحكم.');
        }

        // Cache dashboard stats in Redis for 5 minutes (invalidated automatically on Contract save/delete)
        $stats = Cache::remember('dashboard_stats', 300, function () {
            $contractStats = Contract::query()->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN status = 'signed' THEN 1 ELSE 0 END) as signed,
                SUM(CASE WHEN status IN ('draft','sent','viewed','signed_by_lessee') THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
                SUM(CASE WHEN status = 'signed' THEN rent_amount ELSE 0 END) as total_rent_signed,
                SUM(rent_amount) as total_rent_all,
                SUM(site_profit) as total_site_profit
            ")->first();

            return [
                'totalContracts'    => (int) ($contractStats->total ?? 0),
                'signedContracts'   => (int) ($contractStats->signed ?? 0),
                'pendingContracts'  => (int) ($contractStats->pending ?? 0),
                'rejectedContracts' => (int) ($contractStats->rejected ?? 0),
                'cancelledContracts'=> (int) ($contractStats->cancelled ?? 0),
                'totalRentSigned'   => (float) ($contractStats->total_rent_signed ?? 0),
                'totalRentAll'      => (float) ($contractStats->total_rent_all ?? 0),
                'totalSiteProfit'   => (float) ($contractStats->total_site_profit ?? 0),
                'totalCustomers'    => Customer::count(),
            ];
        });

        // Expiring contracts (within 30 days) — indexed on (status, end_date), bounded & eager-loaded
        $expiringContracts = Contract::where('status', 'signed')
            ->whereBetween('end_date', [now(), now()->addDays(30)])
            ->with('customer:id,name,phone')
            ->orderBy('end_date')
            ->take(20)
            ->get();

        // Recent contracts — eager-loaded & bounded
        $recentContracts = Contract::with('customer:id,name,phone')->latest()->take(5)->get();

        // Monthly chart data (last 6 months) — single-pass SQL aggregate (ZERO N+1 / ZERO loop queries) + Redis cached
        $monthlyData = $this->getMonthlyChartData();

        return view('dashboard', array_merge($stats, [
            'recentContracts'   => $recentContracts,
            'expiringContracts' => $expiringContracts,
            'monthlyData'       => $monthlyData,
        ]));
    }

    private function getMonthlyChartData(): array
    {
        return Cache::remember('dashboard_monthly_chart', 300, function () {
            $labels        = [];
            $selectParts   = [];
            $bindings      = [];

            for ($idx = 0, $i = 5; $i >= 0; $i--, $idx++) {
                $monthStart = now()->startOfMonth()->subMonths($i);
                $monthEnd   = $monthStart->copy()->addMonth();
                $labels[]   = $monthStart->translatedFormat('M Y');

                $selectParts[] = "SUM(CASE WHEN status = 'signed' AND signed_at >= ? AND signed_at < ? THEN 1 ELSE 0 END) as s_{$idx}";
                $bindings[]    = $monthStart->toDateTimeString();
                $bindings[]    = $monthEnd->toDateTimeString();

                $selectParts[] = "SUM(CASE WHEN created_at >= ? AND created_at < ? THEN 1 ELSE 0 END) as c_{$idx}";
                $bindings[]    = $monthStart->toDateTimeString();
                $bindings[]    = $monthEnd->toDateTimeString();
            }

            $windowStart = now()->startOfMonth()->subMonths(5)->toDateTimeString();
            $row = Contract::query()
                ->where(function ($q) use ($windowStart) {
                    $q->where('created_at', '>=', $windowStart)
                        ->orWhere('signed_at', '>=', $windowStart);
                })
                ->selectRaw(implode(', ', $selectParts), $bindings)
                ->first();

            $signed  = [];
            $created = [];
            for ($idx = 0; $idx < 6; $idx++) {
                $signed[]  = (int) ($row?->{"s_{$idx}"} ?? 0);
                $created[] = (int) ($row?->{"c_{$idx}"} ?? 0);
            }

            return [
                'labels'  => $labels,
                'signed'  => $signed,
                'created' => $created,
            ];
        });
    }
}
