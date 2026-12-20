<?php

namespace Tests\Feature;

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LiveCapabilitiesTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_fetch_global_live_capabilities(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'user']));

        $this->getJson('/api/v1/live/capabilities')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'success',
                'data' => [
                    'youtube' => ['supported', 'chat_supported', 'ready', 'mode', 'requirements'],
                    'facebook' => ['supported', 'chat_supported', 'ready', 'mode', 'requirements'],
                    'instagram' => ['supported', 'chat_supported', 'ready', 'mode', 'requirements'],
                    'tiktok' => ['supported', 'chat_supported', 'ready', 'mode', 'requirements', 'api_configured'],
                ],
            ]);
    }

    public function test_account_capabilities_include_manual_rtmp_mode_for_tiktok(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        Sanctum::actingAs($user);

        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'tiktok',
            'provider_account_id' => 'tt-live-1',
            'name' => 'TikTok Live',
            'avatar' => 'https://example.com/tt.jpg',
            'token' => 'token',
            'refresh_token' => 'refresh',
            'is_active' => true,
            'metadata' => [
                'live_server_url' => 'rtmp://live.example.com/app',
                'live_stream_key' => 'stream-key',
            ],
        ]);

        $this->getJson("/api/v1/live/capabilities?account_id={$account->id}")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('provider', 'tiktok')
            ->assertJsonPath('data.tiktok.mode', 'manual_rtmp')
            ->assertJsonPath('data.tiktok.ready', true)
            ->assertJsonPath('data.tiktok.manual_rtmp.has_credentials', true);
    }

    public function test_user_can_save_tiktok_manual_rtmp_credentials(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        Sanctum::actingAs($user);

        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'tiktok',
            'provider_account_id' => 'tt-live-2',
            'name' => 'TikTok Live',
            'avatar' => 'https://example.com/tt2.jpg',
            'token' => 'token',
            'refresh_token' => 'refresh',
            'is_active' => true,
            'metadata' => [],
        ]);

        $this->putJson('/api/v1/live/tiktok-rtmp', [
            'account_id' => $account->id,
            'live_server_url' => 'rtmp://push.tiktoklive.com/live',
            'live_stream_key' => 'abc123',
            'live_share_url' => 'https://www.tiktok.com/live/example',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.account_id', $account->id)
            ->assertJsonPath('data.live_server_url', 'rtmp://push.tiktoklive.com/live')
            ->assertJsonPath('data.has_stream_key', true);

        $this->assertDatabaseHas('social_accounts', [
            'id' => $account->id,
        ]);

        $account->refresh();
        $this->assertSame('rtmp://push.tiktoklive.com/live', $account->metadata['live_server_url'] ?? null);
        $this->assertSame('abc123', $account->metadata['live_stream_key'] ?? null);
        $this->assertSame('rtmp://push.tiktoklive.com/live/abc123', $account->metadata['live_stream_url'] ?? null);
    }

    public function test_save_tiktok_manual_rtmp_credentials_rejects_non_tiktok_account(): void
    {
        $user = User::factory()->create(['role' => 'user']);
        Sanctum::actingAs($user);

        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'youtube',
            'provider_account_id' => 'yt-live-2',
            'name' => 'YouTube Live',
            'avatar' => 'https://example.com/yt.jpg',
            'token' => 'token',
            'refresh_token' => 'refresh',
            'is_active' => true,
        ]);

        $this->putJson('/api/v1/live/tiktok-rtmp', [
            'account_id' => $account->id,
            'live_server_url' => 'rtmp://push.tiktoklive.com/live',
            'live_stream_key' => 'abc123',
        ])->assertStatus(422);
    }
}
