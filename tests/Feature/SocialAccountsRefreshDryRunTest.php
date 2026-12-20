<?php

namespace Tests\Feature;

use App\Models\SocialAccount;
use App\Models\SocialApp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class SocialAccountsRefreshDryRunTest extends TestCase
{
    use RefreshDatabase;

    public function test_dry_run_does_not_mutate_tokens_or_metadata(): void
    {
        $user = User::factory()->create();
        $app = SocialApp::create([
            'name' => 'Google OAuth',
            'provider' => 'google',
            'client_id' => 'google-client-id',
            'client_secret' => 'google-secret',
            'is_active' => true,
        ]);

        $account = SocialAccount::create([
            'user_id' => $user->id,
            'social_app_id' => $app->id,
            'provider' => 'youtube',
            'provider_account_id' => 'yt-dry-run',
            'name' => 'YT DryRun',
            'avatar' => 'https://example.com/yt.jpg',
            'token' => 'old-access-token',
            'refresh_token' => 'refresh-token',
            'token_expires_at' => now()->addHour(),
            'metadata' => ['existing' => 'value'],
            'is_active' => true,
        ]);

        $beforeUpdatedAt = $account->updated_at?->toIso8601String();

        $code = Artisan::call('social-accounts:refresh', ['--dry-run' => true]);
        $this->assertSame(0, $code);

        $account->refresh();
        $this->assertSame('old-access-token', $account->token);
        $this->assertSame('value', $account->metadata['existing'] ?? null);
        $this->assertArrayNotHasKey('token_refresh', $account->metadata ?? []);
        $this->assertSame($beforeUpdatedAt, $account->updated_at?->toIso8601String());
    }
}

