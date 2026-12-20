<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\System\HorizonMetricService;
use App\Services\System\SocialTokenHealthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SystemMetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_fetch_metrics_with_slo_fields(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $this->mock(HorizonMetricService::class, function ($mock): void {
            $mock->shouldReceive('getMetrics')->once()->andReturn([
                'timestamp' => now()->toIso8601String(),
                'queues' => [
                    'default' => [
                        'backlog' => 0,
                        'throughput' => 20,
                        'runtime_ms' => 120,
                        'failed_last_hour' => null,
                        'retry_depth_avg' => 1,
                        'slo_status' => 'healthy',
                    ],
                ],
                'summary' => [
                    'failed_last_hour_global' => 0,
                    'processed_last_hour_global' => 200,
                    'failure_rate_pct' => 0.0,
                    'total_failed_24h' => 0,
                    'total_processed_24h' => 3000,
                    'slo_status' => 'healthy',
                ],
            ]);
        });
        $this->mock(SocialTokenHealthService::class, function ($mock): void {
            $mock->shouldReceive('widgetMetrics')->once()->andReturn([
                'expiring_24h' => 1,
                'refresh_failures_24h' => 2,
                'reconnect_required' => 3,
                'reconnect_due_to_decrypt' => 1,
                'stale_credential_bindings' => 4,
            ]);
        });

        $response = $this->getJson('/api/v1/admin/metrics');
        $response->assertOk()
            ->assertJsonPath('summary.slo_status', 'healthy')
            ->assertJsonPath('queues.default.slo_status', 'healthy')
            ->assertJsonPath('token_ops.expiring_24h', 1)
            ->assertJsonPath('token_ops.reconnect_due_to_decrypt', 1)
            ->assertJsonStructure([
                'timestamp',
                'queues',
                'summary' => [
                    'failed_last_hour_global',
                    'processed_last_hour_global',
                    'failure_rate_pct',
                    'total_failed_24h',
                    'total_processed_24h',
                    'slo_status',
                ],
                'token_ops' => [
                    'expiring_24h',
                    'refresh_failures_24h',
                    'reconnect_required',
                    'reconnect_due_to_decrypt',
                    'stale_credential_bindings',
                ],
            ]);
    }

    public function test_non_admin_cannot_fetch_metrics(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'user']));

        $this->getJson('/api/v1/admin/metrics')
            ->assertForbidden();
    }

    public function test_admin_can_fetch_token_health_endpoint(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $this->mock(SocialTokenHealthService::class, function ($mock): void {
            $paginator = new \Illuminate\Pagination\LengthAwarePaginator(
                items: [[
                    'id' => 10,
                    'provider' => 'facebook',
                    'expires_at' => now()->addHour()->toIso8601String(),
                    'minutes_to_expiry' => 60,
                    'has_refresh_token' => true,
                    'last_refresh_status' => 'success',
                    'stale_credentials' => false,
                ]],
                total: 1,
                perPage: 25,
                currentPage: 1
            );

            $mock->shouldReceive('list')->once()->andReturn($paginator);
            $mock->shouldReceive('widgetMetrics')->once()->andReturn([
                'expiring_24h' => 1,
                'refresh_failures_24h' => 0,
                'reconnect_required' => 0,
                'reconnect_due_to_decrypt' => 0,
                'stale_credential_bindings' => 0,
            ]);
            $mock->shouldReceive('staleCredentialSummary')->once()->andReturn([
                'missing_binding' => 0,
                'inactive_binding' => 0,
                'missing_credentials' => 0,
                'total_stale' => 0,
            ]);
        });

        $this->getJson('/api/v1/admin/metrics/token-health')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.id', 10)
            ->assertJsonPath('data.0.last_refresh_status', 'success')
            ->assertJsonPath('summary.expiring_24h', 1)
            ->assertJsonPath('stale_credential_summary.total_stale', 0);
    }
}
