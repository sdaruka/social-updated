<?php

namespace App\Services\Live\Actions;

use App\Models\SocialAccount;
use App\Services\Live\Clients\FacebookLiveClient;
use App\Services\Live\Clients\InstagramLiveClient;
use App\Services\Live\Clients\TikTokLiveClient;
use App\Services\Live\Clients\YouTubeLiveClient;

class CreateBroadcastAction
{
    public function __construct(
        private readonly YouTubeLiveClient $youTubeClient,
        private readonly FacebookLiveClient $facebookClient,
        private readonly InstagramLiveClient $instagramClient,
        private readonly TikTokLiveClient $tikTokClient
    ) {
    }

    public function handle(SocialAccount $account, array $data): array
    {
        return match ($account->provider) {
            'youtube' => $this->youTubeClient->createBroadcast($account, (string) $data['title'], $data['description'] ?? null),
            'facebook' => $this->facebookClient->createBroadcast($account, (string) $data['title'], $data['description'] ?? null),
            'instagram' => $this->instagramClient->createBroadcast($account, (string) $data['title'], $data['description'] ?? null),
            'tiktok' => $this->tikTokClient->createBroadcast($account, (string) $data['title'], $data['description'] ?? null),
            default => throw new \RuntimeException('Unsupported platform for live streaming: ' . $account->provider),
        };
    }
}
