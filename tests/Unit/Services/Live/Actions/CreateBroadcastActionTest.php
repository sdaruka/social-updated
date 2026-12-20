<?php

namespace Tests\Unit\Services\Live\Actions;

use App\Models\SocialAccount;
use App\Services\Live\Actions\CreateBroadcastAction;
use App\Services\Live\Clients\FacebookLiveClient;
use App\Services\Live\Clients\InstagramLiveClient;
use App\Services\Live\Clients\TikTokLiveClient;
use App\Services\Live\Clients\YouTubeLiveClient;
use Mockery;
use Tests\TestCase;

class CreateBroadcastActionTest extends TestCase
{
    public function test_routes_youtube_provider_to_youtube_client(): void
    {
        $account = new SocialAccount(['provider' => 'youtube']);

        $youtube = Mockery::mock(YouTubeLiveClient::class);
        $facebook = Mockery::mock(FacebookLiveClient::class);
        $instagram = Mockery::mock(InstagramLiveClient::class);
        $tiktok = Mockery::mock(TikTokLiveClient::class);

        $youtube->shouldReceive('createBroadcast')
            ->once()
            ->with($account, 'My Live', 'Desc')
            ->andReturn(['broadcast_id' => 'yt_1']);

        $action = new CreateBroadcastAction($youtube, $facebook, $instagram, $tiktok);
        $result = $action->handle($account, ['title' => 'My Live', 'description' => 'Desc']);

        $this->assertSame('yt_1', $result['broadcast_id']);
    }

    public function test_throws_for_unsupported_provider(): void
    {
        $account = new SocialAccount(['provider' => 'x']);

        $youtube = Mockery::mock(YouTubeLiveClient::class);
        $facebook = Mockery::mock(FacebookLiveClient::class);
        $instagram = Mockery::mock(InstagramLiveClient::class);
        $tiktok = Mockery::mock(TikTokLiveClient::class);

        $action = new CreateBroadcastAction($youtube, $facebook, $instagram, $tiktok);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Unsupported platform for live streaming');
        $action->handle($account, ['title' => 'My Live']);
    }
}

