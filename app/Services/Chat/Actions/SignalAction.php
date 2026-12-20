<?php

namespace App\Services\Chat\Actions;

use App\Models\Conversation;
use App\Models\User;

class SignalAction
{
    public function handle(User $user, int $conversationId, $data): bool
    {
        $conversation = Conversation::findOrFail($conversationId);
        if (!$user->hasAccessToAccount($conversation->social_account_id)) {
            return false;
        }

        broadcast(new \App\Events\ClientSignal($conversation->id, $data, $user->id))->toOthers();

        return true;
    }
}
