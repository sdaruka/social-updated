<?php

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Models\Post;

trait BuildsAnalyticsPayload
{
    private function getPostsForPeriod($user, $startDate, $endDate)
    {
        $accessibleAccountIds = $user->allAccessibleSocialAccounts()->pluck('id')->toArray();

        return Post::where(function ($q) use ($user, $accessibleAccountIds) {
            $q->where('user_id', $user->id);
            foreach ($accessibleAccountIds as $id) {
                $q->orWhereJsonContains('platform_accounts', (int) $id)
                    ->orWhereJsonContains('platform_accounts', (string) $id);
            }
        })
            ->where(function ($q) use ($startDate, $endDate) {
                $q->whereBetween('scheduled_at', [$startDate->startOfDay(), $endDate->endOfDay()])
                    ->orWhereBetween('created_at', [$startDate->startOfDay(), $endDate->endOfDay()]);
            })
            ->with('media')
            ->get();
    }

    private function calculateTrend($current, $previous)
    {
        if ($previous == 0) {
            return $current > 0 ? 100 : 0;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }

    private function calculateOverviewStats($posts, $user, $startDate = null, $endDate = null): array
    {
        $totalViews = 0;
        $totalLikes = 0;
        $totalComments = 0;
        $totalShares = 0;

        $sparklines = [
            'posts' => [],
            'reach' => [],
            'views' => [],
            'engagement' => [],
        ];

        if ($startDate && $endDate) {
            $curr = $startDate->copy();
            while ($curr->lte($endDate)) {
                $dayPosts = $posts->filter(fn($p) => ($p->scheduled_at ?: $p->created_at)->isSameDay($curr));

                $dViews = 0;
                $dLikes = 0;
                $dComments = 0;
                $dShares = 0;
                foreach ($dayPosts as $post) {
                    if ($post->results && is_array($post->results)) {
                        foreach ($post->results as $data) {
                            if (!is_array($data)) {
                                continue;
                            }
                            $items = (isset($data['id']) || isset($data['stats'])) ? [0 => $data] : $data;
                            foreach ($items as $item) {
                                if (!is_array($item)) {
                                    continue;
                                }
                                $stats = $this->postManagementService->parseStats($item);
                                $dViews += (int) $stats['views'];
                                $dLikes += (int) $stats['likes'];
                                $dComments += (int) $stats['comments'];
                                $dShares += (int) $stats['shares'];
                            }
                        }
                    }
                }

                $sparklines['posts'][] = $dayPosts->count();
                $sparklines['views'][] = $dViews;
                $sparklines['engagement'][] = $dLikes + $dComments + $dShares;
                $sparklines['reach'][] = 0;

                $totalViews += $dViews;
                $totalLikes += $dLikes;
                $totalComments += $dComments;
                $totalShares += $dShares;

                $curr->addDay();
            }
        } else {
            foreach ($posts as $post) {
                if ($post->results && is_array($post->results)) {
                    foreach ($post->results as $data) {
                        if (!is_array($data)) {
                            continue;
                        }
                        $items = (isset($data['id']) || isset($data['stats'])) ? [0 => $data] : $data;
                        foreach ($items as $item) {
                            if (!is_array($item)) {
                                continue;
                            }
                            $stats = $this->postManagementService->parseStats($item);
                            $totalViews += (int) $stats['views'];
                            $totalLikes += (int) $stats['likes'];
                            $totalComments += (int) $stats['comments'];
                            $totalShares += (int) $stats['shares'];
                        }
                    }
                }
            }
        }

        $totalReach = 0;
        foreach ($user->allAccessibleSocialAccounts() as $account) {
            $totalReach += (int) ($account->metadata['stats']['follower_count'] ?? 0);
        }

        $totalEngagement = $totalLikes + $totalComments + $totalShares;
        $avgEngagement = $totalViews > 0 ? round(($totalEngagement / $totalViews) * 100, 2) : 0;

        return [
            'total_posts' => $posts->count(),
            'published' => $posts->where('status', 'published')->count(),
            'scheduled' => $posts->where('status', 'scheduled')->count(),
            'total_views' => $totalViews,
            'total_likes' => $totalLikes,
            'total_comments' => $totalComments,
            'total_reach' => $totalReach,
            'avg_engagement' => $avgEngagement,
            'sparklines' => $sparklines,
        ];
    }

    private function calculateChartData($posts, $startDate, $endDate, $user): array
    {
        $labels = [];
        $datasets = [];
        $accounts = $user->allAccessibleSocialAccounts();
        $daysDiff = $startDate->diffInDays($endDate) + 1;

        foreach ($accounts as $account) {
            $datasets[$account->id] = [
                'label' => $account->name,
                'provider' => $account->provider,
                'data' => array_fill(0, $daysDiff, 0),
                'borderColor' => $this->getProviderColor($account->provider),
                'backgroundColor' => $this->getProviderColor($account->provider, 0.1),
            ];
        }

        $currentDate = $startDate->copy();
        $dayIndex = 0;
        while ($currentDate->lte($endDate)) {
            $labels[] = $currentDate->format('M j');
            $dailyPosts = $posts->filter(fn($p) => ($p->scheduled_at ?: $p->created_at)->isSameDay($currentDate));

            foreach ($dailyPosts as $post) {
                if ($post->results && is_array($post->results)) {
                    foreach ($post->results as $provider => $data) {
                        if (!is_array($data)) {
                            continue;
                        }
                        $items = (isset($data['id']) || isset($data['stats'])) ? [0 => $data] : $data;
                        foreach ($items as $accId => $item) {
                            $targetAccountId = ($accId && $accId !== 0) ? $accId : $accounts->where('provider', $provider)->first()?->id;
                            if ($targetAccountId && isset($datasets[$targetAccountId])) {
                                $stats = $this->postManagementService->parseStats($item);
                                $datasets[$targetAccountId]['data'][$dayIndex] += ($stats['views'] + $stats['likes'] + $stats['comments']);
                            }
                        }
                    }
                }
            }

            $currentDate->addDay();
            $dayIndex++;
        }

        return [
            'labels' => $labels,
            'datasets' => array_values($datasets),
        ];
    }

    private function getTopPosts($posts)
    {
        return $posts->map(function ($post) {
            $stats = ['views' => 0, 'likes' => 0, 'comments' => 0, 'shares' => 0];
            $permalinks = [];
            $detectedPlatforms = [];

            if ($post->results && is_array($post->results)) {
                foreach ($post->results as $provider => $data) {
                    if (!is_array($data) || $provider === 'errors') {
                        continue;
                    }

                    $detectedPlatforms[] = $provider;
                    $items = (isset($data['id']) || isset($data['stats'])) ? [0 => $data] : $data;

                    foreach ($items as $item) {
                        if (!is_array($item)) {
                            continue;
                        }

                        $parsed = $this->postManagementService->parseStats($item);
                        $stats['views'] += (int) $parsed['views'];
                        $stats['likes'] += (int) $parsed['likes'];
                        $stats['comments'] += (int) $parsed['comments'];
                        $stats['shares'] += (int) $parsed['shares'];

                        $link = $item['share_url'] ?? $item['url'] ?? $item['post_url'] ?? $item['permalink'] ?? $item['link'] ?? null;
                        if (!$link && isset($item['id'])) {
                            if ($provider === 'facebook') {
                                $link = "https://facebook.com/{$item['id']}";
                            }
                            if ($provider === 'instagram') {
                                $link = "https://instagram.com/p/{$item['id']}";
                            }
                            if ($provider === 'youtube') {
                                $link = "https://youtube.com/watch?v={$item['id']}";
                            }
                            if ($provider === 'tiktok') {
                                $link = "https://www.tiktok.com/video/{$item['id']}";
                            }
                        }

                        if ($link) {
                            $permalinks[$provider] = $link;
                        }
                    }
                }
            }

            $post->calculated_stats = $stats;
            $post->engagement = $stats['likes'] + $stats['comments'] + $stats['shares'];
            $post->permalinks = $permalinks;
            $post->detected_platforms = array_unique($detectedPlatforms);

            return $post;
        })->sortByDesc('engagement')->take(5)->values();
    }

    private function getProviderColor($provider, $opacity = 1): string
    {
        $colors = [
            'facebook' => "rgba(24, 119, 242, $opacity)",
            'instagram' => "rgba(228, 64, 95, $opacity)",
            'youtube' => "rgba(255, 0, 0, $opacity)",
            'tiktok' => "rgba(0, 0, 0, $opacity)",
            'linkedin' => "rgba(10, 102, 194, $opacity)",
            'twitter' => "rgba(0, 0, 0, $opacity)",
        ];

        return $colors[$provider] ?? "rgba(108, 117, 125, $opacity)";
    }

    private function calculatePlatformStats($posts, $user): array
    {
        $platforms = ['facebook', 'twitter', 'instagram', 'linkedin', 'youtube', 'tiktok'];
        $stats = [];

        foreach ($platforms as $platform) {
            $stats[$platform] = [
                'name' => ucfirst($platform),
                'count' => 0,
                'views' => 0,
                'engagement' => 0,
                'reach' => 0,
                'engagement_rate' => 0,
            ];
        }

        foreach ($posts as $post) {
            if ($post->results && is_array($post->results)) {
                foreach ($post->results as $provider => $data) {
                    if (!isset($stats[$provider])) {
                        continue;
                    }

                    $stats[$provider]['count']++;

                    if (!is_array($data)) {
                        continue;
                    }

                    $items = (isset($data['id']) || isset($data['stats'])) ? [0 => $data] : $data;

                    foreach ($items as $item) {
                        if (!is_array($item)) {
                            continue;
                        }
                        $parsed = $this->postManagementService->parseStats($item);
                        $stats[$provider]['views'] += (int) $parsed['views'];
                        $stats[$provider]['engagement'] += ($parsed['likes'] + $parsed['comments'] + $parsed['shares']);
                    }
                }
            }
        }

        foreach ($user->allAccessibleSocialAccounts() as $account) {
            $provider = $account->provider;
            if (isset($stats[$provider])) {
                $stats[$provider]['reach'] += (int) ($account->metadata['stats']['follower_count'] ?? 0);
            }
        }

        foreach ($stats as &$data) {
            if ($data['views'] > 0) {
                $data['engagement_rate'] = round(($data['engagement'] / $data['views']) * 100, 2);
            } elseif ($data['reach'] > 0 && $data['count'] > 0) {
                $data['engagement_rate'] = round(($data['engagement'] / $data['reach']) * 100, 2);
            }
        }
        unset($data);

        return array_filter($stats, fn($item) => $item['count'] > 0 || $item['reach'] > 0);
    }

    private function calculateBestTime($posts): array
    {
        $grid = array_fill(0, 7, array_fill(0, 24, 0));

        foreach ($posts as $post) {
            $time = $post->scheduled_at ?: $post->created_at;
            $day = $time->dayOfWeek;
            $hour = $time->hour;

            $score = 1;
            if ($post->results && is_array($post->results)) {
                $stats = ['likes' => 0, 'comments' => 0, 'shares' => 0];
                foreach ($post->results as $data) {
                    if (!is_array($data)) {
                        continue;
                    }
                    $items = (isset($data['id']) || isset($data['stats'])) ? [0 => $data] : $data;
                    foreach ($items as $item) {
                        if (!is_array($item)) {
                            continue;
                        }
                        $parsed = $this->postManagementService->parseStats($item);
                        $stats['likes'] += $parsed['likes'];
                        $stats['comments'] += $parsed['comments'];
                        $stats['shares'] += $parsed['shares'];
                    }
                }
                $score += ($stats['likes'] + ($stats['comments'] * 2) + ($stats['shares'] * 3));
            }

            $grid[$day][$hour] += $score;
        }

        return $grid;
    }
}
