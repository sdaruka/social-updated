<?php

namespace App\Services\Live\Actions;

use App\Models\SocialAccount;
use App\Services\Live\Clients\YouTubeLiveClient;

class SendLiveChatAction
{
    public function __construct(private readonly YouTubeLiveClient $youTubeClient)
    {
    }

    public function handle(SocialAccount $account, string $liveChatId, string $message): void
    {
        if ($account->provider !== 'youtube') {
            throw new \RuntimeException('Live chat is only available for YouTube broadcasts.', 400);
        }

        $this->youTubeClient->sendChat($account, $liveChatId, $message);
    }
}
