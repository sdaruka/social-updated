<?php

namespace App\Jobs;

use App\Models\PageView;
use GeoIp2\Database\Reader;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Jenssegers\Agent\Agent;

class LogVisitJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 15;

    public function __construct(
        private readonly array $data
    ) {}

    public function handle(): void
    {
        $geo = $this->resolveGeo($this->data['ip_address'] ?? '');
        $device = $this->resolveDevice($this->data['user_agent'] ?? '');

        PageView::create([
            'user_id' => $this->data['user_id'] ?? null,
            'session_id' => $this->data['session_id'] ?? 'unknown',
            'ip_address' => $this->data['ip_address'] ?? '',
            'path' => $this->data['path'] ?? '/',
            'method' => $this->data['method'] ?? 'GET',
            'referrer' => $this->data['referrer'] ?? null,
            'user_agent' => $this->data['user_agent'] ?? null,
            'country' => $geo['country'] ?? null,
            'country_name' => $geo['country_name'] ?? null,
            'city' => $geo['city'] ?? null,
            'latitude' => $geo['latitude'] ?? null,
            'longitude' => $geo['longitude'] ?? null,
            'device_type' => $device['type'] ?? null,
            'browser' => $device['browser'] ?? null,
            'os' => $device['os'] ?? null,
            'visited_at' => now(),
        ]);
    }

    private function resolveGeo(string $ip): array
    {
        $dbPath = config('observability.analytics.geoip_database');

        if (!$dbPath || !file_exists($dbPath)) {
            return [];
        }

        // Skip private/local IPs
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return [];
        }

        try {
            $reader = new Reader($dbPath);
            $record = $reader->city($ip);

            return [
                'country' => $record->country->isoCode,
                'country_name' => $record->country->name,
                'city' => $record->city->name,
                'latitude' => $record->location->latitude,
                'longitude' => $record->location->longitude,
            ];
        } catch (\Throwable $e) {
            Log::debug('GeoIP lookup failed', ['ip' => $ip, 'error' => $e->getMessage()]);
            return [];
        }
    }

    private function resolveDevice(string $userAgent): array
    {
        if (empty($userAgent)) {
            return [];
        }

        try {
            $agent = new Agent();
            $agent->setUserAgent($userAgent);

            $type = 'desktop';
            if ($agent->isTablet()) {
                $type = 'tablet';
            } elseif ($agent->isMobile()) {
                $type = 'mobile';
            }

            return [
                'type' => $type,
                'browser' => $agent->browser() ?: null,
                'os' => $agent->platform() ?: null,
            ];
        } catch (\Throwable $e) {
            Log::debug('UA parse failed', ['error' => $e->getMessage()]);
            return [];
        }
    }
}
