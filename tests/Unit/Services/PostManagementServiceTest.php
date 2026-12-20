<?php

namespace Tests\Unit\Services;

use App\Jobs\PublishPostJob;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\PostManagementService;
use App\Services\Social\FacebookService;
use App\Services\Social\TikTokService;
use App\Services\Social\YouTubeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Mockery;
use Tests\TestCase;

class PostManagementServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_parse_stats_returns_defaults_for_non_array_input(): void
    {
        $service = $this->makeService();

        $stats = $service->parseStats('invalid');

        $this->assertSame([
            'views' => 0,
            'likes' => 0,
            'comments' => 0,
            'shares' => 0,
            'updated_at' => null,
        ], $stats);
    }

    public function test_parse_stats_maps_modern_and_legacy_keys(): void
    {
        $service = $this->makeService();

        $modern = $service->parseStats([
            'stats' => [
                'viewCount' => '15',
                'like_count' => '7',
                'commentCount' => 3,
                'share_count' => 2,
                'updated_at' => '2026-02-26 12:00:00',
            ],
        ]);

        $legacy = $service->parseStats([
            'play_count' => '99',
            'likes' => 11,
            'comments' => 5,
            'shares' => 4,
        ]);

        $this->assertSame(15, $modern['views']);
        $this->assertSame(7, $modern['likes']);
        $this->assertSame(3, $modern['comments']);
        $this->assertSame(2, $modern['shares']);
        $this->assertSame('2026-02-26 12:00:00', $modern['updated_at']);

        $this->assertSame(99, $legacy['views']);
        $this->assertSame(11, $legacy['likes']);
        $this->assertSame(5, $legacy['comments']);
        $this->assertSame(4, $legacy['shares']);
    }

    public function test_retry_post_with_specific_account_dispatches_single_job_and_clears_account_error(): void
    {
        Bus::fake();

        $user = User::factory()->create();
        $accountA = SocialAccount::factory()->create([
            'user_id' => $user->id,
            'provider' => 'youtube',
            'name' => 'Channel A',
        ]);
        $accountB = SocialAccount::factory()->create([
            'user_id' => $user->id,
            'provider' => 'youtube',
            'name' => 'Channel B',
        ]);

        $post = Post::factory()->create([
            'user_id' => $user->id,
            'status' => 'failed',
            'platform_accounts' => [$accountA->id, $accountB->id],
            'results' => [
                'errors' => [
                    "youtube (Channel A): API timeout",
                    "youtube (Channel B): Invalid token",
                ],
            ],
        ]);

        $service = $this->makeService();
        $service->retryPost($post, $accountA->id);

        $post->refresh();

        Bus::assertDispatchedTimes(PublishPostJob::class, 1);
        Bus::assertDispatched(PublishPostJob::class, function (PublishPostJob $job) use ($accountA) {
            $property = new \ReflectionProperty($job, 'account');
            $property->setAccessible(true);
            /** @var SocialAccount $jobAccount */
            $jobAccount = $property->getValue($job);

            return (int) $jobAccount->id === (int) $accountA->id;
        });

        $this->assertSame('processing', $post->status);
        $this->assertSame(['errors' => ["youtube (Channel B): Invalid token"]], $post->results);
    }

    public function test_retry_post_without_account_skips_already_published_accounts(): void
    {
        Bus::fake();

        $user = User::factory()->create();
        $published = SocialAccount::factory()->create([
            'user_id' => $user->id,
            'provider' => 'youtube',
            'name' => 'Published Channel',
        ]);
        $failed = SocialAccount::factory()->create([
            'user_id' => $user->id,
            'provider' => 'youtube',
            'name' => 'Failed Channel',
        ]);

        $post = Post::factory()->create([
            'user_id' => $user->id,
            'status' => 'failed',
            'platform_accounts' => [$published->id, $failed->id],
            'results' => [
                'youtube' => [
                    $published->id => ['id' => 'video_123'],
                ],
                'errors' => ['youtube (Failed Channel): Upload failed'],
                'job_error' => 'Transient worker crash',
                'failed_at' => now()->toDateTimeString(),
            ],
        ]);

        $service = $this->makeService();
        $service->retryPost($post);

        $post->refresh();

        Bus::assertDispatchedTimes(PublishPostJob::class, 1);
        Bus::assertDispatched(PublishPostJob::class, function (PublishPostJob $job) use ($failed) {
            $property = new \ReflectionProperty($job, 'account');
            $property->setAccessible(true);
            /** @var SocialAccount $jobAccount */
            $jobAccount = $property->getValue($job);

            return (int) $jobAccount->id === (int) $failed->id;
        });

        $this->assertSame('processing', $post->status);
        $this->assertArrayNotHasKey('errors', $post->results);
        $this->assertArrayNotHasKey('job_error', $post->results);
        $this->assertArrayNotHasKey('failed_at', $post->results);
        $this->assertSame('video_123', data_get($post->results, "youtube.{$published->id}.id"));
    }

    public function test_cleanup_remote_posts_calls_platform_services_and_returns_messages(): void
    {
        $user = User::factory()->create();
        $youtubeAccount = SocialAccount::factory()->create([
            'user_id' => $user->id,
            'provider' => 'youtube',
        ]);
        $facebookAccount = SocialAccount::factory()->create([
            'user_id' => $user->id,
            'provider' => 'facebook',
        ]);

        $post = Post::factory()->create([
            'user_id' => $user->id,
            'results' => [
                'youtube' => [
                    $youtubeAccount->id => ['id' => 'yt_post_1'],
                ],
                'facebook' => [
                    $facebookAccount->id => ['id' => 'fb_post_1'],
                ],
            ],
        ]);

        $youTubeService = Mockery::mock(YouTubeService::class);
        $tikTokService = Mockery::mock(TikTokService::class);
        $facebookService = Mockery::mock(FacebookService::class);

        $youTubeService->shouldReceive('deletePost')
            ->once()
            ->with(Mockery::type(SocialAccount::class), 'yt_post_1')
            ->andReturn(['success' => true]);

        $facebookService->shouldReceive('deletePost')
            ->once()
            ->with(Mockery::type(SocialAccount::class), 'fb_post_1')
            ->andReturn(['success' => true]);

        $service = new PostManagementService($youTubeService, $tikTokService, $facebookService);
        $messages = $service->cleanupRemotePosts($post);

        $this->assertSame(['Removed from Youtube.', 'Removed from Facebook.'], $messages);
    }

    private function makeService(): PostManagementService
    {
        return new PostManagementService(
            Mockery::mock(YouTubeService::class),
            Mockery::mock(TikTokService::class),
            Mockery::mock(FacebookService::class),
        );
    }
}
