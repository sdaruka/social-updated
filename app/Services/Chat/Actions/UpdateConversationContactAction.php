<?php

namespace App\Services\Chat\Actions;

use App\Models\Conversation;
use App\Models\User;

class UpdateConversationContactAction
{
    use \App\Traits\SanitizesUtf8;

    public function handle(User $user, int $conversationId, array $data): ?Conversation
    {
        $conversation = Conversation::findOrFail($conversationId);
        if (!$user->hasAccessToAccount($conversation->social_account_id)) {
            return null;
        }

        // Scrub input data
        $data = $this->sanitizeDataUtf8($data);

        $conversation->update($data);

        return $conversation->refresh();
    }
}

