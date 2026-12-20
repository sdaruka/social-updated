<?php

namespace Tests\Feature;

use App\Jobs\RefreshAccountStats;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Social\FacebookService;
use App\Services\Social\TikTokService;
use App\Services\Social\YouTubeService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class RefreshAccountStatsHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_marks_account_for_reconnect_on_token_decrypt_failure(): void
    {
        $user = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'facebook',
            'provider_account_id' => 'fb-hardening-1',
            'name' => 'FB Account',
            'avatar' => 'https://example.com/fb.jpg',
            'token' => 'token',
            'refresh_token' => 'refresh',
            'is_active' => true,
        ]);

        $facebookService = Mockery::mock(FacebookService::class);
        $facebookService->shouldReceive('getPageStats')
            ->once()
            ->andThrow(new DecryptException('The payload is invalid.'));

        $job = new RefreshAccountStats($user->id);
        $job->handle(
            Mockery::mock(TikTokService::class),
            Mockery::mock(YouTubeService::class),
            $facebookService
        );

        $account->refresh();
        $this->assertFalse($account->is_active);
        $this->assertTrue((bool) ($account->metadata['reconnect_required'] ?? false));
        $this->assertSame('token_decrypt_failed', $account->metadata['reconnect_reason'] ?? null);
        $this->assertSame('failed', $account->metadata['token_refresh']['last_status'] ?? null);
    }

    public function test_job_skips_inactive_accounts_to_avoid_repeated_noise(): void
    {
        $user = User::factory()->create();

        SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'facebook',
            'provider_account_id' => 'fb-active-1',
            'name' => 'FB Active',
            'avatar' => 'https://example.com/fb.jpg',
            'token' => 'token',
            'refresh_token' => 'refresh',
            'is_active' => true,
        ]);

        $inactive = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'facebook',
            'provider_account_id' => 'fb-inactive-1',
            'name' => 'FB Inactive',
            'avatar' => 'https://example.com/fb.jpg',
            'token' => 'token',
            'refresh_token' => 'refresh',
            'is_active' => false,
            'metadata' => ['marker' => 'inactive'],
        ]);

        $facebookService = Mockery::mock(FacebookService::class);
        $facebookService->shouldReceive('getPageStats')
            ->once()
            ->andReturn([
                'success' => true,
                'data' => ['fan_count' => 123],
            ]);

        $job = new RefreshAccountStats($user->id);
        $job->handle(
            Mockery::mock(TikTokService::class),
            Mockery::mock(YouTubeService::class),
            $facebookService
        );

        $inactive->refresh();
        $this->assertSame('inactive', $inactive->metadata['marker'] ?? null);
    }
}



