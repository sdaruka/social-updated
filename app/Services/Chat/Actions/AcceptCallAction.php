<?php

namespace App\Services\Chat\Actions;

use App\Models\Conversation;
use App\Models\User;

class AcceptCallAction
{
    public function handle(User $user, int $conversationId): bool
    {
        $conversation = Conversation::findOrFail($conversationId);
        if (!$user->hasAccessToAccount($conversation->social_account_id)) {
            return false;
        }

        broadcast(new \App\Events\CallAccepted($conversation->id));

        return true;
    }
}
