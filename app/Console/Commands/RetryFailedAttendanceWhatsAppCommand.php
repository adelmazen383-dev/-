<?php

namespace App\Console\Commands;

use App\Models\ProviderInvoice;
use App\Services\ProviderAttendanceService;
use Illuminate\Console\Command;

class RetryFailedAttendanceWhatsAppCommand extends Command
{
    protected $signature = 'whatsapp:retry-attendance-codes {--limit=25 : Maximum due invoices to retry per run}';

    protected $description = 'Automatically retry failed attendance verification WhatsApp deliveries that are due';

    public function handle(ProviderAttendanceService $attendanceService): int
    {
        $limit = max(1, min(100, (int) $this->option('limit')));

        $dueInvoices = ProviderInvoice::pendingAutoRetry(ProviderAttendanceService::MAX_AUTO_RETRIES)
            ->orderBy('attendance_code_next_retry_at')
            ->limit($limit)
            ->get(['id', 'invoice_number']);

        if ($dueInvoices->isEmpty()) {
            return self::SUCCESS;
        }

        $sentCount = 0;
        $failedCount = 0;

        foreach ($dueInvoices as $inv) {
            $res = $attendanceService->retryDeliveryById((int) $inv->id);
            if (! empty($res['skipped'])) {
                continue;
            }
            if (! empty($res['success'])) {
                $sentCount++;
            } else {
                $failedCount++;
            }
        }

        $this->info("Attendance WhatsApp auto-retry completed: {$sentCount} sent, {$failedCount} failed.");

        return self::SUCCESS;
    }
}
