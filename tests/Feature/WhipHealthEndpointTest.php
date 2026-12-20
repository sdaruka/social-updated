<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WhipHealthEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_whip_health_returns_not_configured_when_disabled(): void
    {
        config()->set('live.webcam.whip.enabled', false);
        config()->set('live.webcam.whip.endpoint', '');

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/admin/live/whip-health')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'not_configured')
            ->assertJsonPath('data.ready', false);
    }

    public function test_whip_health_returns_healthy_when_endpoint_is_reachable(): void
    {
        config()->set('live.webcam.whip.enabled', true);
        config()->set('live.webcam.whip.endpoint', 'https://whip.example.com/endpoint');
        config()->set('live.webcam.whip.token', 'token-123');
        config()->set('live.webcam.whip.ice_servers', [
            ['urls' => 'stun:stun.l.google.com:19302'],
        ]);

        Http::fake([
            'https://whip.example.com/endpoint' => Http::response('', 204),
        ]);

        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/admin/live/whip-health')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'healthy')
            ->assertJsonPath('data.ready', true)
            ->assertJsonPath('data.http_status', 204)
            ->assertJsonPath('data.has_token', true)
            ->assertJsonPath('data.ice_servers_count', 1);
    }
}

