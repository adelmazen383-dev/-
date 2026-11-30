<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\Customer;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    /**
     * Stream contracts CSV in memory-safe 500-row chunks (never unbounded SELECT *)
     * with CSV formula-injection neutralization.
     */
    public function contracts(Request $request): StreamedResponse
    {
        $query = Contract::with('customer:id,name,national_id')->orderByDesc('id');

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        $filename = 'contracts_' . date('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM for Arabic Excel compatibility
            fputcsv($out, ['رقم العقد', 'العميل', 'رقم الهوية', 'تاريخ البداية', 'تاريخ النهاية', 'الإيجار', 'طريقة الدفع', 'الحالة', 'تاريخ الإنشاء']);

            $query->chunk(500, function ($contracts) use ($out) {
                foreach ($contracts as $c) {
                    fputcsv($out, array_map([$this, 'safeCell'], [
                        $c->contract_number,
                        $c->customer->name ?? '—',
                        $c->customer->national_id ?? '—',
                        $c->start_date?->format('Y-m-d'),
                        $c->end_date?->format('Y-m-d'),
                        $c->rent_amount,
                        $c->payment_method instanceof \App\Enums\PaymentMethod ? $c->payment_method->label() : $c->payment_method,
                        $c->status instanceof \App\Enums\ContractStatus ? $c->status->label() : $c->status,
                        $c->created_at?->format('Y-m-d H:i'),
                    ]));
                }
            });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Stream customers CSV in memory-safe 500-row chunks.
     */
    public function customers(): StreamedResponse
    {
        $filename = 'customers_' . date('Y-m-d') . '.csv';

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['الاسم', 'رقم الهوية', 'الجوال', 'البريد', 'العنوان', 'عدد العقود', 'تاريخ التسجيل']);

            Customer::withCount('contracts')->orderByDesc('id')->chunk(500, function ($customers) use ($out) {
                foreach ($customers as $c) {
                    fputcsv($out, array_map([$this, 'safeCell'], [
                        $c->name,
                        $c->national_id,
                        $c->phone,
                        $c->email ?? '—',
                        $c->address ?? '—',
                        $c->contracts_count,
                        $c->created_at?->format('Y-m-d'),
                    ]));
                }
            });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Neutralize spreadsheet formula injection (=, +, -, @, tab, CR) on exported cells.
     */
    private function safeCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $str;
        }
        return $str;
    }
}
