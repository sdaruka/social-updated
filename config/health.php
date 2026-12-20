<?php

return [
    'thresholds' => [
        'db_latency_warn_ms' => (int) env('HEALTH_DB_LATENCY_WARN_MS', 200),
        'db_latency_fail_ms' => (int) env('HEALTH_DB_LATENCY_FAIL_MS', 1000),
        'redis_latency_warn_ms' => (int) env('HEALTH_REDIS_LATENCY_WARN_MS', 100),
        'redis_latency_fail_ms' => (int) env('HEALTH_REDIS_LATENCY_FAIL_MS', 500),
        'cache_latency_warn_ms' => (int) env('HEALTH_CACHE_LATENCY_WARN_MS', 100),
        'cache_latency_fail_ms' => (int) env('HEALTH_CACHE_LATENCY_FAIL_MS', 500),
        'queue_backlog_warn' => (int) env('HEALTH_QUEUE_BACKLOG_WARN', 100),
        'queue_backlog_fail' => (int) env('HEALTH_QUEUE_BACKLOG_FAIL', 500),
    ],
    'queues' => array_values(array_filter(array_map('trim', explode(',', (string) env('HEALTH_QUEUES', 'default'))))),
];
