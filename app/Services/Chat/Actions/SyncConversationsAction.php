<?php

namespace App\Services\Chat\Actions;

use App\Models\User;
use App\Services\Facebook\ChatClient;

class SyncConversationsAction
{
    public function __construct(private readonly ChatClient $chatClient)
    {
    }

    public function handle(User $user): void
    {
        $accounts = $user->allAccessibleSocialAccounts();

        foreach ($accounts as $account) {
            if (in_array($account->provider, ['facebook', 'instagram'])) {
                $this->chatClient->syncConversations($account);
            }
        }
    }
}
