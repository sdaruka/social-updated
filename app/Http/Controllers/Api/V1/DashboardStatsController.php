<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Models\Post;
use App\Models\AnalyticsSnapshot;
use Carbon\Carbon;

class DashboardStatsController extends Controller
{
    /**
     * Get dashboard summary stats for the authenticated user.
     */
    public function index(Request $request)
    {
        $viewingUser = Auth::user();

        // If admin and requesting another user's stats
        if ($viewingUser->role === 'admin' && $request->filled('user_id')) {
            $user = \App\Models\User::find($request->user_id);
            if ($user) {
                $viewingUser = $user;
            }
        }

        $accessibleAccounts = $viewingUser->allAccessibleSocialAccounts();

        $stats = [
            'connected_accounts' => $accessibleAccounts->count(),
            'scheduled_posts' => $this->getPostCount($viewingUser, $accessibleAccounts, 'scheduled'),
            'published_posts' => $this->getPostCount($viewingUser, $accessibleAccounts, 'published'),
            'media_count' => DB::table('media')->where('user_id', $viewingUser->id)->count(),
            'shared_accounts_count' => $viewingUser->sharedAccounts()->count(),

            // Usage & Quotas (Skills: Billing & Plans)
            'ai_usage' => [
                'current' => $viewingUser->getFeatureUsage('ai_requests_per_day'),
                'limit' => $viewingUser->getFeatureLimit('ai_requests_per_day'),
            ],
            'storage_usage' => [
                'current' => $viewingUser->getFeatureUsage('media_storage_mb'),
                'limit' => $viewingUser->getFeatureLimit('media_storage_mb'),
            ],
            'posts_usage' => [
                'current' => $viewingUser->getFeatureUsage('posts_per_month'),
                'limit' => $viewingUser->getFeatureLimit('posts_per_month'),
            ],

            // Platform Health (Skill: Social Platform Integration)
            'platform_health' => $accessibleAccounts->map(fn($acc) => [
                'provider' => $acc->provider,
                'name' => $acc->name,
                'is_active' => $acc->is_active && ($acc->token_expires_at ? $acc->token_expires_at->isFuture() : true),
                'avatar' => $acc->avatar,
            ]),
            'brand_health' => $this->calculateTotalBrandHealth($accessibleAccounts),
            'demographics' => $this->aggregateDemographics($accessibleAccounts),
            'trends' => $this->calculateMetricsTrend($accessibleAccounts),
        ];

        // Aggregate Performance (Followers, Engagement)
        $performance = $this->aggregatePerformance($viewingUser, $accessibleAccounts);

        // Follower Trends for Chart
        $performance['follower_trends'] = $this->getFollowerTrends($accessibleAccounts);

        // Calculate Engagement Rate
        $totalReach = $performance['total_views'] ?? 0;
        $totalEngagement = ($performance['total_likes'] ?? 0) + ($performance['total_comments'] ?? 0);
        $performance['engagement_rate'] = $totalReach > 0 ? round(($totalEngagement / $totalReach) * 100, 2) : 0;

        return response()->json([
            'success' => true,
            'data' => array_merge($stats, $performance),
            'user' => [
                'id' => $viewingUser->id,
                'name' => $viewingUser->name,
                'role' => $viewingUser->role,
                'plan' => $viewingUser->plan ? $viewingUser->plan->name : 'Free Trial'
            ]
        ]);
    }

    private function getPostCount($user, $accounts, $status)
    {
        return Post::where(function ($q) use ($user, $accounts) {
            $q->where('user_id', $user->id);
            foreach ($accounts as $acc) {
                $q->orWhereJsonContains('platform_accounts', (int) $acc->id)
                    ->orWhereJsonContains('platform_accounts', (string) $acc->id);
            }
        })
            ->where('status', $status)
            ->count();
    }

    private function aggregatePerformance($user, $accounts)
    {
        $totalAudience = 0;
        foreach ($accounts as $acc) {
            if ($acc->metadata && isset($acc->metadata['stats'])) {
                $totalAudience += (int) ($acc->metadata['stats']['follower_count'] ?? 0);
            }
        }

        $posts = Post::where(function ($q) use ($user, $accounts) {
            $q->where('user_id', $user->id);
            foreach ($accounts as $acc) {
                $q->orWhereJsonContains('platform_accounts', (int) $acc->id)
                    ->orWhereJsonContains('platform_accounts', (string) $acc->id);
            }
        })
            ->whereNotNull('results')
            ->get();

        $performance = [
            'total_audience' => $totalAudience,
            'total_likes' => 0,
            'total_comments' => 0,
            'total_views' => 0,
            'total_shares' => 0,
        ];

        foreach ($posts as $p) {
            $results = $p->results ?? [];
            foreach ($results as $platform => $data) {
                if (!is_array($data))
                    continue;
                $items = (isset($data['id']) || isset($data['stats'])) ? [0 => $data] : $data;
                foreach ($items as $item) {
                    if (!is_array($item))
                        continue;
                    $s = $this->extractStats($item);
                    $performance['total_views'] += (int) $s['view_count'];
                    $performance['total_likes'] += (int) $s['like_count'];
                    $performance['total_comments'] += (int) $s['comment_count'];
                    $performance['total_shares'] += (int) $s['share_count'];
                }
            }
        }

        return $performance;
    }

