<?php

namespace App\Services\System;

use Illuminate\Support\Facades\DB;
use Laravel\Horizon\Contracts\JobRepository;
use Laravel\Horizon\Contracts\MetricsRepository;
use Illuminate\Support\Facades\Queue;

class HorizonMetricService
{
    public function __construct(
        private readonly JobRepository $jobs,
        private readonly MetricsRepository $metrics
    ) {
    }

    /**
     * Get aggregated metrics for critical queues.
     */
    public function getMetrics(): array
    {
        $queues = config('observability.queues', ['default', 'publish', 'inbox', 'media', 'webhooks']);
        $stats = [];
        $globalFailedLastHour = $this->jobs->countRecentlyFailed();
        $globalProcessedLastHour = $this->jobs->countRecent();
        $failureRate = $globalProcessedLastHour > 0
            ? round(($globalFailedLastHour / max($globalProcessedLastHour, 1)) * 100, 2)
            : 0.0;

        $slo = config('observability.slo', []);

        foreach ($queues as $queue) {
            $runtime = $this->normalizeMetric($this->metrics->runtimeForQueue($queue));
            $throughput = $this->normalizeMetric($this->metrics->throughputForQueue($queue));
            $retryDepth = $this->estimateRetryDepth($queue);

            $stats[$queue] = [
                'backlog' => Queue::size($queue),
                'throughput' => $throughput,
                'runtime_ms' => $runtime,
                // Queue-level recent failed count is not exposed by Horizon contracts.
                'failed_last_hour' => null,
                'retry_depth_avg' => $retryDepth,
                'slo_status' => $this->sloStatus(
                    latencyMs: $runtime,
                    retryDepth: $retryDepth,
                    failureRatePct: $failureRate,
                    slo: $slo
                ),
            ];
        }

        return [
            'timestamp' => now()->toIso8601String(),
            'queues' => $stats,
            'summary' => [
                'failed_last_hour_global' => $globalFailedLastHour,
                'processed_last_hour_global' => $globalProcessedLastHour,
                'failure_rate_pct' => $failureRate,
                'total_failed_24h' => $this->jobs->countFailed(),
                'total_processed_24h' => $this->jobs->countRecent(),
                'slo_status' => $this->sloStatus(
                    latencyMs: $this->queueMedianLatency($stats),
                    retryDepth: $this->queueMedianRetryDepth($stats),
                    failureRatePct: $failureRate,
                    slo: $slo
                ),
                'notes' => [
                    'failure_rate_scope' => 'global_recent_jobs',
                    'retry_depth_scope' => 'queue_driver_dependent',
                ],
            ],
        ];
    }

    private function normalizeMetric(mixed $value): ?float
    {
        if (is_numeric($value)) {
            return (float) $value;
        }

        if (is_array($value)) {
            $numeric = array_values(array_filter($value, static fn($item) => is_numeric($item)));
            if ($numeric === []) {
                return null;
            }
            sort($numeric);
            $mid = (int) floor((count($numeric) - 1) / 2);
            return (float) $numeric[$mid];
        }

        return null;
    }

    private function estimateRetryDepth(string $queue): ?float
    {
        $connection = config('queue.default');
        if ($connection !== 'database') {
            return null;
        }

        $table = (string) config('queue.connections.database.table', 'jobs');
        if (!DB::getSchemaBuilder()->hasTable($table)) {
            return null;
        }

        $avg = DB::table($table)->where('queue', $queue)->avg('attempts');
        return is_numeric($avg) ? round((float) $avg, 2) : null;
    }

    private function sloStatus(?float $latencyMs, ?float $retryDepth, float $failureRatePct, array $slo): string
    {
        $isFail = $failureRatePct >= (float) ($slo['failure_rate_fail_pct'] ?? 5.0)
            || ($latencyMs !== null && $latencyMs >= (int) ($slo['latency_fail_ms'] ?? 5000))
            || ($retryDepth !== null && $retryDepth >= (int) ($slo['retry_depth_fail'] ?? 4));
        if ($isFail) {
            return 'unhealthy';
        }

        $isWarn = $failureRatePct >= (float) ($slo['failure_rate_warn_pct'] ?? 2.0)
            || ($latencyMs !== null && $latencyMs >= (int) ($slo['latency_warn_ms'] ?? 2000))
            || ($retryDepth !== null && $retryDepth >= (int) ($slo['retry_depth_warn'] ?? 2));
        if ($isWarn) {
            return 'degraded';
        }

        return 'healthy';
    }

    private function queueMedianLatency(array $stats): ?float
    {
        $latencies = [];
        foreach ($stats as $queue) {
            if (isset($queue['runtime_ms']) && is_numeric($queue['runtime_ms'])) {
                $latencies[] = (float) $queue['runtime_ms'];
            }
        }
        if ($latencies === []) {
            return null;
        }
        sort($latencies);
        return $latencies[(int) floor((count($latencies) - 1) / 2)];
    }

    private function queueMedianRetryDepth(array $stats): ?float
    {
        $depths = [];
        foreach ($stats as $queue) {
            if (isset($queue['retry_depth_avg']) && is_numeric($queue['retry_depth_avg'])) {
                $depths[] = (float) $queue['retry_depth_avg'];
            }
        }
        if ($depths === []) {
            return null;
        }
        sort($depths);
        return $depths[(int) floor((count($depths) - 1) / 2)];
    }
}
