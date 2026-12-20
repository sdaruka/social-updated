<?php

namespace App\Services\Chat\Actions;

use App\Models\Conversation;
use App\Models\User;

class MarkConversationReadAction
{
    public function handle(User $user, int $conversationId): ?Conversation
    {
        $conversation = Conversation::findOrFail($conversationId);
        if (!$user->hasAccessToAccount($conversation->social_account_id)) {
            return null;
        }

        $unreadQuery = $conversation->messages()
            ->where('is_from_me', false)
            ->whereNull('read_at');

        if ($unreadQuery->exists()) {
            $readAt = now();
            $unreadQuery->update(['read_at' => $readAt]);
            broadcast(new \App\Events\MessageRead($conversation->id, null, $readAt))->toOthers();
        }

        $conversation->update(['unread_count' => 0]);

        return $conversation;
    }
}

