<?php

namespace App\Services\Chat\Actions;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

class ListConversationsAction
{
    use \App\Traits\SanitizesUtf8;

    public function handle(User $user, int $limit, bool $isArchived, ?string $platform): LengthAwarePaginator
    {
        $accessibleAccountIds = $user->allAccessibleSocialAccounts()->pluck('id')->toArray();

        $query = Conversation::whereIn('social_account_id', $accessibleAccountIds)
            ->where('is_archived', $isArchived);

        if ($platform) {
            $query->where('platform', $platform);
        }

        return $query->with(['socialAccount', 'lastMessage'])
            ->orderBy('last_message_at', 'desc')
            ->paginate($limit);
    }
}

