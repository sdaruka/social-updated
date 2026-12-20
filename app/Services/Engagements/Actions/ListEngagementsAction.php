<?php

namespace App\Services\Engagements\Actions;

use App\Models\Engagement;
use App\Models\SocialAccount;
use App\Models\User;
use App\Traits\SanitizesUtf8;

class ListEngagementsAction
{
    use SanitizesUtf8;

    public function handle(User $user, array $filters = [], int $limit = 20): array
    {
        $accessibleAccountIds = $user->allAccessibleSocialAccounts()->pluck('id')->toArray();

        $query = Engagement::whereIn('social_account_id', $accessibleAccountIds)
            ->where('is_spam', false);

        if (isset($filters['platform']) && $filters['platform'] !== 'all') {
            $query->where('platform', $filters['platform']);
        }

        if (isset($filters['account_id'])) {
            $query->where('social_account_id', $filters['account_id']);
        }

        if (isset($filters['unread_only']) && $filters['unread_only']) {
            $query->where('is_read', false);
        }

        if (isset($filters['type']) && $filters['type'] !== 'all') {
            $query->where('type', $filters['type']);
        }

        if (isset($filters['status']) && $filters['status'] !== 'all') {
            $query->where('status', $filters['status']);
        }

        $query->with(['socialAccount', 'source']);
        $query->orderBy('published_at', 'desc');

        $paginator = $query->paginate($limit);

        $accounts = SocialAccount::whereIn('id', $accessibleAccountIds)
            ->withCount([
                'engagements as unread_count' => function ($q) {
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
                    'unread_count' => $acc->unread_count,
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
            ],
        ];
    }
}