    private function calculateTotalBrandHealth($accounts)
    {
        if ($accounts->isEmpty())
            return 0;

        $total = 0;
        foreach ($accounts as $acc) {
            $total += (int) ($acc->metadata['stats']['brand_health_score'] ?? 50);
        }

        return round($total / $accounts->count());
    }

    private function aggregateDemographics($accounts)
    {
        $aggregated = [
            'gender_age' => [],
            'country' => []
        ];

        foreach ($accounts as $acc) {
            $demo = $acc->metadata['stats']['demographics'] ?? null;
            if (!$demo)
                continue;

            // Simple merge logic for demo data
            foreach (['gender_age', 'country'] as $key) {
                if (isset($demo[$key]) && is_array($demo[$key])) {
                    foreach ($demo[$key] as $label => $val) {
                        $aggregated[$key][$label] = ($aggregated[$key][$label] ?? 0) + $val;
                    }
                }
            }
        }

        return $aggregated;
    }

    private function getFollowerTrends($accounts)
    {
        $accountIds = $accounts->pluck('id');
        $days = 30;
        $startDate = Carbon::today()->subDays($days);

        $snapshots = AnalyticsSnapshot::whereIn('social_account_id', $accountIds)
            ->where('date', '>=', $startDate)
            ->orderBy('date', 'asc')
            ->get();

        $trends = [];
        $currentDate = $startDate->copy();

        for ($i = 0; $i <= $days; $i++) {
            $dateStr = $currentDate->format('Y-m-d');
            $dateLabel = $currentDate->format('M d');

            $dayFollowers = $snapshots->where('date', $currentDate->startOfDay())->sum('followers');

            $trends[] = [
                'date' => $dateStr,
                'label' => $dateLabel,
                'followers' => $dayFollowers
            ];

            $currentDate->addDay();
        }

        return $trends;
    }

    private function calculateMetricsTrend($accounts)
    {
        $accountIds = $accounts->pluck('id');
        $today = Carbon::today()->startOfDay();
        $weekAgo = Carbon::today()->subDays(7)->startOfDay();

        $latestSnapshots = AnalyticsSnapshot::whereIn('social_account_id', $accountIds)
            ->where('date', $today)
            ->get();

        $prevSnapshots = AnalyticsSnapshot::whereIn('social_account_id', $accountIds)
            ->where('date', $weekAgo)
            ->get();

        $currentAudience = $latestSnapshots->sum('followers');
        $prevAudience = $prevSnapshots->sum('followers');

        $trends = [
            'audience' => $this->calcPercent($currentAudience, $prevAudience),
            'reach' => $this->calculateEngagementTrend($latestSnapshots, $prevSnapshots, 'reach'),
            'engagement' => $this->calculateEngagementTrend($latestSnapshots, $prevSnapshots, 'likes'), // Using likes as primary engagement indicator for trend
            'shares' => $this->calculateEngagementTrend($latestSnapshots, $prevSnapshots, 'shares'),
        ];

        return $trends;
    }

    private function calculateEngagementTrend($latestSnapshots, $prevSnapshots, $metric)
    {
        $current = $latestSnapshots->sum($metric);
        $prev = $prevSnapshots->sum($metric);

        return $this->calcPercent($current, $prev);
    }

    private function calcPercent($current, $prev)
    {
        if ($prev == 0)
            return $current > 0 ? 100 : 0;
        return round((($current - $prev) / $prev) * 100, 1);
    }

    private function extractStats($data)
    {
        $s = ['view_count' => 0, 'like_count' => 0, 'comment_count' => 0, 'share_count' => 0];
        if (isset($data['stats'])) {
            $s['view_count'] = $data['stats']['viewCount'] ?? $data['stats']['views'] ?? $data['stats']['view_count'] ?? 0;
            $s['like_count'] = $data['stats']['likeCount'] ?? $data['stats']['likes'] ?? $data['stats']['like_count'] ?? 0;
            $s['comment_count'] = $data['stats']['commentCount'] ?? $data['stats']['comments'] ?? $data['stats']['comment_count'] ?? 0;
            $s['share_count'] = $data['stats']['shareCount'] ?? $data['stats']['shares'] ?? $data['stats']['share_count'] ?? 0;
        } elseif (isset($data['viewCount']) || isset($data['views']) || isset($data['view_count'])) {
            $s['view_count'] = $data['viewCount'] ?? $data['views'] ?? $data['view_count'] ?? 0;
            $s['like_count'] = $data['likeCount'] ?? $data['likes'] ?? $data['like_count'] ?? 0;
            $s['comment_count'] = $data['commentCount'] ?? $data['comments'] ?? $data['comment_count'] ?? 0;
            $s['share_count'] = $data['shareCount'] ?? $data['shares'] ?? $data['share_count'] ?? 0;
        }
        return $s;
    }
}
