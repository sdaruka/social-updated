<?php

namespace App\Services\Live\Actions;

use App\Models\SocialAccount;
use App\Services\Live\Clients\FacebookLiveClient;
use App\Services\Live\Clients\InstagramLiveClient;
use App\Services\Live\Clients\TikTokLiveClient;
use App\Services\Live\Clients\YouTubeLiveClient;

class EndBroadcastAction
{
    public function __construct(
        private readonly YouTubeLiveClient $youTubeClient,
        private readonly FacebookLiveClient $facebookClient,
        private readonly InstagramLiveClient $instagramClient,
        private readonly TikTokLiveClient $tikTokClient
    ) {
    }

    public function handle(SocialAccount $account, string $broadcastId): void
    {
        match ($account->provider) {
            'youtube' => $this->youTubeClient->endBroadcast($account, $broadcastId),
            'facebook' => $this->facebookClient->endBroadcast($account, $broadcastId),
            'instagram' => $this->instagramClient->endBroadcast($account, $broadcastId),
            'tiktok' => $this->tikTokClient->endBroadcast($account, $broadcastId),
            default => throw new \RuntimeException('Unsupported platform: ' . $account->provider),
        };
    }
}
