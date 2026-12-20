<?php

namespace App\Services\System;

use App\Models\SocialApp;
use App\Support\Observability\ObservabilityContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;

class HealthReportService
{
    private const COMPONENTS = ['db', 'redis', 'cache', 'queue', 'providers'];

    public function __construct(
        private readonly SocialTokenHealthService $tokenHealthService
    ) {
    }

    public function reportDetailed(): array
    {
        $components = [
            'db' => $this->checkDb(),
            'redis' => $this->checkRedis(),
            'cache' => $this->checkCache(),
            'queue' => $this->checkQueue(),
            'providers' => $this->checkProviders(),
        ];

        $status = 'healthy';
        foreach ($components as $component) {
            if (($component['status'] ?? 'healthy') === 'unhealthy') {
                $status = 'unhealthy';
                break;
            }
            if (($component['status'] ?? 'healthy') === 'degraded' && $status !== 'unhealthy') {
                $status = 'degraded';
            }
        }

        return [
            'status' => $status,
            'checked_at' => now()->toIso8601String(),
            'trace_id' => ObservabilityContext::resolveTraceId(),
            'components' => $components,
        ];
    }

    public function reportComponent(string $component): ?array
    {
        $component = strtolower(trim($component));
        if (!in_array($component, self::COMPONENTS, true)) {
            return null;
        }

        $check = match ($component) {
            'db' => $this->checkDb(),
            'redis' => $this->checkRedis(),
            'cache' => $this->checkCache(),
            'queue' => $this->checkQueue(),
            'providers' => $this->checkProviders(),
            default => null,
        };

        if (!is_array($check)) {
            return null;
        }

        return [
            'component' => $component,
            'checked_at' => now()->toIso8601String(),
            'trace_id' => ObservabilityContext::resolveTraceId(),
            'status' => $check['status'] ?? 'unhealthy',
            'details' => $check,
        ];
    }

    private function checkDb(): array
    {
        return $this->measure('db', function (): void {
            DB::select('SELECT 1');
        });
    }

    private function checkRedis(): array
    {
        return $this->measure('redis', function (): void {
            Redis::connection()->ping();
        });
    }

    private function checkCache(): array
    {
        return $this->measure('cache', function (): void {
            $key = 'health_probe_' . bin2hex(random_bytes(8));
            Cache::put($key, 'ok', now()->addSeconds(10));
            Cache::get($key);
            Cache::forget($key);
        });
    }

    private function checkQueue(): array
    {
        $queues = config('health.queues', ['default']);
        $warn = (int) config('health.thresholds.queue_backlog_warn', 100);
        $fail = (int) config('health.thresholds.queue_backlog_fail', 500);

        try {
            $sizes = [];
            foreach ($queues as $queue) {
                $sizes[$queue] = (int) Queue::size($queue);
            }

            $total = array_sum($sizes);
            $status = $total >= $fail ? 'unhealthy' : ($total >= $warn ? 'degraded' : 'healthy');

            return [
                'status' => $status,
                'latency_ms' => null,
                'message' => 'Queue backlog checked',
                'meta' => [
                    'queues' => $sizes,
                    'total_backlog' => $total,
                ],
            ];
        } catch (\Throwable $e) {
            return [
                'status' => 'unhealthy',
                'latency_ms' => null,
                'message' => 'Queue check failed',
                'error' => $e->getMessage(),
                'meta' => [
                    'queues' => $queues,
                ],
            ];
        }
    }

    private function checkProviders(): array
    {
        try {
            $active = SocialApp::where('is_active', true)->count();
            $configured = SocialApp::where('is_active', true)
                ->whereNotNull('client_id')
                ->where('client_id', '!=', '')
                ->whereNotNull('client_secret')
                ->where('client_secret', '!=', '')
                ->count();
            $stale = $this->tokenHealthService->staleCredentialSummary();

            $status = 'healthy';
            if ($active === 0) {
                $status = 'degraded';
            } elseif ($configured < $active) {
                $status = 'degraded';
            } elseif (($stale['total_stale'] ?? 0) > 0) {
                $status = 'degraded';
            }

            return [
                'status' => $status,
                'latency_ms' => null,
                'message' => 'Provider configuration check completed',
                'meta' => [
                    'active_providers' => $active,
                    'configured_providers' => $configured,
                    'stale_credential_summary' => $stale,
                ],
            ];
        } catch (\Throwable $e) {
            return [
                'status' => 'unhealthy',
                'latency_ms' => null,
                'message' => 'Provider check failed',
                'error' => $e->getMessage(),
            ];
        }
    }

    private function measure(string $component, \Closure $probe): array
    {
        $startedAt = hrtime(true);

        try {
            $probe();
            $latencyMs = (int) round((hrtime(true) - $startedAt) / 1_000_000);

            return [
                'status' => $this->latencyStatus($component, $latencyMs),
                'latency_ms' => $latencyMs,
                'message' => 'OK',
            ];
        } catch (\Throwable $e) {
            return [
                'status' => 'unhealthy',
                'latency_ms' => null,
                'message' => 'Probe failed',
                'error' => $e->getMessage(),
            ];
        }
    }

    private function latencyStatus(string $component, int $latencyMs): string
    {
        [$warn, $fail] = match ($component) {
            'db' => [
                (int) config('health.thresholds.db_latency_warn_ms', 200),
                (int) config('health.thresholds.db_latency_fail_ms', 1000),
            ],
            'redis' => [
                (int) config('health.thresholds.redis_latency_warn_ms', 100),
                (int) config('health.thresholds.redis_latency_fail_ms', 500),
            ],
            'cache' => [
                (int) config('health.thresholds.cache_latency_warn_ms', 100),
                (int) config('health.thresholds.cache_latency_fail_ms', 500),
            ],
            default => [200, 1000],
        };

        if ($latencyMs >= $fail) {
            return 'unhealthy';
        }
        if ($latencyMs >= $warn) {
            return 'degraded';
        }
        return 'healthy';
    }
}
