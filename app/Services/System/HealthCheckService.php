<?php

namespace App\Services\System;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Log;
use Exception;

class HealthCheckService
{
    /**
     * Run all health checks and return the results.
     */
    public function check(): array
    {
        return [
            'database' => $this->checkDatabase(),
            'redis' => $this->checkRedis(),
            'queues' => $this->checkQueues(),
            'app' => [
                'status' => 'up',
                'env' => app()->environment(),
                'version' => config('app.version', '1.0.0'),
            ],
        ];
    }

    protected function checkDatabase(): array
    {
        try {
            DB::connection()->getPdo();
            return ['status' => 'up'];
        } catch (Exception $e) {
            Log::error('HealthCheck: Database down', ['error' => $e->getMessage()]);
            return ['status' => 'down', 'error' => 'Could not connect to database'];
        }
    }

    protected function checkRedis(): array
    {
        try {
            Redis::connection()->ping();
            return ['status' => 'up'];
        } catch (Exception $e) {
            Log::error('HealthCheck: Redis down', ['error' => $e->getMessage()]);
            return ['status' => 'down', 'error' => 'Could not connect to Redis'];
        }
    }

    protected function checkQueues(): array
    {
        $queues = ['default', 'publish', 'inbox', 'media', 'webhooks'];
        $results = [];
        $threshold = config('app.health.queue_threshold', 100);

        foreach ($queues as $queue) {
            try {
                $size = Queue::size($queue);
                $results[$queue] = [
                    'status' => $size > $threshold ? 'congested' : 'up',
                    'size' => $size,
                ];
            } catch (Exception $e) {
                $results[$queue] = ['status' => 'error', 'error' => $e->getMessage()];
            }
        }

        return $results;
    }
}
