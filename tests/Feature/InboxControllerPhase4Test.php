<?php

namespace Tests\Feature;

use App\Models\Comment;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InboxControllerPhase4Test extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected SocialAccount $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->account = SocialAccount::create([
            'user_id' => $this->user->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page_123',
            'name' => 'Test Page',
            'avatar' => 'https://example.com/avatar.jpg',
            'token' => 'test_token',
            'is_active' => true,
        ]);
    }

    public function test_index_returns_comments_and_accounts()
    {
        for ($i = 0; $i < 3; $i++) {
            Comment::create([
                'social_account_id' => $this->account->id,
                'external_id' => 'comment_' . $i,
                'platform' => 'facebook',
                'is_read' => false,
                'is_spam' => false,
                'author_name' => 'User ' . $i,
                'content' => 'Content ' . $i,
                'published_at' => now(),
            ]);
        }

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/inbox');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data',
                'accounts',
                'meta'
            ])
            ->assertJsonCount(3, 'data')
            ->assertJsonFragment(['unread_count' => 3]);
    }

    public function test_index_filters_by_platform()
    {
        Comment::create([
            'social_account_id' => $this->account->id,
            'external_id' => 'fb_1',
            'platform' => 'facebook',
            'author_name' => 'FB User',
            'content' => 'FB Content',
            'published_at' => now(),
        ]);
        Comment::create([
            'social_account_id' => $this->account->id,
            'external_id' => 'ig_1',
            'platform' => 'instagram',
            'author_name' => 'IG User',
            'content' => 'IG Content',
            'published_at' => now(),
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/inbox?platform=facebook');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data');
    }

    public function test_owner_can_mark_as_spam()
    {
        $comment = Comment::create([
            'social_account_id' => $this->account->id,
            'external_id' => 'spam_1',
            'platform' => 'facebook',
            'is_spam' => false,
            'author_name' => 'Spammer',
            'content' => 'Spam content',
            'published_at' => now(),
        ]);

        $response = $this->actingAs($this->user)
            ->postJson("/api/v1/inbox/{$comment->id}/spam");

        $response->assertStatus(200);
        $this->assertTrue($comment->fresh()->is_spam);
    }

    public function test_non_owner_cannot_mark_as_spam()
    {
        $otherUser = User::factory()->create();
        $comment = Comment::create([
            'social_account_id' => $this->account->id,
            'external_id' => 'secure_1',
            'platform' => 'facebook',
            'is_spam' => false,
            'author_name' => 'User',
            'content' => 'Secure content',
            'published_at' => now(),
        ]);

        $response = $this->actingAs($otherUser)
            ->postJson("/api/v1/inbox/{$comment->id}/spam");

        $response->assertStatus(403);
    }
}
