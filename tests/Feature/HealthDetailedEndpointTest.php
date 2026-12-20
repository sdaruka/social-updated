<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\System\HealthReportService;
use App\Services\System\ServerMonitor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HealthDetailedEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_detailed_health_returns_expected_contract_shape(): void
    {
        $response = $this->getJson('/api/v1/health/detailed');

        $response->assertOk()
            ->assertJsonStructure([
                'status',
                'checked_at',
                'trace_id',
                'components' => [
                    'db' => ['status', 'latency_ms', 'message'],
                    'redis' => ['status', 'latency_ms', 'message'],
                    'cache' => ['status', 'latency_ms', 'message'],
                    'queue' => ['status', 'latency_ms', 'message', 'meta'],
                    'providers' => ['status', 'latency_ms', 'message'],
                ],
            ]);

        $this->assertContains($response->json('status'), ['healthy', 'degraded', 'unhealthy']);
    }

    public function test_detailed_health_can_return_degraded_state(): void
    {
        $this->mock(HealthReportService::class, function ($mock): void {
            $mock->shouldReceive('reportDetailed')->once()->andReturn([
                'status' => 'degraded',
                'checked_at' => now()->toIso8601String(),
                'trace_id' => 'trace-degraded',
                'components' => [
                    'db' => ['status' => 'healthy', 'latency_ms' => 10, 'message' => 'OK'],
                    'redis' => ['status' => 'degraded', 'latency_ms' => 240, 'message' => 'OK'],
                    'cache' => ['status' => 'healthy', 'latency_ms' => 15, 'message' => 'OK'],
                    'queue' => ['status' => 'healthy', 'latency_ms' => null, 'message' => 'Queue backlog checked', 'meta' => ['queues' => ['default' => 0], 'total_backlog' => 0]],
                    'providers' => ['status' => 'healthy', 'latency_ms' => null, 'message' => 'Provider configuration check completed'],
                ],
            ]);
        });

        $response = $this->getJson('/api/v1/health/detailed');
        $response->assertOk()
            ->assertJsonPath('status', 'degraded')
            ->assertJsonPath('trace_id', 'trace-degraded');
    }

    public function test_detailed_health_can_return_unhealthy_state_gracefully(): void
    {
        $this->mock(HealthReportService::class, function ($mock): void {
            $mock->shouldReceive('reportDetailed')->once()->andReturn([
                'status' => 'unhealthy',
                'checked_at' => now()->toIso8601String(),
                'trace_id' => 'trace-unhealthy',
                'components' => [
                    'db' => ['status' => 'unhealthy', 'latency_ms' => null, 'message' => 'Probe failed', 'error' => 'Connection refused'],
                    'redis' => ['status' => 'healthy', 'latency_ms' => 5, 'message' => 'OK'],
                    'cache' => ['status' => 'healthy', 'latency_ms' => 4, 'message' => 'OK'],
                    'queue' => ['status' => 'healthy', 'latency_ms' => null, 'message' => 'Queue backlog checked', 'meta' => ['queues' => ['default' => 0], 'total_backlog' => 0]],
                    'providers' => ['status' => 'healthy', 'latency_ms' => null, 'message' => 'Provider configuration check completed'],
                ],
            ]);
        });

        $response = $this->getJson('/api/v1/health/detailed');
        $response->assertOk()
            ->assertJsonPath('status', 'unhealthy')
            ->assertJsonPath('components.db.error', 'Connection refused');
    }

    public function test_admin_system_health_exposes_legacy_and_detailed_contracts(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $this->mock(ServerMonitor::class, function ($mock): void {
            $mock->shouldReceive('getStats')->once()->andReturn([
                'checks' => [],
                'timestamp' => now()->toIso8601String(),
            ]);
        });

        $this->mock(HealthReportService::class, function ($mock): void {
            $mock->shouldReceive('reportDetailed')->once()->andReturn([
                'status' => 'healthy',
                'checked_at' => now()->toIso8601String(),
                'trace_id' => 'trace-admin-health',
                'components' => [
                    'db' => ['status' => 'healthy', 'latency_ms' => 5, 'message' => 'OK'],
                    'redis' => ['status' => 'healthy', 'latency_ms' => 5, 'message' => 'OK'],
                    'cache' => ['status' => 'healthy', 'latency_ms' => 5, 'message' => 'OK'],
                    'queue' => ['status' => 'healthy', 'latency_ms' => null, 'message' => 'Queue backlog checked', 'meta' => ['queues' => ['default' => 0], 'total_backlog' => 0]],
                    'providers' => ['status' => 'healthy', 'latency_ms' => null, 'message' => 'Provider configuration check completed'],
                ],
            ]);
        });

        $response = $this->getJson('/api/v1/admin/system-health');
        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('status', 'healthy')
            ->assertJsonPath('trace_id', 'trace-admin-health')
            ->assertJsonStructure([
                'health' => ['checks'],
                'detailed' => ['status', 'checked_at', 'trace_id', 'components'],
            ]);
    }

    public function test_health_component_endpoint_returns_component_report(): void
    {
        $this->mock(HealthReportService::class, function ($mock): void {
            $mock->shouldReceive('reportComponent')->once()->with('db')->andReturn([
                'component' => 'db',
                'checked_at' => now()->toIso8601String(),
                'trace_id' => 'trace-component-db',
                'status' => 'healthy',
                'details' => [
                    'status' => 'healthy',
                    'latency_ms' => 10,
                    'message' => 'OK',
                ],
            ]);
        });

        $response = $this->getJson('/api/v1/health/components/db');
        $response->assertOk()
            ->assertJsonPath('component', 'db')
            ->assertJsonPath('status', 'healthy')
            ->assertJsonPath('trace_id', 'trace-component-db');
    }

    public function test_health_component_endpoint_returns_404_for_unknown_component(): void
    {
        $this->mock(HealthReportService::class, function ($mock): void {
            $mock->shouldReceive('reportComponent')->once()->with('unknown')->andReturn(null);
        });

        $this->getJson('/api/v1/health/components/unknown')
            ->assertNotFound()
            ->assertJsonPath('success', false);
    }
}
