<?php

namespace Tests\Feature;

use App\Models\SocialAccount;
use App\Models\User;
use App\Services\System\SocialTokenRefreshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TokenOpsControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_retry_single_account_refresh(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $account = SocialAccount::create([
            'user_id' => User::factory()->create()->id,
            'provider' => 'facebook',
            'provider_account_id' => 'fb-retry-1',
            'name' => 'FB Retry',
            'avatar' => 'https://example.com/fb.jpg',
            'token' => 'token',
            'refresh_token' => 'refresh',
            'is_active' => true,
        ]);

        $this->mock(SocialTokenRefreshService::class, function ($mock): void {
            $mock->shouldReceive('refreshAccount')->once()->andReturn([
                'status' => 'success',
                'account_id' => 1,
                'provider' => 'facebook',
            ]);
        });

        $this->postJson("/api/v1/admin/token-ops/accounts/{$account->id}/retry-refresh")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'success');
    }

    public function test_admin_can_retry_bulk_by_provider(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'super admin']));

        $this->mock(SocialTokenRefreshService::class, function ($mock): void {
            $mock->shouldReceive('retryByProvider')->once()->with('youtube', 25)->andReturn([
                ['status' => 'success', 'account_id' => 1, 'provider' => 'youtube'],
                ['status' => 'failed', 'account_id' => 2, 'provider' => 'youtube'],
            ]);
        });

        $this->postJson('/api/v1/admin/token-ops/retry-refresh', [
            'provider' => 'youtube',
            'limit' => 25,
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.summary.processed', 2)
            ->assertJsonPath('data.summary.success', 1)
            ->assertJsonPath('data.summary.failed', 1);
    }

    public function test_admin_can_retry_bulk_for_google_provider(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $this->mock(SocialTokenRefreshService::class, function ($mock): void {
            $mock->shouldReceive('retryByProvider')->once()->with('google', 10)->andReturn([
                ['status' => 'success', 'account_id' => 11, 'provider' => 'google'],
            ]);
        });

        $this->postJson('/api/v1/admin/token-ops/retry-refresh', [
            'provider' => 'google',
            'limit' => 10,
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.summary.processed', 1)
            ->assertJsonPath('data.results.0.provider', 'google');
    }

    public function test_non_admin_cannot_retry_token_ops(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'user']));
        $account = SocialAccount::create([
            'user_id' => User::factory()->create()->id,
            'provider' => 'facebook',
            'provider_account_id' => 'fb-retry-2',
            'name' => 'FB Retry',
            'avatar' => 'https://example.com/fb.jpg',
            'token' => 'token',
            'refresh_token' => 'refresh',
            'is_active' => true,
        ]);

        $this->postJson("/api/v1/admin/token-ops/accounts/{$account->id}/retry-refresh")->assertForbidden();
        $this->postJson('/api/v1/admin/token-ops/retry-refresh', ['provider' => 'facebook'])->assertForbidden();
    }
}
