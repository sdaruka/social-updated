<?php

namespace App\Services\Chat\Actions;

use App\Models\Conversation;
use App\Models\User;
use App\Services\Facebook\ChatClient;
use Illuminate\Support\Facades\Log;

class InitiateCallAction
{
    public function __construct(private readonly ChatClient $chatClient)
    {
    }

    public function handle(User $user, int $conversationId): ?array
    {
        $conversation = Conversation::with('socialAccount')->findOrFail($conversationId);
        if (!$user->hasAccessToAccount($conversation->social_account_id)) {
            return null;
        }

        $callingUserId = $user->id;
        $callerName = $user->name;
        $callerAvatar = $user->avatar ? asset('storage/' . $user->avatar) : null;

        broadcast(new \App\Events\CallInitiated(
            $callingUserId,
            $conversation->participant_id,
            $conversation->id,
            $callerName,
            $callerAvatar
        ));

        if ($conversation->platform === 'facebook' && $conversation->participant_id) {
            try {
                $callLink = url('/messages?conversation=' . $conversation->id);
                $callMessage = 'I am calling you! Join the audio call here: ' . $callLink;
                $this->chatClient->sendChatMessage($conversation->socialAccount, $conversation, $callMessage);
            } catch (\Exception $e) {
                Log::error('Messenger call notify error: ' . $e->getMessage());
            }
        }

        return [
            'success' => true,
            'message' => 'Call initiated',
            'conversation_id' => $conversation->id,
        ];
    }
}
