<?php

namespace App\Services\Chat\Actions;

use App\Models\Conversation;
use App\Models\User;

class DeleteConversationAction
{
    public function handle(User $user, int $conversationId): bool
    {
        $conversation = Conversation::findOrFail($conversationId);
        if (!$user->hasAccessToAccount($conversation->social_account_id)) {
            return false;
        }

        $conversation->messages()->delete();
        $conversation->delete();

        return true;
    }
}

