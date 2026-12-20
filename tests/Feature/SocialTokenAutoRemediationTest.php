<?php

namespace Tests\Feature;

use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Social\FacebookService;
use App\Services\System\SocialTokenRefreshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SocialTokenAutoRemediationTest extends TestCase
{
    use RefreshDatabase;

    public function test_account_is_auto_disabled_after_threshold_for_credential_failures(): void
    {
        config()->set('observability.token_ops.auto_disable_enabled', true);
        config()->set('observability.token_ops.auto_disable_after_failures', 5);

        $account = SocialAccount::create([
            'user_id' => User::factory()->create()->id,
            'provider' => 'facebook',
            'provider_account_id' => 'fb-auto-disable',
            'name' => 'FB Auto Disable',
            'avatar' => 'https://example.com/fb.jpg',
            'token' => 'token',
            'refresh_token' => 'refresh',
            'metadata' => [
                'token_refresh' => [
                    'consecutive_failures' => 4,
                ],
            ],
            'is_active' => true,
        ]);

        $mock = \Mockery::mock(FacebookService::class);
        $mock->shouldReceive('ensureValidToken')->andThrow(new \Exception('invalid token or expired session'));
        $this->app->instance(FacebookService::class, $mock);

        $result = app(SocialTokenRefreshService::class)->refreshAccount($account, false, true);

        $this->assertSame('failed', $result['status']);
        $this->assertTrue((bool) ($result['auto_disabled'] ?? false));

        $account->refresh();
        $meta = $account->metadata['token_refresh'] ?? [];
        $this->assertFalse($account->is_active);
        $this->assertSame(5, $meta['consecutive_failures'] ?? null);
        $this->assertNotEmpty($meta['auto_disabled_at'] ?? null);
        $this->assertSame('consecutive_refresh_failures', $meta['auto_disabled_reason'] ?? null);
    }

    public function test_account_is_not_auto_disabled_for_non_credential_transient_error(): void
    {
        config()->set('observability.token_ops.auto_disable_enabled', true);
        config()->set('observability.token_ops.auto_disable_after_failures', 5);

        $account = SocialAccount::create([
            'user_id' => User::factory()->create()->id,
            'provider' => 'facebook',
            'provider_account_id' => 'fb-no-auto-disable',
            'name' => 'FB No Auto Disable',
            'avatar' => 'https://example.com/fb.jpg',
            'token' => 'token',
            'refresh_token' => 'refresh',
            'metadata' => [
                'token_refresh' => [
                    'consecutive_failures' => 4,
                ],
            ],
            'is_active' => true,
        ]);

        $mock = \Mockery::mock(FacebookService::class);
        $mock->shouldReceive('ensureValidToken')->andThrow(new \Exception('Connection timeout while contacting provider'));
        $this->app->instance(FacebookService::class, $mock);

        $result = app(SocialTokenRefreshService::class)->refreshAccount($account, false, true);

        $this->assertSame('failed', $result['status']);
        $this->assertFalse((bool) ($result['auto_disabled'] ?? false));

        $account->refresh();
        $meta = $account->metadata['token_refresh'] ?? [];
        $this->assertTrue($account->is_active);
        $this->assertSame(5, $meta['consecutive_failures'] ?? null);
        $this->assertArrayNotHasKey('auto_disabled_at', $meta);
    }
}


