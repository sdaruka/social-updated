<?php

namespace App\Services\Comments\Actions;

use App\Models\Comment;
use App\Models\SocialAccount;
use App\Models\User;
use App\Traits\SanitizesUtf8;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class ListInboxCommentsAction
{
    use SanitizesUtf8;

    /**
     * Handle the list inbox comments action.
     *
     * @param User $user
     * @param array $filters
     * @param int $limit
     * @return array
     */
    public function handle(User $user, array $filters = [], int $limit = 20): array
    {
        $accessibleAccountIds = $user->allAccessibleSocialAccounts()->pluck('id')->toArray();

        // 1. Build Comments Query
        $query = Comment::whereIn('social_account_id', $accessibleAccountIds)
            ->where('is_spam', false)
            ->whereNull('parent_id'); // Only top-level comments

        if (isset($filters['platform']) && $filters['platform'] !== 'all') {
            $query->where('platform', $filters['platform']);
        }

        if (isset($filters['account_id'])) {
            $query->where('social_account_id', $filters['account_id']);
        }

        if (isset($filters['unread_only']) && $filters['unread_only']) {
            $query->where('is_read', false);
        }

        // Eager load for performance
        $query->with(['socialAccount', 'post.media', 'allReplies']);
        $query->orderBy('published_at', 'desc');

        $paginator = $query->paginate($limit);

        // 2. Fetch Account Unread Counts
        $accounts = SocialAccount::whereIn('id', $accessibleAccountIds)
            ->withCount([
                'comments as unread_count' => function ($q) {
                    $q->where('is_read', false);
                }
            ])
            ->get()
            ->map(function ($acc) {
                return [
                    'id' => $acc->id,
                    'name' => $acc->name,
                    'provider' => $acc->provider,
                    'avatar' => $acc->avatar,
                    'unread_count' => $acc->unread_count
                ];
            });

        return [
            'success' => true,
            'data' => $this->sanitizeDataUtf8($paginator->items()),
            'accounts' => $accounts,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ]
        ];
    }
}
