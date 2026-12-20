<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;

class HorizonEnsureRunning extends Command
{
    protected $signature = 'horizon:ensure-running';
    protected $description = 'Start Horizon only if it is not already running';

    public function handle(): int
    {
        Artisan::call('horizon:status');
        $status = trim(Artisan::output());

        if (stripos($status, 'running') !== false) {
            $this->info('Horizon already running.');
            return self::SUCCESS;
        }

        $this->warn('Horizon not running. Starting...');

        return Artisan::call('horizon');
    }
}
