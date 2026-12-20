<?php

namespace App\Services\System;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SocialTokenAlertService
{
    /**
     * @return array{sent:int,alerts:array<int,string>}
     */
    public function evaluateAndDispatch(array $metrics): array
    {
        if (!config('observability.token_ops.alerts.enabled', true)) {
            return ['sent' => 0, 'alerts' => []];
        }

        $thresholds = (array) config('observability.token_ops.alerts.thresholds', []);
        $rules = [
            'expiring_24h' => (int) ($thresholds['expiring_24h_warn'] ?? 50),
            'refresh_failures_24h' => (int) ($thresholds['refresh_failures_24h_warn'] ?? 10),
            'reconnect_required' => (int) ($thresholds['reconnect_required_warn'] ?? 20),
            'stale_credential_bindings' => (int) ($thresholds['stale_credential_bindings_warn'] ?? 1),
        ];

        $alerts = [];
        foreach ($rules as $metric => $threshold) {
            $value = (int) ($metrics[$metric] ?? 0);
            if ($value >= $threshold && $threshold > 0) {
                $alerts[] = sprintf('%s=%d (threshold=%d)', $metric, $value, $threshold);
            }
        }

        if ($alerts === []) {
            return ['sent' => 0, 'alerts' => []];
        }

        $ttl = max(1, (int) config('observability.token_ops.alerts.cache_ttl_minutes', 15));
        $fingerprint = md5(json_encode($alerts));
        $cacheKey = 'token_ops_alert:' . $fingerprint;
        if (Cache::has($cacheKey)) {
            return ['sent' => 0, 'alerts' => []];
        }
        Cache::put($cacheKey, now()->toIso8601String(), now()->addMinutes($ttl));

        $message = 'Token Ops Alert: ' . implode(' | ', $alerts);
        $channels = array_values(array_filter(array_map('trim', explode(',', (string) config('observability.token_ops.alerts.channels', 'log')))));

        $sent = 0;
        foreach ($channels as $channel) {
            try {
                if ($channel === 'log') {
                    Log::warning($message, ['metrics' => $metrics]);
                    $sent++;
                } elseif ($channel === 'slack') {
                    if (!empty(config('logging.channels.slack.url'))) {
                        Log::channel('slack')->critical($message);
                        $sent++;
                    }
                } elseif ($channel === 'email') {
                    $recipients = (array) config('observability.token_ops.alerts.email_recipients', []);
                    if ($recipients !== []) {
                        Mail::raw($message, function ($mail) use ($recipients): void {
                            $mail->to($recipients)->subject('Token Ops Alert');
                        });
                        $sent++;
                    }
                }
            } catch (\Throwable $e) {
                Log::error('Token Ops alert dispatch failed', [
                    'channel' => $channel,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return ['sent' => $sent, 'alerts' => $alerts];
    }
}

