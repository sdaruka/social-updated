<?php

namespace App\Services\Chat\Actions;

use App\Models\Conversation;
use App\Models\User;

class ArchiveConversationAction
{
    public function handle(User $user, int $conversationId): ?Conversation
    {
        $conversation = Conversation::findOrFail($conversationId);
        if (!$user->hasAccessToAccount($conversation->social_account_id)) {
            return null;
        }

        $conversation->update(['is_archived' => !$conversation->is_archived]);

        return $conversation->refresh();
    }
}

