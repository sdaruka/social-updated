<?php

namespace App\Services\Chat\Actions;

use App\Models\Conversation;
use App\Models\User;

class BroadcastTypingAction
{
    public function handle(User $user, int $conversationId, bool $isTyping): bool
    {
        $conversation = Conversation::findOrFail($conversationId);
        if (!$user->hasAccessToAccount($conversation->social_account_id)) {
            return false;
        }

        broadcast(new \App\Events\ClientTyping($conversation->id, $isTyping))->toOthers();

        return true;
    }
}

