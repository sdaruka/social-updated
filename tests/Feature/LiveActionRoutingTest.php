<?php

namespace Tests\Feature;

use App\Models\SocialAccount;
use App\Services\Live\Actions\CreateBroadcastAction;
use App\Services\Live\Actions\EndBroadcastAction;
use App\Services\Live\Actions\FetchLiveChatAction;
use App\Services\Live\Clients\FacebookLiveClient;
use App\Services\Live\Clients\InstagramLiveClient;
use App\Services\Live\Clients\TikTokLiveClient;
use App\Services\Live\Clients\YouTubeLiveClient;
use Mockery;
use Tests\TestCase;

class LiveActionRoutingTest extends TestCase
{
    public function test_create_broadcast_action_routes_to_youtube_client(): void
    {
        $account = new SocialAccount(['provider' => 'youtube']);

        $youTube = Mockery::mock(YouTubeLiveClient::class);
        $facebook = Mockery::mock(FacebookLiveClient::class);
        $instagram = Mockery::mock(InstagramLiveClient::class);
        $tiktok = Mockery::mock(TikTokLiveClient::class);

        $youTube->shouldReceive('createBroadcast')
            ->once()
            ->with($account, 'Live Test', 'desc')
            ->andReturn(['broadcast_id' => 'yt_1']);

        $action = new CreateBroadcastAction($youTube, $facebook, $instagram, $tiktok);
        $result = $action->handle($account, ['title' => 'Live Test', 'description' => 'desc']);

        $this->assertSame('yt_1', $result['broadcast_id']);
    }

    public function test_end_broadcast_action_tiktok_returns_not_implemented(): void
    {
        $account = new SocialAccount(['provider' => 'tiktok']);

        $youTube = Mockery::mock(YouTubeLiveClient::class);
        $facebook = Mockery::mock(FacebookLiveClient::class);
        $instagram = Mockery::mock(InstagramLiveClient::class);
        $tiktok = Mockery::mock(TikTokLiveClient::class);

        $tiktok->shouldReceive('endBroadcast')
            ->once()
            ->with($account, 'tt_1')
            ->andThrow(new \RuntimeException('Not implemented', 501));

        $action = new EndBroadcastAction($youTube, $facebook, $instagram, $tiktok);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(501);
        $action->handle($account, 'tt_1');
    }

    public function test_fetch_live_chat_action_rejects_non_youtube(): void
    {
        $account = new SocialAccount(['provider' => 'facebook']);
        $youTube = Mockery::mock(YouTubeLiveClient::class);
        $action = new FetchLiveChatAction($youTube);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(400);
        $action->handle($account, 'chat_1');
    }
}
