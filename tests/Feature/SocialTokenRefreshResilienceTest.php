<?php

namespace Tests\Feature;

use App\Models\SocialAccount;
use App\Models\SocialApp;
use App\Models\User;
use App\Services\Social\YouTubeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SocialTokenRefreshResilienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_youtube_refresh_uses_previous_secret_fallback_after_rotation(): void
    {
        $user = User::factory()->create();
        $app = SocialApp::create([
            'name' => 'Google OAuth',
            'provider' => 'google',
            'client_id' => 'google-client-id',
            'client_secret' => 'new-secret',
            'previous_client_secret' => 'old-secret',
            'is_active' => true,
        ]);

        $account = SocialAccount::create([
            'user_id' => $user->id,
            'social_app_id' => $app->id,
            'provider' => 'youtube',
            'provider_account_id' => 'yt-channel-1',
            'name' => 'YT',
            'avatar' => 'https://example.com/yt.jpg',
            'token' => 'expired-token',
            'refresh_token' => 'refresh-token-1',
            'token_expires_at' => now()->subMinute(),
            'is_active' => true,
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::sequence()
                ->push(['error' => 'invalid_client'], 401)
                ->push([
                    'access_token' => 'new-access-token',
                    'expires_in' => 3600,
                ], 200),
        ]);

        app(YouTubeService::class)->ensureValidToken($account, true);

        $account->refresh();
        $this->assertSame('new-access-token', $account->token);
        $this->assertTrue($account->token_expires_at->isFuture());

        Http::assertSentCount(2);
    }

    public function test_background_refresh_command_processes_tiktok_without_argument_error(): void
    {
        $user = User::factory()->create();
        $app = SocialApp::create([
            'name' => 'TikTok App',
            'provider' => 'tiktok',
            'client_id' => 'tt-client-id',
            'client_secret' => 'tt-secret',
            'is_active' => true,
        ]);

        $account = SocialAccount::create([
            'user_id' => $user->id,
            'social_app_id' => $app->id,
            'provider' => 'tiktok',
            'provider_account_id' => 'tt-user-1',
            'name' => 'TT',
            'avatar' => 'https://example.com/tt.jpg',
            'token' => 'old-token',
            'refresh_token' => 'tt-refresh-token',
            'token_expires_at' => now()->subMinute(),
            'is_active' => true,
        ]);

        Http::fake([
            'https://open.tiktokapis.com/v2/oauth/token/' => Http::response([
                'access_token' => 'tt-new-token',
                'refresh_token' => 'tt-new-refresh',
                'expires_in' => 86400,
            ], 200),
            'https://graph.facebook.com/*' => Http::response(['ok' => true], 200),
        ]);

        $code = Artisan::call('social-accounts:refresh');
        $this->assertSame(0, $code);

        $this->assertDatabaseHas('social_accounts', [
            'provider' => 'tiktok',
            'provider_account_id' => 'tt-user-1',
            'is_active' => true,
        ]);

        $account->refresh();
        $refreshMeta = $account->metadata['token_refresh'] ?? [];
        $this->assertSame('success', $refreshMeta['last_status'] ?? null);
        $this->assertNotEmpty($refreshMeta['last_attempt_at'] ?? null);
        $this->assertNotEmpty($refreshMeta['last_success_at'] ?? null);
    }

    public function test_background_refresh_command_processes_google_provider_via_youtube_service(): void
    {
        $user = User::factory()->create();
        $app = SocialApp::create([
            'name' => 'Google App',
            'provider' => 'google',
            'client_id' => 'google-client-id',
            'client_secret' => 'google-secret',
            'is_active' => true,
        ]);

        $account = SocialAccount::create([
            'user_id' => $user->id,
            'social_app_id' => $app->id,
            'provider' => 'google',
            'provider_account_id' => 'google-account-1',
            'name' => 'Google Account',
            'avatar' => 'https://example.com/google.jpg',
            'token' => 'old-google-token',
            'refresh_token' => 'google-refresh-token',
            'token_expires_at' => now()->subMinute(),
            'is_active' => true,
        ]);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'google-new-access-token',
                'expires_in' => 3600,
            ], 200),
        ]);

        $code = Artisan::call('social-accounts:refresh');
        $this->assertSame(0, $code);

        $account->refresh();
        $this->assertSame('google-new-access-token', $account->token);
        $refreshMeta = $account->metadata['token_refresh'] ?? [];
        $this->assertSame('success', $refreshMeta['last_status'] ?? null);
    }
}

