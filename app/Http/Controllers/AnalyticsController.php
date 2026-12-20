<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Services\PostManagementService;
use App\Models\Post;

class AnalyticsController extends Controller
{
    protected $postManagementService;

    public function __construct(PostManagementService $postManagementService)
    {
        $this->postManagementService = $postManagementService;
    }

    public function index(Request $request)
    {
        $user = Auth::user();
        
        // Date Filtering
        $startDate = $request->input('start_date') ? \Carbon\Carbon::parse($request->input('start_date')) : now()->subDays(29);
        $endDate = $request->input('end_date') ? \Carbon\Carbon::parse($request->input('end_date')) : now();
        
        // 1. Overview Stats (Filtered - Shared Aware)
        $accessibleAccountIds = $user->allAccessibleSocialAccounts()->pluck('id')->toArray();

        $posts = Post::where(function($q) use ($user, $accessibleAccountIds) {
            $q->where('user_id', $user->id);
            foreach ($accessibleAccountIds as $id) {
                $q->orWhereJsonContains('platform_accounts', (int)$id)
                  ->orWhereJsonContains('platform_accounts', (string)$id);
            }
        })
            ->where(function($q) use ($startDate, $endDate) {
                $q->whereBetween('scheduled_at', [$startDate->startOfDay(), $endDate->endOfDay()])
                  ->orWhereBetween('created_at', [$startDate->startOfDay(), $endDate->endOfDay()]);
            })
            ->get();
        
        $totalPosts = $posts->count();
        $scheduled = $posts->where('status', 'scheduled')->count();
        $published = $posts->where('status', 'published')->count();
        $drafts = $posts->where('status', 'draft')->count();

        // 2. Aggregate Engagement from 'results' column
        $totalViews = 0;
        $totalLikes = 0;
        $totalComments = 0;
        $totalShares = 0;
        $platformCounts = ['facebook' => 0, 'twitter' => 0, 'instagram' => 0, 'linkedin' => 0, 'youtube' => 0, 'tiktok' => 0];


        $topPostsCollection = [];

        foreach ($posts as $post) {
            $postStats = ['views' => 0, 'likes' => 0, 'comments' => 0, 'shares' => 0];

            // Count Platform Usage
            if ($post->platforms) {
                foreach ($post->platforms as $platform) {
                    if (isset($platformCounts[$platform])) {
                        $platformCounts[$platform]++;
                    }
                }
            }

            // Sum Stats from Results
            if ($post->results && is_array($post->results)) {
                foreach ($post->results as $platform => $data) {
                    if (!is_array($data)) continue;

                    // Normalize to array of items (Account ID => Data)
                    // If it has 'id', it's a single item (legacy flat)
                    $items = (isset($data['id']) || isset($data['stats'])) ? [0 => $data] : $data;

                    foreach ($items as $item) {
                        if (!is_array($item)) continue;
                        $s = $this->postManagementService->parseStats($item);
                        $postStats['views'] += (int)$s['views'];
                        $postStats['likes'] += (int)$s['likes'];
                        $postStats['comments'] += (int)$s['comments'];
                        $postStats['shares'] += (int)$s['shares'];
                    }
                }
            }
            
            $totalViews += $postStats['views'];
            $totalLikes += $postStats['likes'];
            $totalComments += $postStats['comments'];
            $totalShares += $postStats['shares'];

            $engagement = $postStats['likes'] + $postStats['comments'] + $postStats['shares'];
            
            // Define Weighted Score for robust sorting
            // 20 Views = 1 Like equivalent
            $weightedScore = ($postStats['views'] * 0.05) + 
                             ($postStats['likes'] * 1.0) + 
                             ($postStats['comments'] * 2.0) + 
                             ($postStats['shares'] * 3.0);

            $post->calculated_stats = $postStats;
            $post->total_engagement = $engagement;
            $post->weighted_score = $weightedScore;
            
            $topPostsCollection[] = $post;
        }

        $totalEngagement = $totalLikes + $totalComments + $totalShares;
        $avgEngagement = $totalViews > 0 ? round(($totalEngagement / $totalViews) * 100, 2) : 0;
        
        // Sort Top Posts by Weighted Score
        usort($topPostsCollection, function($a, $b) {
            // Sort by Weighted Score Descending
            if ($a->weighted_score == $b->weighted_score) {
                 return 0;
            }
            return ($a->weighted_score > $b->weighted_score) ? -1 : 1;
        });
        $topPosts = array_slice($topPostsCollection, 0, 5);

        $totalReach = 0;
        $socialAccounts = $user->allAccessibleSocialAccounts();
        foreach ($socialAccounts as $acc) {
            if ($acc->metadata && isset($acc->metadata['stats'])) {
                // Unified key for all platforms: follower_count
                $reach = $acc->metadata['stats']['follower_count'] ?? 0;
                $totalReach += (int)$reach;
            }
        }

        $stats = [
            'total_posts' => $totalPosts,
            'scheduled' => $scheduled,
            'published' => $published,
            'drafts' => $drafts,
            'avg_engagement' => $avgEngagement,
            'total_views' => $totalViews,
            'total_likes' => $totalLikes,
            'total_comments' => $totalComments,
            'total_shares' => $totalShares,
            'total_reach' => $totalReach
        ];

        // 3. Chart Data (Dynamic Range) - PER ACCOUNT
        $labels = [];
        $accountDatasets = []; // [ account_id => [day1_stats, day2_stats...] ]
        
        // Calculate days difference
        $daysDiff = $startDate->diffInDays($endDate) + 1;
        
        // Initialize datasets for each account
        foreach ($socialAccounts as $acc) {
            $accountDatasets[$acc->id] = [
                'label' => $acc->name . ' (' . ucfirst($acc->provider) . ')',
                'provider' => $acc->provider,
                'data' => array_fill(0, $daysDiff, 0),
                'borderColor' => $this->getProviderColor($acc->provider),
                'backgroundColor' => $this->getProviderColor($acc->provider, 0.1),
                'fill' => false,
                'tension' => 0.4
            ];
        }
        
        $currentDate = $startDate->copy();
        $dayIndex = 0;

        while ($currentDate->lte($endDate)) {
            $labels[] = $currentDate->format('M j'); // e.g. "Dec 8"
            
            // Filter posts for this specific day
            // We use the same filter logic as the main query to be consistent
            $dailyPosts = $posts->filter(function($post) use ($currentDate) {
                if ($post->scheduled_at) {
                    return $post->scheduled_at->isSameDay($currentDate);
                }
                return $post->created_at->isSameDay($currentDate);
            });

            foreach ($dailyPosts as $post) {
                if ($post->results && is_array($post->results)) {
                    foreach ($post->results as $provider => $data) {
                         if (!is_array($data)) continue;
                         // Normalize
                         $items = (isset($data['id']) || isset($data['stats'])) ? [0 => $data] : $data;

                         foreach ($items as $accId => $item) {
                            if (!is_array($item)) continue;
                            
                            // Determine which account this belongs to
                            $targetAccountId = null;
                            if ($accId && $accId !== 0) {
                                $targetAccountId = $accId;
                            } else {
                                // Fallback: Try to find first account of this provider
                                $firstAcc = $socialAccounts->where('provider', $provider)->first();
                                $targetAccountId = $firstAcc ? $firstAcc->id : null;
                            }

                            if ($targetAccountId && isset($accountDatasets[$targetAccountId])) {
                                $s = $this->postManagementService->parseStats($item);
                                $totalInteraction = $s['views'] + $s['likes'] + $s['comments'] + $s['shares'];
                                
                                // Accumulate to the specific day
                                $accountDatasets[$targetAccountId]['data'][$dayIndex] += $totalInteraction;
                            }
                         }
                    }
                }
            }

            $currentDate->addDay();
            $dayIndex++;
        }

        // Re-format datasets for ChartJS (Remove keys)
        $finalDatasets = array_values($accountDatasets);

        // Calculate Platform Audience Distribution & Colors
        $platformAudience = ['facebook' => 0, 'twitter' => 0, 'instagram' => 0, 'linkedin' => 0, 'youtube' => 0, 'tiktok' => 0];
        $platformColors = [];
        foreach (array_keys($platformAudience) as $p) {
            $platformColors[] = $this->getProviderColor($p);
        }

        foreach ($socialAccounts as $acc) {
            $provider = $acc->provider ?: 'unknown';
            if (isset($platformAudience[$provider])) {
                $reach = (int)($acc->metadata['stats']['follower_count'] ?? 0);
                $platformAudience[$provider] += $reach;
            }
        }

        $chartData = [
            'labels' => $labels,
            'datasets' => $finalDatasets,
            'platform_distribution' => array_values($platformAudience),
            'platform_labels' => array_keys($platformAudience),
            'platform_colors' => $platformColors
        ];

        return view('analytics.index', compact('stats', 'chartData', 'topPosts'));
    }

