<?php

namespace App\Services\Chat\Actions;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class EndCallAction
{
    public function handle(User $user, int $conversationId, int $duration): bool
    {
        $conversation = Conversation::findOrFail($conversationId);
        if (!$user->hasAccessToAccount($conversation->social_account_id)) {
            return false;
        }

        $message = $conversation->messages()->create([
            'external_id' => 'system_' . uniqid(),
            'content' => json_encode(['duration' => $duration]),
            'attachment_type' => 'call_log',
            'is_from_me' => true,
            'sent_at' => now(),
        ]);

        broadcast(new \App\Events\CallEnded($conversation->id));
        broadcast(new \App\Events\MessageSent($message))->toOthers();

        return true;
    }
}
