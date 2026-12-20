<?php

namespace App\Services\Live\Actions;

use App\Models\SocialAccount;
use App\Services\Live\Clients\YouTubeLiveClient;

class FetchLiveChatAction
{
    public function __construct(private readonly YouTubeLiveClient $youTubeClient)
    {
    }

    public function handle(SocialAccount $account, string $liveChatId, ?string $pageToken = null): array
    {
        if ($account->provider !== 'youtube') {
            throw new \RuntimeException('Live chat is only available for YouTube broadcasts.', 400);
        }

        return $this->youTubeClient->fetchChat($account, $liveChatId, $pageToken);
    }
}
