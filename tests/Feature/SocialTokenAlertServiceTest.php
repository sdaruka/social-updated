<?php

namespace Tests\Feature;

use App\Services\System\SocialTokenAlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class SocialTokenAlertServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_alert_service_dispatches_and_throttles_duplicate_alerts(): void
    {
        config()->set('observability.token_ops.alerts.enabled', true);
        config()->set('observability.token_ops.alerts.channels', 'log');
        config()->set('observability.token_ops.alerts.cache_ttl_minutes', 60);
        config()->set('observability.token_ops.alerts.thresholds', [
            'expiring_24h_warn' => 1,
            'refresh_failures_24h_warn' => 1,
            'reconnect_required_warn' => 1,
            'stale_credential_bindings_warn' => 1,
        ]);

        Cache::flush();
        Log::spy();

        $service = app(SocialTokenAlertService::class);
        $metrics = [
            'expiring_24h' => 2,
            'refresh_failures_24h' => 0,
            'reconnect_required' => 0,
            'stale_credential_bindings' => 0,
        ];

        $first = $service->evaluateAndDispatch($metrics);
        $second = $service->evaluateAndDispatch($metrics);

        $this->assertSame(1, $first['sent']);
        $this->assertNotEmpty($first['alerts']);
        $this->assertSame(0, $second['sent']);
        $this->assertSame([], $second['alerts']);

        Log::shouldHaveReceived('warning')->once();
    }
}

