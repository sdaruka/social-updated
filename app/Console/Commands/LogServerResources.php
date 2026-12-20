<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\System\ServerMonitor;
use Illuminate\Support\Facades\Log;

class LogServerResources extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'monitor:resources';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Log current server resource usage (CPU, RAM, Disk)';

    /**
     * Execute the console command.
     */
    public function handle(ServerMonitor $monitor)
    {
        $stats = $monitor->getStats();
        
        Log::info('[SYSTEM_STATS]', $stats);
        
        $this->info("Logged system stats: CPU {$stats['cpu']}%, RAM {$stats['ram']}%, Disk {$stats['disk']}%");
    }
}
