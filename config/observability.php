<?php

return [
    'queues' => array_values(array_filter(array_map('trim', explode(',', (string) env('OBSERVABILITY_QUEUES', 'default,publish,inbox,media,webhooks'))))),
    'slo' => [
        'failure_rate_warn_pct' => (float) env('OBS_SLO_FAILURE_RATE_WARN_PCT', 2.0),
        'failure_rate_fail_pct' => (float) env('OBS_SLO_FAILURE_RATE_FAIL_PCT', 5.0),
        'latency_warn_ms' => (int) env('OBS_SLO_LATENCY_WARN_MS', 2000),
        'latency_fail_ms' => (int) env('OBS_SLO_LATENCY_FAIL_MS', 5000),
        'retry_depth_warn' => (int) env('OBS_SLO_RETRY_DEPTH_WARN', 2),
        'retry_depth_fail' => (int) env('OBS_SLO_RETRY_DEPTH_FAIL', 4),
    ],
    'token_ops' => [
        'auto_disable_enabled' => (bool) env('TOKEN_OPS_AUTO_DISABLE_ENABLED', true),
        'auto_disable_after_failures' => (int) env('TOKEN_OPS_AUTO_DISABLE_AFTER_FAILURES', 5),
        'alerts' => [
            'enabled' => (bool) env('TOKEN_OPS_ALERTS_ENABLED', true),
            'channels' => (string) env('TOKEN_OPS_ALERT_CHANNELS', 'log'),
            'cache_ttl_minutes' => (int) env('TOKEN_OPS_ALERT_CACHE_TTL_MINUTES', 15),
            'email_recipients' => array_values(array_filter(array_map('trim', explode(',', (string) env('TOKEN_OPS_ALERT_EMAILS', ''))))),
            'thresholds' => [
                'expiring_24h_warn' => (int) env('TOKEN_OPS_ALERT_EXPIRING_24H_WARN', 50),
                'refresh_failures_24h_warn' => (int) env('TOKEN_OPS_ALERT_REFRESH_FAIL_24H_WARN', 10),
                'reconnect_required_warn' => (int) env('TOKEN_OPS_ALERT_RECONNECT_REQUIRED_WARN', 20),
                'stale_credential_bindings_warn' => (int) env('TOKEN_OPS_ALERT_STALE_BINDINGS_WARN', 1),
            ],
        ],
    ],
    'analytics' => [
        'enabled' => (bool) env('ANALYTICS_TRACKING_ENABLED', true),
        'excluded_paths' => array_values(array_filter(array_map('trim', explode(',', (string) env('ANALYTICS_EXCLUDED_PATHS', ''))))),
        'excluded_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('ANALYTICS_EXCLUDED_IPS', ''))))),
        'raw_retention_days' => (int) env('ANALYTICS_RAW_RETENTION_DAYS', 90),
        'geoip_database' => storage_path('app/geoip/GeoLite2-City.mmdb'),
    ],
];
