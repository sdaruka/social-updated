<?php

namespace Tests\Unit\Services\Live\Actions;

use App\Jobs\LiveStreamJob;
use App\Models\Media;
use App\Models\SocialAccount;
use App\Services\Live\Actions\StartPlaylistStreamAction;
use App\Services\Live\Clients\FacebookLiveClient;
use App\Services\Live\Clients\InstagramLiveClient;
use App\Services\Live\Clients\TikTokLiveClient;
use App\Services\Live\Clients\YouTubeLiveClient;
use Illuminate\Support\Facades\Bus;
use Mockery;
use Tests\TestCase;

class StartPlaylistStreamActionTest extends TestCase
{
    public function test_dispatches_live_stream_job_for_youtube_playlist(): void
    {
        Bus::fake();

        $account = new SocialAccount(['provider' => 'youtube']);
        $account->id = 77;

        $media = collect([
            new Media(['path' => 'media/u/video-1.mp4']),
            new Media(['path' => 'media/u/video-2.mp4']),
        ]);

        $youtube = Mockery::mock(YouTubeLiveClient::class);
        $facebook = Mockery::mock(FacebookLiveClient::class);
        $instagram = Mockery::mock(InstagramLiveClient::class);
        $tiktok = Mockery::mock(TikTokLiveClient::class);

        $youtube->shouldReceive('createBroadcast')
            ->once()
            ->andReturn([
                'broadcast_id' => 'yt_b_1',
                'rtmp_url' => 'rtmp://youtube/live/key',
            ]);

        $action = new StartPlaylistStreamAction($youtube, $facebook, $instagram, $tiktok);
        $result = $action->handle($account, $media, [
            'title' => 'Playlist Live',
            'description' => 'desc',
            'should_loop' => false,
        ]);

        $this->assertSame('yt_b_1', $result['broadcast_id']);

        Bus::assertDispatched(LiveStreamJob::class, function (LiveStreamJob $job) {
            return $job->accountId === 77
                && $job->rtmpUrl === 'rtmp://youtube/live/key'
                && $job->shouldLoop === false;
        });
    }

    public function test_does_not_dispatch_live_stream_job_for_tiktok(): void
    {
        Bus::fake();

        $account = new SocialAccount(['provider' => 'tiktok']);
        $account->id = 88;

        $media = collect([new Media(['path' => 'media/u/video-1.mp4'])]);

        $youtube = Mockery::mock(YouTubeLiveClient::class);
        $facebook = Mockery::mock(FacebookLiveClient::class);
        $instagram = Mockery::mock(InstagramLiveClient::class);
        $tiktok = Mockery::mock(TikTokLiveClient::class);

        $tiktok->shouldReceive('createBroadcast')
            ->once()
            ->andReturn([
                'broadcast_id' => 'tt_b_1',
                'rtmp_url' => 'rtmp://tiktok/live/key',
            ]);

        $action = new StartPlaylistStreamAction($youtube, $facebook, $instagram, $tiktok);
        $result = $action->handle($account, $media, ['title' => 'TT Live']);

        $this->assertSame('tt_b_1', $result['broadcast_id']);
        Bus::assertNotDispatched(LiveStreamJob::class);
    }
}

