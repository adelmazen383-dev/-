<?php

namespace App\Jobs;

use App\Services\ProviderAttendanceService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Automatically retries failed WhatsApp attendance verification code delivery in the background.
 * Stores ONLY the invoice ID in the queue payload (never plaintext 6-digit verification codes).
 */
class RetryAttendanceCodeWhatsAppJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(
        public readonly int $invoiceId
    ) {
    }

    public function handle(ProviderAttendanceService $attendanceService): void
    {
        $attendanceService->retryDeliveryById($this->invoiceId);
    }
}
