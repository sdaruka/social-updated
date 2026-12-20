<?php

namespace App\Http\Controllers\Api\V1\System;

use App\Http\Controllers\Controller;
use App\Services\System\HorizonMetricService;
use Illuminate\Http\Response;

class PrometheusController extends Controller
{
    public function __construct(private readonly HorizonMetricService $metrics)
    {
    }

    public function index(): Response
    {
        $data = $this->metrics->getMetrics();
        $lines = [];

        $lines[] = '# HELP socialbhumis_queue_backlog Queue backlog size.';
        $lines[] = '# TYPE socialbhumis_queue_backlog gauge';
        $lines[] = '# HELP socialbhumis_queue_runtime_ms Median runtime per queue in ms.';
        $lines[] = '# TYPE socialbhumis_queue_runtime_ms gauge';
        $lines[] = '# HELP socialbhumis_queue_throughput Queue throughput per minute.';
        $lines[] = '# TYPE socialbhumis_queue_throughput gauge';
        $lines[] = '# HELP socialbhumis_queue_retry_depth Average retry depth (database driver only).';
        $lines[] = '# TYPE socialbhumis_queue_retry_depth gauge';
        $lines[] = '# HELP socialbhumis_queue_slo_status SLO status: healthy=0, degraded=1, unhealthy=2.';
        $lines[] = '# TYPE socialbhumis_queue_slo_status gauge';

        foreach ($data['queues'] ?? [] as $queue => $metrics) {
            $labels = '{queue="' . $queue . '"}';
            $lines[] = 'socialbhumis_queue_backlog' . $labels . ' ' . (int) ($metrics['backlog'] ?? 0);
            $lines[] = 'socialbhumis_queue_runtime_ms' . $labels . ' ' . (float) ($metrics['runtime_ms'] ?? 0);
            $lines[] = 'socialbhumis_queue_throughput' . $labels . ' ' . (float) ($metrics['throughput'] ?? 0);
            $lines[] = 'socialbhumis_queue_retry_depth' . $labels . ' ' . (float) ($metrics['retry_depth_avg'] ?? 0);
            $lines[] = 'socialbhumis_queue_slo_status' . $labels . ' ' . $this->sloToMetric($metrics['slo_status'] ?? 'healthy');
        }

        $summary = $data['summary'] ?? [];
        $lines[] = '# HELP socialbhumis_jobs_failed_recent_total Failed jobs in recent window (global).';
        $lines[] = '# TYPE socialbhumis_jobs_failed_recent_total counter';
        $lines[] = 'socialbhumis_jobs_failed_recent_total ' . (int) ($summary['failed_last_hour_global'] ?? 0);

        $lines[] = '# HELP socialbhumis_jobs_processed_recent_total Processed jobs in recent window (global).';
        $lines[] = '# TYPE socialbhumis_jobs_processed_recent_total counter';
        $lines[] = 'socialbhumis_jobs_processed_recent_total ' . (int) ($summary['processed_last_hour_global'] ?? 0);

        $lines[] = '# HELP socialbhumis_failure_rate_pct Recent failure rate percentage (global).';
        $lines[] = '# TYPE socialbhumis_failure_rate_pct gauge';
        $lines[] = 'socialbhumis_failure_rate_pct ' . (float) ($summary['failure_rate_pct'] ?? 0);

        return response(implode("\n", $lines) . "\n", 200)
            ->header('Content-Type', 'text/plain; version=0.0.4');
    }

    private function sloToMetric(string $status): int
    {
        return match ($status) {
            'degraded' => 1,
            'unhealthy' => 2,
            default => 0,
        };
    }
}
