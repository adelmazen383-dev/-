<?php

namespace App\Console\Commands;

use App\Services\WhatsAppHealthMonitorService;
use Illuminate\Console\Command;

class MonitorWhatsAppHealthCommand extends Command
{
    protected $signature = 'whatsapp:monitor-health';

    protected $description = 'Check built-in WhatsApp gateway connection status and alert administrators if disconnected';

    public function handle(WhatsAppHealthMonitorService $healthMonitor): int
    {
        $status = $healthMonitor->checkLiveGatewayAndAlert();
        $state  = (string) ($status['state'] ?? 'offline');
        $online = ! empty($status['online']) ? 'online' : 'offline';

        $this->info("WhatsApp gateway health: {$online} ({$state})");

        return self::SUCCESS;
    }
}
