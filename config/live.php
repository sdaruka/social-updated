<?php

return [
    'tiktok' => [
        'start_endpoint' => env('TIKTOK_LIVE_START_ENDPOINT', ''),
        'end_endpoint' => env('TIKTOK_LIVE_END_ENDPOINT', ''),
    ],
    'webcam' => [
        'whip' => [
            'enabled' => (bool) env('LIVE_WHIP_ENABLED', false),
            'endpoint' => rtrim((string) env('LIVE_WHIP_ENDPOINT', ''), '/'),
            'token' => (string) env('LIVE_WHIP_TOKEN', ''),
            'insecure_tls' => (bool) env('LIVE_WHIP_INSECURE_TLS', false),
            // Custom headers are optional and useful when your WHIP relay needs RTMP target metadata.
            'rtmp_target_header' => (string) env('LIVE_WHIP_RTMP_TARGET_HEADER', 'X-RTMP-URL'),
            'stream_id_header' => (string) env('LIVE_WHIP_STREAM_ID_HEADER', 'X-Stream-ID'),
            'provider_header' => (string) env('LIVE_WHIP_PROVIDER_HEADER', 'X-Live-Provider'),
            'ice_servers' => is_array($servers = json_decode((string) env('LIVE_WHIP_ICE_SERVERS', '[]'), true))
                ? $servers
                : [],
        ],
    ],
];
