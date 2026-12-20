<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\SocialAccount;
use App\Models\Media;
use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostPlatformComplianceTest extends TestCase
{
    use RefreshDatabase;

    protected $user;
    protected $youtubeAccount;
    protected $tiktokAccount;

    protected function setUp(): void
    {
        parent::setUp();

        // Mock TikTok Service to bypass creator info check
        $this->mock(\App\Services\Social\TikTokService::class, function ($mock) {
            $mock->shouldReceive('getCreatorInfo')->andReturn([
                'success' => true,
                'data' => [
                    'can_post' => true,
                    'max_video_post_duration_sec' => 600
                ]
            ]);
        });

        // Mock YouTube Service
        $this->mock(\App\Services\Social\YouTubeService::class);

        $plan = \App\Models\Plan::create([
            'name' => 'Pro Plan',
            'slug' => 'pro',
            'price' => 19.99,
            'features' => ['posts_per_month' => 100],
            'limits' => ['posts_per_month' => 100],
        ]);

        $this->user = User::factory()->create([
            'plan_id' => $plan->id,
            'role' => 'user'
        ]);

        $this->youtubeAccount = SocialAccount::factory()->create([
            'user_id' => $this->user->id,
            'provider' => 'youtube',
            'is_active' => true
        ]);
        $this->tiktokAccount = SocialAccount::factory()->create([
            'user_id' => $this->user->id,
            'provider' => 'tiktok',
            'is_active' => true
        ]);
    }

    public function test_youtube_post_stores_compliance_metadata()
    {
        $payload = [
            'platform_accounts' => [$this->youtubeAccount->id],
            'title' => 'Test Video',
            'content' => 'Test Description',
            'versions' => [
                'youtube' => [
                    'made_for_kids' => true,
                    'category_id' => '20' // Gaming
                ]
            ],
            'status' => 'processing'
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/v1/posts', $payload);

        $response->assertStatus(200);

        $post = Post::first();
        $this->assertTrue($post->versions['youtube']['made_for_kids']);
        $this->assertEquals('20', $post->versions['youtube']['category_id']);
    }

    public function test_youtube_post_applies_compliance_defaults()
    {
        $payload = [
            'platform_accounts' => [$this->youtubeAccount->id],
            'title' => 'Test Default Video',
            'content' => 'Test Description',
            'versions' => [
                'youtube' => [
                    'visibility' => 'private'
                ]
            ],
            'status' => 'processing'
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/v1/posts', $payload);

        $response->assertStatus(200);

        $post = Post::first();
        $this->assertFalse($post->versions['youtube']['made_for_kids']);
        $this->assertEquals('22', $post->versions['youtube']['category_id']);
    }

    public function test_tiktok_post_stores_ai_disclosure_metadata()
    {
        $payload = [
            'platform_accounts' => [$this->tiktokAccount->id],
            'content' => 'AI Generated TikTok',
            'versions' => [
                'tiktok' => [
                    'ai_generated_content' => true,
                    'privacy_level' => 'SELF_ONLY'
                ]
            ],
            'status' => 'processing'
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/v1/posts', $payload);

        if ($response->status() !== 200) {
            dd($response->status(), $response->json());
        }

        $response->assertStatus(200);

        $post = Post::latest()->first();
        $this->assertTrue($post->versions['tiktok']['ai_generated_content']);
    }
}