    public function refreshAll()
    {
        $user = Auth::user();
        
        $accessibleAccountIds = $user->allAccessibleSocialAccounts()->pluck('id')->toArray();

        $posts = Post::where(function($q) use ($user, $accessibleAccountIds) {
            $q->where('user_id', $user->id);
            foreach ($accessibleAccountIds as $id) {
                $q->orWhereJsonContains('platform_accounts', (int)$id)
                  ->orWhereJsonContains('platform_accounts', (string)$id);
            }
        })
            ->where('status', 'published')
            ->whereNotNull('results')
            ->latest()
            ->take(20) // Take a larger batch for comprehensive refresh
            ->get();
        
        $count = 0;
        foreach ($posts as $post) {
            if ($this->postManagementService->refreshPostStats($post)) {
                $count++;
            }
        }

        // Also trigger account stats refresh in background
        \App\Jobs\RefreshAccountStats::dispatch($user->id);
        
        return back()->with('success', "Started live sync for your 20 most recent posts and accounts.");
    }

    public function export(Request $request)
    {
        $user = Auth::user();
        
        $startDate = $request->input('start_date') ? \Carbon\Carbon::parse($request->input('start_date')) : now()->subDays(29);
        $endDate = $request->input('end_date') ? \Carbon\Carbon::parse($request->input('end_date')) : now();
        
        $accessibleAccountIds = $user->allAccessibleSocialAccounts()->pluck('id')->toArray();

        $posts = Post::where(function($q) use ($user, $accessibleAccountIds) {
            $q->where('user_id', $user->id);
            foreach ($accessibleAccountIds as $id) {
                $q->orWhereJsonContains('platform_accounts', (int)$id)
                  ->orWhereJsonContains('platform_accounts', (string)$id);
            }
        })
            ->where(function($q) use ($startDate, $endDate) {
                $q->whereBetween('scheduled_at', [$startDate->startOfDay(), $endDate->endOfDay()])
                  ->orWhereBetween('created_at', [$startDate->startOfDay(), $endDate->endOfDay()]);
            })
            ->get();

        $headers = [
            "Content-type"        => "text/csv",
            "Content-Disposition" => "attachment; filename=analytics_export_" . now()->format('Y-m-d') . ".csv",
            "Pragma"              => "no-cache",
            "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
            "Expires"             => "0"
        ];

        $callback = function() use ($posts) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Date', 'Title', 'Platforms', 'Views', 'Likes', 'Comments', 'Shares', 'Total Engagement']);

            foreach ($posts as $post) {
                $stats = ['views' => 0, 'likes' => 0, 'comments' => 0, 'shares' => 0];

                // Logic to extract stats (Duplicated for safety/isolation)
                if ($post->results && is_array($post->results)) {
                    foreach ($post->results as $data) {
                        if (!is_array($data)) continue;
                        $items = (isset($data['id']) || isset($data['stats'])) ? [0 => $data] : $data;
                        foreach ($items as $item) {
                            if (!is_array($item)) continue;
                            
                            $s = $this->postManagementService->parseStats($item);
                            
                            $stats['views'] += (int)$s['views'];
                            $stats['likes'] += (int)$s['likes'];
                            $stats['comments'] += (int)$s['comments'];
                            $stats['shares'] += (int)$s['shares'];
                        }
                    }
                }

                $engagement = $stats['likes'] + $stats['comments'] + $stats['shares'];
                $date = $post->scheduled_at ? $post->scheduled_at->format('Y-m-d H:i') : $post->created_at->format('Y-m-d H:i');
                $platforms = $post->platforms ? implode(', ', $post->platforms) : '';

                fputcsv($file, [
                    $date,
                    $post->title,
                    $platforms,
                    $stats['views'],
                    $stats['likes'],
                    $stats['comments'],
                    $stats['shares'],
                    $engagement
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    private function getProviderColor($provider, $opacity = 1) {
        $colors = [
            'facebook' => "rgba(24, 119, 242, $opacity)",
            'twitter' => "rgba(0, 0, 0, $opacity)", 
            'instagram' => "rgba(228, 64, 95, $opacity)",
            'linkedin' => "rgba(10, 102, 194, $opacity)",
            'youtube' => "rgba(255, 0, 0, $opacity)",
            'tiktok' => "rgba(0, 0, 0, $opacity)",
        ];
        return $colors[$provider] ?? "rgba(108, 117, 125, $opacity)";
    }
}
