<?php

namespace App\Services\Live;

use Illuminate\Support\Facades\Http;

class WhipHealthCheckService
{
    /**
     * @return array<string,mixed>
     */
    public function report(): array
    {
        $enabled = (bool) config('live.webcam.whip.enabled', false);
        $endpoint = trim((string) config('live.webcam.whip.endpoint', ''));
        $token = trim((string) config('live.webcam.whip.token', ''));
        $iceServers = config('live.webcam.whip.ice_servers', []);

        $base = [
            'enabled' => $enabled,
            'configured' => $enabled && $endpoint !== '',
            'endpoint' => $endpoint !== '' ? $endpoint : null,
            'has_token' => $token !== '',
            'ice_servers_count' => is_array($iceServers) ? count($iceServers) : 0,
        ];

        if (!$enabled || $endpoint === '') {
            return array_merge($base, [
                'status' => 'not_configured',
                'ready' => false,
                'message' => 'WHIP is disabled or endpoint is missing.',
                'latency_ms' => null,
                'http_status' => null,
            ]);
        }

        $startedAt = microtime(true);

        try {
            $request = Http::timeout(8)->accept('application/sdp');
            if ($token !== '') {
                $request = $request->withToken($token);
            }

            $response = $request->send('OPTIONS', $endpoint);
            $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);
            $httpStatus = $response->status();
            $ready = $httpStatus >= 200 && $httpStatus < 500;

            return array_merge($base, [
                'status' => $ready ? 'healthy' : 'degraded',
                'ready' => $ready,
                'message' => $ready
                    ? 'WHIP endpoint is reachable.'
                    : 'WHIP endpoint responded with server error.',
                'latency_ms' => $latencyMs,
                'http_status' => $httpStatus,
            ]);
        } catch (\Throwable $e) {
            $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);

            return array_merge($base, [
                'status' => 'unreachable',
                'ready' => false,
                'message' => 'WHIP endpoint is unreachable.',
                'latency_ms' => $latencyMs,
                'http_status' => null,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

