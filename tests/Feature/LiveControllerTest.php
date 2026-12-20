<?php

namespace Tests\Feature;

use App\Jobs\LiveStreamJob;
use App\Models\Comment;
use App\Models\LiveBroadcast;
use App\Models\SocialAccount;
use App\Models\SocialApp;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LiveControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_returns_only_accessible_broadcast_history(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $ownerAccount = SocialAccount::create([
            'user_id' => $owner->id,
            'provider' => 'youtube',
            'provider_account_id' => 'yt_owner_page',
            'name' => 'Owner YouTube',
            'avatar' => 'https://example.com/owner.jpg',
            'token' => 'owner-token',
            'is_active' => true,
        ]);

        $otherAccount = SocialAccount::create([
            'user_id' => $otherUser->id,
            'provider' => 'facebook',
            'provider_account_id' => 'fb_other_page',
            'name' => 'Other Facebook',
            'avatar' => 'https://example.com/other.jpg',
            'token' => 'other-token',
            'is_active' => true,
        ]);

        LiveBroadcast::create([
            'user_id' => $owner->id,
            'social_account_id' => $ownerAccount->id,
            'provider' => 'youtube',
            'mode' => 'webcam',
            'title' => 'Owner Live',
            'broadcast_id' => 'owner_live_1',
            'status' => 'live',
            'started_at' => now()->subMinutes(5),
        ]);

        LiveBroadcast::create([
            'user_id' => $otherUser->id,
            'social_account_id' => $otherAccount->id,
            'provider' => 'facebook',
            'mode' => 'playlist',
            'title' => 'Other Live',
            'broadcast_id' => 'other_live_1',
            'status' => 'live',
            'started_at' => now()->subMinutes(3),
        ]);

        Sanctum::actingAs($owner);

        $response = $this->getJson('/api/v1/live');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.broadcast_id', 'owner_live_1')
            ->assertJsonPath('data.0.title', 'Owner Live');
    }

    public function test_end_broadcast_marks_history_as_ended_for_facebook(): void
    {
        $user = User::factory()->create();

        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'facebook',
            'provider_account_id' => 'fb_page_1001',
            'name' => 'Owner Facebook',
            'avatar' => 'https://example.com/fb.jpg',
            'token' => 'facebook-token',
            'is_active' => true,
        ]);

        LiveBroadcast::create([
            'user_id' => $user->id,
            'social_account_id' => $account->id,
            'provider' => 'facebook',
            'mode' => 'playlist',
            'title' => 'Running Stream',
            'broadcast_id' => 'fb_live_987',
            'status' => 'live',
            'started_at' => now()->subMinutes(10),
        ]);

        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['success' => true], 200),
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/live/end', [
            'broadcast_id' => 'fb_live_987',
            'account_id' => $account->id,
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('live_broadcasts', [
            'social_account_id' => $account->id,
            'broadcast_id' => 'fb_live_987',
            'status' => 'ended',
        ]);
    }

    public function test_tiktok_live_create_returns_501_not_supported(): void
    {
        $user = User::factory()->create();

        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'tiktok',
            'provider_account_id' => 'tt_live_123',
            'name' => 'Owner TikTok',
            'avatar' => 'https://example.com/tt.jpg',
            'token' => 'tiktok-token',
            'is_active' => true,
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/live/broadcast', [
            'account_id' => $account->id,
            'title' => 'TikTok Live Test',
            'description' => 'Not supported path',
        ]);

        $response->assertStatus(501)
            ->assertJsonPath('success', false);
    }

    public function test_instagram_live_create_uses_manual_rtmp_credentials(): void
    {
        $user = User::factory()->create();

        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'instagram',
            'provider_account_id' => 'ig_live_321',
            'name' => 'Owner Instagram',
            'avatar' => 'https://example.com/ig.jpg',
            'token' => 'instagram-token',
            'is_active' => true,
            'metadata' => [
                'live_stream_url' => 'rtmp://live-upload.instagram.com/rtmp/ig_stream_key_123',
                'live_share_url' => 'https://instagram.com/live/test',
            ],
        ]);

        Sanctum::actingAs($user);

        Http::fake([
            'https://graph.facebook.com/*' => Http::response(['error' => 'missing permission'], 403),
        ]);

        $response = $this->postJson('/api/v1/live/broadcast', [
            'account_id' => $account->id,
            'title' => 'IG Live Test',
            'description' => 'Manual stream key flow',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true);
        $this->assertStringContainsString('instagram', (string) $response->json('broadcast_id'));
    }

    public function test_tiktok_live_create_uses_manual_rtmp_credentials(): void
    {
        $user = User::factory()->create();

        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'tiktok',
            'provider_account_id' => 'tt_live_777',
            'name' => 'Owner TikTok Manual',
            'avatar' => 'https://example.com/tt2.jpg',
            'token' => 'tiktok-token',
            'is_active' => true,
            'metadata' => [
                'live_server_url' => 'rtmp://push.tiktoklive.com/live',
                'live_stream_key' => 'tt_key_abc',
            ],
        ]);

        Sanctum::actingAs($user);
        $response = $this->postJson('/api/v1/live/broadcast', [
            'account_id' => $account->id,
            'title' => 'TT Live Manual',
            'description' => 'Manual stream key flow',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true);
        $this->assertStringContainsString('tiktok', (string) $response->json('broadcast_id'));
    }

    public function test_webcam_browser_mode_returns_501_when_whip_not_configured(): void
    {
        config()->set('live.webcam.whip.enabled', false);
        config()->set('live.webcam.whip.endpoint', '');

        $user = User::factory()->create();

        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'tiktok',
            'provider_account_id' => 'tt_live_browser_mode',
            'name' => 'TikTok Browser Mode',
            'avatar' => 'https://example.com/tiktok_browser.jpg',
            'token' => 'tiktok-token',
            'is_active' => true,
            'metadata' => [
                'live_server_url' => 'rtmp://push.tiktoklive.com/live',
                'live_stream_key' => 'browser_mode_key',
                'live_id' => 'tiktok_manual_browser_mode',
            ],
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/live/broadcast', [
            'account_id' => $account->id,
            'title' => 'Browser WHIP Mode',
            'description' => 'should fail if whip not configured',
            'publish_mode' => 'browser_whip',
        ]);

        $response->assertStatus(501)
            ->assertJsonPath('success', false);
    }

    public function test_playlist_stream_can_multicast_to_multiple_accounts(): void
    {
        Bus::fake();

        $user = User::factory()->create();

        $primaryAccount = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'tiktok',
            'provider_account_id' => 'tt_live_primary',
            'name' => 'Primary TikTok',
            'avatar' => 'https://example.com/tt_primary.jpg',
            'token' => 'tiktok-token-primary',
            'is_active' => true,
            'metadata' => [
                'live_server_url' => 'rtmp://push.tiktoklive.com/live',
                'live_stream_key' => 'primary_key',
                'live_id' => 'tiktok_manual_primary',
            ],
        ]);

        $mirrorAccount = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'tiktok',
            'provider_account_id' => 'tt_live_mirror',
            'name' => 'Mirror TikTok',
            'avatar' => 'https://example.com/tt_mirror.jpg',
            'token' => 'tiktok-token-mirror',
            'is_active' => true,
            'metadata' => [
                'live_server_url' => 'rtmp://push.tiktoklive.com/live',
                'live_stream_key' => 'mirror_key',
                'live_id' => 'tiktok_manual_mirror',
            ],
        ]);

        $media = \App\Models\Media::create([
            'user_id' => $user->id,
            'filename' => 'video-multicast.mp4',
            'type' => 'video',
            'path' => 'media/u/video-multicast.mp4',
            'url' => 'https://example.com/media/u/video-multicast.mp4',
            'size' => 1024,
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/live/playlist', [
            'account_id' => $primaryAccount->id,
            'mirror_account_ids' => [$mirrorAccount->id],
            'title' => 'Multicast playlist',
            'description' => 'fan-out',
            'should_loop' => false,
            'media_ids' => [$media->id],
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('destinations_count', 2)
            ->assertJsonPath('destinations.0.is_primary', true)
            ->assertJsonPath('destinations.1.is_primary', false);

        Bus::assertDispatched(LiveStreamJob::class, function (LiveStreamJob $job) use ($primaryAccount, $mirrorAccount) {
            return count($job->rtmpUrls) === 2
                && in_array($primaryAccount->id, $job->accountIds, true)
                && in_array($mirrorAccount->id, $job->accountIds, true);
        });

        $this->assertDatabaseHas('live_broadcasts', [
            'social_account_id' => $primaryAccount->id,
            'broadcast_id' => 'tiktok_manual_primary',
            'status' => 'live',
        ]);
        $this->assertDatabaseHas('live_broadcasts', [
            'social_account_id' => $mirrorAccount->id,
            'broadcast_id' => 'tiktok_manual_mirror',
            'status' => 'live',
        ]);
    }

    public function test_end_broadcast_ends_all_multicast_destinations_in_group(): void
    {
        $user = User::factory()->create();

        $primaryAccount = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'tiktok',
            'provider_account_id' => 'tt_live_primary',
            'name' => 'Primary TikTok',
            'avatar' => 'https://example.com/tt_primary.jpg',
            'token' => 'tiktok-token-primary',
            'is_active' => true,
        ]);

        $mirrorAccount = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'tiktok',
            'provider_account_id' => 'tt_live_mirror',
            'name' => 'Mirror TikTok',
            'avatar' => 'https://example.com/tt_mirror.jpg',
            'token' => 'tiktok-token-mirror',
            'is_active' => true,
        ]);

        $groupId = 'group-test-123';
        LiveBroadcast::create([
            'user_id' => $user->id,
            'social_account_id' => $primaryAccount->id,
            'provider' => 'tiktok',
            'mode' => 'playlist',
            'title' => 'Primary Live',
            'broadcast_id' => 'tiktok_manual_primary',
            'status' => 'live',
            'started_at' => now()->subMinutes(4),
            'meta' => ['multicast_group_id' => $groupId],
        ]);
        LiveBroadcast::create([
            'user_id' => $user->id,
            'social_account_id' => $mirrorAccount->id,
            'provider' => 'tiktok',
            'mode' => 'playlist',
            'title' => 'Mirror Live',
            'broadcast_id' => 'tiktok_manual_mirror',
            'status' => 'live',
            'started_at' => now()->subMinutes(4),
            'meta' => ['multicast_group_id' => $groupId],
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/live/end', [
            'broadcast_id' => 'tiktok_manual_primary',
            'account_id' => $primaryAccount->id,
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('ended_count', 2);

        $this->assertDatabaseHas('live_broadcasts', [
            'social_account_id' => $primaryAccount->id,
            'broadcast_id' => 'tiktok_manual_primary',
            'status' => 'ended',
        ]);
        $this->assertDatabaseHas('live_broadcasts', [
            'social_account_id' => $mirrorAccount->id,
            'broadcast_id' => 'tiktok_manual_mirror',
            'status' => 'ended',
        ]);
    }

    public function test_create_whip_session_proxies_offer_and_returns_answer(): void
    {
        config()->set('live.webcam.whip.enabled', true);
        config()->set('live.webcam.whip.endpoint', 'https://whip.example.com/endpoint');
        config()->set('live.webcam.whip.token', 'test-whip-token');
        config()->set('live.webcam.whip.rtmp_target_header', 'X-RTMP-URL');
        config()->set('live.webcam.whip.stream_id_header', 'X-Stream-ID');
        config()->set('live.webcam.whip.provider_header', 'X-Live-Provider');

        $user = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'facebook',
            'provider_account_id' => 'fb_whip_account',
            'name' => 'Facebook WHIP',
            'avatar' => 'https://example.com/fb_whip.jpg',
            'token' => 'facebook-token',
            'is_active' => true,
        ]);

        LiveBroadcast::create([
            'user_id' => $user->id,
            'social_account_id' => $account->id,
            'provider' => 'facebook',
            'mode' => 'webcam',
            'title' => 'WHIP Live',
            'broadcast_id' => 'fb_live_whip_1',
            'server_url' => 'rtmps://live-api-s.facebook.com:443/rtmp',
            'stream_key' => 'test_stream_key',
            'status' => 'live',
            'started_at' => now()->subMinutes(1),
        ]);

        Http::fake([
            'https://whip.example.com/endpoint' => Http::response(
                "v=0\r\no=- 0 0 IN IP4 127.0.0.1\r\ns=WHIP\r\n",
                201,
                ['Location' => '/resource/abc123']
            ),
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/live/whip/session', [
            'account_id' => $account->id,
            'broadcast_id' => 'fb_live_whip_1',
            'offer_sdp' => "v=0\r\no=- 1 1 IN IP4 127.0.0.1\r\ns=Offer\r\n",
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('resource_url', 'https://whip.example.com/resource/abc123');

        $broadcast = LiveBroadcast::query()
            ->where('social_account_id', $account->id)
            ->where('broadcast_id', 'fb_live_whip_1')
            ->latest('id')
            ->first();
        $this->assertNotNull($broadcast);
        $this->assertSame('https://whip.example.com/resource/abc123', data_get($broadcast->meta, 'whip_resource_url'));
        $this->assertSame('browser_whip', data_get($broadcast->meta, 'publish_mode'));

        Http::assertSent(function (\Illuminate\Http\Client\Request $request) {
            return $request->url() === 'https://whip.example.com/endpoint'
                && ($request->headers()['Authorization'][0] ?? null) === 'Bearer test-whip-token'
                && ($request->headers()['X-RTMP-URL'][0] ?? null) === 'rtmps://live-api-s.facebook.com:443/rtmp/test_stream_key'
                && ($request->headers()['X-Stream-ID'][0] ?? null) === 'fb_live_whip_1'
                && ($request->headers()['X-Live-Provider'][0] ?? null) === 'facebook';
        });
    }

    public function test_end_broadcast_closes_whip_session_when_resource_is_present(): void
    {
        config()->set('live.webcam.whip.enabled', true);
        config()->set('live.webcam.whip.endpoint', 'https://whip.example.com/endpoint');

        $user = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'tiktok',
            'provider_account_id' => 'tt_whip_end_account',
            'name' => 'TikTok WHIP End',
            'avatar' => 'https://example.com/tt_whip_end.jpg',
            'token' => 'tiktok-token',
            'is_active' => true,
        ]);

        LiveBroadcast::create([
            'user_id' => $user->id,
            'social_account_id' => $account->id,
            'provider' => 'tiktok',
            'mode' => 'webcam',
            'title' => 'WHIP End',
            'broadcast_id' => 'tiktok_manual_whip_end',
            'server_url' => 'rtmp://push.tiktoklive.com/live',
            'stream_key' => 'whip_end_key',
            'status' => 'live',
            'started_at' => now()->subMinutes(2),
            'meta' => [
                'publish_mode' => 'browser_whip',
                'whip_resource_url' => 'https://whip.example.com/resource/end-123',
            ],
        ]);

        Http::fake([
            'https://whip.example.com/resource/end-123' => Http::response('', 204),
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/live/end', [
            'broadcast_id' => 'tiktok_manual_whip_end',
            'account_id' => $account->id,
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true);

        Http::assertSent(function (\Illuminate\Http\Client\Request $request) {
            return $request->method() === 'DELETE'
                && $request->url() === 'https://whip.example.com/resource/end-123';
        });

        $ended = LiveBroadcast::query()
            ->where('social_account_id', $account->id)
            ->where('broadcast_id', 'tiktok_manual_whip_end')
            ->latest('id')
            ->first();
        $this->assertNotNull($ended);
        $this->assertNull(data_get($ended->meta, 'whip_resource_url'));
    }

    public function test_facebook_live_create_returns_403_when_required_meta_scope_missing(): void
    {
        config()->set('services.facebook.client_id', 'fb-app-id');
        config()->set('services.facebook.client_secret', 'fb-app-secret');

        $user = User::factory()->create();

        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'facebook',
            'provider_account_id' => 'fb_page_scope_test',
            'name' => 'Owner Facebook',
            'avatar' => 'https://example.com/fb_scope.jpg',
            'token' => 'facebook-page-token',
            'is_active' => true,
        ]);

        Sanctum::actingAs($user);

        Http::fake([
            'https://graph.facebook.com/*/debug_token*' => Http::response([
                'data' => [
                    'is_valid' => true,
                    'scopes' => ['pages_show_list'],
                ],
            ], 200),
            'https://graph.facebook.com/*' => Http::response(['id' => 'should_not_be_called'], 200),
        ]);

        $response = $this->postJson('/api/v1/live/broadcast', [
            'account_id' => $account->id,
            'title' => 'FB Live Scope Check',
            'description' => 'Expect missing scope error',
        ]);

        $response->assertStatus(403)
            ->assertJsonPath('success', false);

        $this->assertStringContainsString(
            'Missing Meta permissions',
            (string) $response->json('error')
        );
    }

    public function test_facebook_live_scope_preflight_uses_bound_social_app_credentials(): void
    {
        config()->set('services.facebook.client_id', 'env-client-id');
        config()->set('services.facebook.client_secret', 'env-client-secret');

        $socialApp = SocialApp::create([
            'name' => 'Meta Primary',
            'provider' => 'facebook',
            'client_id' => 'db-client-id',
            'client_secret' => 'db-client-secret',
            'is_active' => true,
        ]);

        $user = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $user->id,
            'social_app_id' => $socialApp->id,
            'provider' => 'facebook',
            'provider_account_id' => 'fb_page_bound_app',
            'name' => 'Owner Facebook',
            'avatar' => 'https://example.com/fb_bound.jpg',
            'token' => 'facebook-page-token',
            'is_active' => true,
        ]);

        Sanctum::actingAs($user);

        Http::fake([
            'https://graph.facebook.com/*/debug_token*' => Http::response([
                'data' => [
                    'is_valid' => true,
                    'scopes' => ['pages_show_list', 'pages_manage_posts'],
                ],
            ], 200),
            'https://graph.facebook.com/*/live_videos' => Http::response([
                'id' => 'fb_live_bound_1',
                'stream_url' => 'rtmps://live-api-s.facebook.com:443/rtmp/abc123',
            ], 200),
            'https://graph.facebook.com/*' => Http::response(['ok' => true], 200),
        ]);

        $response = $this->postJson('/api/v1/live/broadcast', [
            'account_id' => $account->id,
            'title' => 'FB Live Bound App',
            'description' => 'Credential binding test',
        ]);

        $response->assertOk()->assertJsonPath('success', true);

        Http::assertSent(function (\Illuminate\Http\Client\Request $request) {
            if (!str_contains($request->url(), '/debug_token')) {
                return false;
            }

            return ($request->data()['access_token'] ?? null) === 'db-client-id|db-client-secret';
        });
    }

    public function test_facebook_live_chat_reads_synced_inbox_comments_for_active_broadcast(): void
    {
        $user = User::factory()->create();

        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'facebook',
            'provider_account_id' => 'fb_page_4001',
            'name' => 'Owner Facebook',
            'avatar' => 'https://example.com/fb_chat.jpg',
            'token' => 'facebook-token',
            'is_active' => true,
        ]);

        Comment::create([
            'social_account_id' => $account->id,
            'external_id' => 'fb_comment_1',
            'external_post_id' => 'live_123',
            'author_name' => 'Viewer One',
            'content' => 'First comment',
            'platform' => 'facebook',
            'published_at' => now(),
        ]);

        Comment::create([
            'social_account_id' => $account->id,
            'external_id' => 'fb_comment_2',
            'external_post_id' => 'fb_page_4001_live_123',
            'author_name' => 'Viewer Two',
            'content' => 'Second comment',
            'platform' => 'facebook',
            'published_at' => now(),
        ]);

        Comment::create([
            'social_account_id' => $account->id,
            'external_id' => 'fb_comment_other',
            'external_post_id' => 'another_live',
            'author_name' => 'Other Viewer',
            'content' => 'Should not appear',
            'platform' => 'facebook',
            'published_at' => now(),
        ]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/v1/live/chat?account_id=' . $account->id . '&broadcast_id=live_123');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(2, 'messages')
            ->assertJsonPath('messages.0.snippet.displayMessage', 'First comment')
            ->assertJsonPath('messages.1.snippet.displayMessage', 'Second comment');

        $cursor = $response->json('nextPageToken');

        $this->getJson('/api/v1/live/chat?account_id=' . $account->id . '&broadcast_id=live_123&page_token=' . $cursor)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(0, 'messages');
    }

    public function test_facebook_live_chat_falls_back_to_stream_window_when_post_id_shape_differs(): void
    {
        $user = User::factory()->create();

        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'facebook',
            'provider_account_id' => 'fb_page_5001',
            'name' => 'Owner Facebook',
            'avatar' => 'https://example.com/fb_chat_2.jpg',
            'token' => 'facebook-token',
            'is_active' => true,
        ]);

        LiveBroadcast::create([
            'user_id' => $user->id,
            'social_account_id' => $account->id,
            'provider' => 'facebook',
            'mode' => 'playlist',
            'title' => 'Running Stream',
            'broadcast_id' => 'live_abc',
            'status' => 'live',
            'started_at' => now()->subMinutes(3),
        ]);

        // Simulate webhook value not matching broadcast_id formats exactly.
        Comment::create([
            'social_account_id' => $account->id,
            'external_id' => 'fb_comment_weird',
            'external_post_id' => 'unexpected_post_shape',
            'author_name' => 'Viewer',
            'content' => 'Fallback comment',
            'platform' => 'facebook',
            'published_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($user);

        $this->getJson('/api/v1/live/chat?account_id=' . $account->id . '&broadcast_id=live_abc')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.snippet.displayMessage', 'Fallback comment');
    }
}
