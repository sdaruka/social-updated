<?php

namespace Tests\Feature;

use App\Jobs\PublishPostJob;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Social\FacebookPlatform;
use App\Services\Social\SocialPlatformFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class PublishPostJobRefactorTest extends TestCase
{
    use RefreshDatabase;

    public function test_factory_throws_for_unsupported_provider(): void
    {
        $user = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'unknown_provider',
            'provider_account_id' => 'unknown_1',
            'name' => 'Unknown',
            'avatar' => 'https://example.com/a.png',
            'token' => 'token',
            'is_active' => true,
        ]);

        $this->expectException(\InvalidArgumentException::class);
        SocialPlatformFactory::create($account);
    }

    public function test_publish_post_job_uses_platform_factory_and_marks_post_published(): void
    {
        $user = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'facebook',
            'provider_account_id' => 'fb_page_1',
            'name' => 'FB Page',
            'avatar' => 'https://example.com/fb.png',
            'token' => 'token',
            'is_active' => true,
        ]);

        $post = Post::create([
            'user_id' => $user->id,
            'status' => 'processing',
            'platforms' => ['facebook'],
            'platform_accounts' => [$account->id],
            'content' => ['content' => 'Hello world'],
            'results' => [],
        ]);

        $platformMock = Mockery::mock(FacebookPlatform::class);
        $platformMock->shouldReceive('publishPost')
            ->once()
            ->withArgs(function (SocialAccount $argAccount, Post $argPost) use ($account, $post) {
                return $argAccount->id === $account->id && $argPost->id === $post->id;
            })
            ->andReturn([
                'success' => true,
                'data' => [
                    'id' => 'fb_post_123',
                    'url' => 'https://facebook.com/fb_post_123',
                ],
            ]);
        $this->app->instance(FacebookPlatform::class, $platformMock);

        (new PublishPostJob($post, $account))->handle();

        $post->refresh();

        $this->assertSame('published', $post->status);
        $this->assertSame('fb_post_123', data_get($post->results, "facebook.{$account->id}.id"));
    }

    public function test_publish_post_job_gracefully_returns_on_unsupported_provider(): void
    {
        $user = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'unsupported_platform',
            'provider_account_id' => 'x_1',
            'name' => 'Unsupported',
            'avatar' => 'https://example.com/x.png',
            'token' => 'token',
            'is_active' => true,
        ]);

        $post = Post::create([
            'user_id' => $user->id,
            'status' => 'processing',
            'platforms' => ['unsupported_platform'],
            'platform_accounts' => [$account->id],
            'content' => ['content' => 'Hello world'],
            'results' => [],
        ]);

        (new PublishPostJob($post, $account))->handle();

        $post->refresh();
        $this->assertSame('processing', $post->status);
        $this->assertSame([], $post->results ?? []);
    }
}
