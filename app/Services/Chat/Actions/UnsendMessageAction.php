<?php

namespace App\Services\Chat\Actions;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Services\Facebook\ChatClient;
use Illuminate\Support\Facades\Log;

class UnsendMessageAction
{
    public function __construct(private readonly ChatClient $chatClient)
    {
    }

    public function handle(User $user, int $conversationId, int $messageId): bool
    {
        $conversation = Conversation::findOrFail($conversationId);
        if (!$user->hasAccessToAccount($conversation->social_account_id)) {
            return false;
        }

        $message = Message::where('conversation_id', $conversationId)->findOrFail($messageId);
        if (!$message->is_from_me) {
            return false;
        }

        if (in_array($conversation->platform, ['facebook', 'instagram']) && $message->external_id) {
            try {
                $this->chatClient->deleteMessengerMessage($conversation->socialAccount, $message->external_id);
            } catch (\Exception $e) {
                Log::error("Unsend external failed: " . $e->getMessage());
            }
        }

        return $message->delete();
    }
}
