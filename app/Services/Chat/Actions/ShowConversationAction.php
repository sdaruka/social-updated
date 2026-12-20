<?php

namespace App\Services\Chat\Actions;

use App\Http\Controllers\Api\AttachmentProxyController;
use App\Models\Conversation;
use App\Models\User;

class ShowConversationAction
{
    use \App\Traits\SanitizesUtf8;

    public function handle(User $user, int $conversationId): ?array
    {
        $conversation = Conversation::with('socialAccount')->findOrFail($conversationId);
        if (!$user->hasAccessToAccount($conversation->social_account_id)) {
            return null;
        }

        $messages = $conversation->messages()
            ->with(['parentMessage', 'reactions'])
            ->orderBy('sent_at', 'desc')
            ->paginate(50);

        $unreadQuery = $conversation->messages()
            ->where('is_from_me', false)
            ->whereNull('read_at');

        if ($unreadQuery->exists()) {
            $readAt = now();
            $unreadQuery->update(['read_at' => $readAt]);
            broadcast(new \App\Events\MessageRead($conversation->id, null, $readAt))->toOthers();
        }

        $conversation->update(['unread_count' => 0]);

        return [
            'conversation' => $conversation,
            'messages' => $messages,
        ];
    }
}
