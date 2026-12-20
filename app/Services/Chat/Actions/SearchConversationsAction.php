<?php

namespace App\Services\Chat\Actions;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Support\Collection;

class SearchConversationsAction
{
    use \App\Traits\SanitizesUtf8;

    public function handle(User $user, ?string $searchQuery): Collection
    {
        if (!$searchQuery) {
            return collect();
        }

        $accessibleAccountIds = $user->allAccessibleSocialAccounts()->pluck('id')->toArray();

        return Conversation::whereIn('social_account_id', $accessibleAccountIds)
            ->where(function ($query) use ($searchQuery) {
                $query->where('participant_name', 'LIKE', "%{$searchQuery}%")
                    ->orWhere('notes', 'LIKE', "%{$searchQuery}%")
                    ->orWhere('participant_email', 'LIKE', "%{$searchQuery}%")
                    ->orWhere('participant_phone', 'LIKE', "%{$searchQuery}%")
                    ->orWhereHas('messages', function ($messageQuery) use ($searchQuery) {
                        $messageQuery->where('content', 'LIKE', "%{$searchQuery}%");
                    });
            })
            ->with(['socialAccount', 'lastMessage'])
            ->orderBy('last_message_at', 'desc')
            ->limit(50)
            ->get();
    }
}

