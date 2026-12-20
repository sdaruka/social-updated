<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ThirdPartyErrorEnvelopeTest extends TestCase
{
    use RefreshDatabase;

    public function test_inbox_reply_unsupported_provider_returns_standard_error_envelope(): void
    {
        $user = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'linkedin',
            'provider_account_id' => 'li_1',
            'name' => 'LinkedIn Account',
            'avatar' => 'https://example.com/li.jpg',
            'token' => 'token',
            'is_active' => true,
        ]);

        $comment = Comment::create([
            'social_account_id' => $account->id,
            'external_id' => 'c_li_1',
            'platform' => 'linkedin',
            'author_name' => 'Lead',
            'content' => 'Hello',
            'published_at' => now(),
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson("/api/v1/inbox/{$comment->id}/reply", [
            'content' => 'Thanks',
        ]);

        $response->assertStatus(400)
            ->assertJsonPath('success', false)
            ->assertJsonPath('provider', 'linkedin')
            ->assertJsonPath('error_code', 'THIRD_PARTY_UNSUPPORTED')
            ->assertJsonPath('retryable', false);
    }

    public function test_media_import_list_unsupported_provider_returns_standard_error_envelope(): void
    {
        $user = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'linkedin',
            'provider_account_id' => 'li_2',
            'name' => 'LinkedIn Account 2',
            'avatar' => 'https://example.com/li2.jpg',
            'token' => 'token',
            'is_active' => true,
        ]);

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/v1/media/import/list?account_id=' . $account->id);

        $response->assertStatus(400)
            ->assertJsonPath('success', false)
            ->assertJsonPath('provider', 'linkedin')
            ->assertJsonPath('error_code', 'THIRD_PARTY_UNSUPPORTED')
            ->assertJsonPath('retryable', false);
    }
}

