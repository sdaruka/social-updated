<?php

namespace App\Console\Commands;

use App\Services\System\HealthReportService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class MonitorQueueHealth extends Command
{
    protected $signature = 'monitor:queue-health';
    protected $description = 'Send alerts when queue backlog health degrades';

    public function handle(HealthReportService $health): int
    {
        $report = $health->reportComponent('queue');
        if (!$report) {
            $this->warn('Queue health unavailable');
            return self::FAILURE;
        }

        $status = (string) ($report['status'] ?? 'unhealthy');
        if ($status === 'healthy') {
            $this->info('Queue health OK');
            return self::SUCCESS;
        }

        $details = $report['details'] ?? [];
        $meta = $details['meta'] ?? [];
        $queues = $meta['queues'] ?? [];
        $total = $meta['total_backlog'] ?? null;

        $message = sprintf(
            'Queue health %s. Total backlog: %s. Queues: %s',
            $status,
            $total === null ? 'n/a' : $total,
            $queues ? json_encode($queues) : 'n/a'
        );

        if (!$this->shouldAlert($status)) {
            $this->line('Alert suppressed by cache');
            return self::SUCCESS;
        }

        Log::warning('Queue health alert', [
            'status' => $status,
            'total_backlog' => $total,
            'queues' => $queues,
        ]);

        $this->sendEmail($message);

        $this->info('Alert sent');
        return self::SUCCESS;
    }

    private function shouldAlert(string $status): bool
    {
        $ttl = (int) config('alerts.cache_ttl_minutes', 15);
        $ttl = $ttl > 0 ? $ttl : 15;
        $cacheKey = 'alerts:queue-health:' . $status;

        if (Cache::has($cacheKey)) {
            return false;
        }

        Cache::put($cacheKey, true, now()->addMinutes($ttl));
        return true;
    }

    private function sendEmail(string $message): void
    {
        $channels = config('alerts.channels', []);
        if (!in_array('mail', $channels, true)) {
            return;
        }

        $recipients = config('alerts.email_recipients', []);
        if ($recipients === []) {
            return;
        }

        Mail::raw($message, function ($mail) use ($recipients) {
            $mail->to($recipients)
                ->subject('SocialBhumis Queue Health Alert');
        });
    }
}
