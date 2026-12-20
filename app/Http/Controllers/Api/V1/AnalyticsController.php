<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\BuildsAnalyticsPayload;
use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Services\Analytics\Actions\DetermineBestPostTimeAction;
use App\Services\PostManagementService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;

class AnalyticsController extends Controller
{
    use BuildsAnalyticsPayload;

    public function __construct(
        protected PostManagementService $postManagementService,
    ) {
    }

    public function index(Request $request)
    {
        $user = Auth::user();

        $plan = $user->plan;
        $retentionDays = $plan ? ($plan->features['analytics_retention_days'] ?? 30) : 30;

        $endDate = $request->input('end_date') ? Carbon::parse($request->input('end_date')) : now();

        if ($retentionDays !== -1) {
            $maxPastDate = now()->subDays($retentionDays);
            if ($request->input('start_date') && Carbon::parse($request->input('start_date'))->lt($maxPastDate)) {
                $startDate = $maxPastDate;
            } else {
                $startDate = $request->input('start_date')
                    ? Carbon::parse($request->input('start_date'))
                    : now()->subDays(min(29, $retentionDays));
            }
        } else {
            $startDate = $request->input('start_date') ? Carbon::parse($request->input('start_date')) : now()->subDays(29);
        }

        $cacheKey = "analytics:overview:{$startDate->timestamp}:{$endDate->timestamp}";

        $data = Cache::tags(["user_{$user->id}_analytics"])->remember($cacheKey, 600, function () use ($user, $startDate, $endDate) {
            $daysDiff = $startDate->diffInDays($endDate) + 1;
            $prevEndDate = $startDate->copy()->subDay();
            $prevStartDate = $prevEndDate->copy()->subDays($daysDiff - 1);

            $currentPosts = $this->getPostsForPeriod($user, $startDate, $endDate);
            $previousPosts = $this->getPostsForPeriod($user, $prevStartDate, $prevEndDate);

            $currentStats = $this->calculateOverviewStats($currentPosts, $user, $startDate, $endDate);
            $previousStats = $this->calculateOverviewStats($previousPosts, $user, $prevStartDate, $prevEndDate);

            $stats = $currentStats;
            $stats['total_views_trend'] = $this->calculateTrend($currentStats['total_views'], $previousStats['total_views']);
            $stats['total_likes_trend'] = $this->calculateTrend($currentStats['total_likes'], $previousStats['total_likes']);
            $stats['avg_engagement_trend'] = $this->calculateTrend($currentStats['avg_engagement'], $previousStats['avg_engagement']);
            $stats['total_reach_trend'] = $this->calculateTrend($currentStats['total_reach'], $previousStats['total_reach']);

            return [
                'stats' => $stats,
                'chart_data' => $this->calculateChartData($currentPosts, $startDate, $endDate, $user),
                'top_posts' => $this->getTopPosts($currentPosts),
                'platform_stats' => $this->calculatePlatformStats($currentPosts, $user),
                'best_time_data' => $this->calculateBestTime($currentPosts),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function refreshAll()
    {
        $user = Auth::user();

        $accessibleAccountIds = $user->allAccessibleSocialAccounts()->pluck('id')->toArray();

        $posts = Post::where(function ($q) use ($user, $accessibleAccountIds) {
            $q->where('user_id', $user->id);
            foreach ($accessibleAccountIds as $id) {
                $q->orWhereJsonContains('platform_accounts', (int) $id)
                    ->orWhereJsonContains('platform_accounts', (string) $id);
            }
        })
            ->where('status', 'published')
            ->whereNotNull('results')
            ->latest()
            ->take(20)
            ->get();

        $count = 0;
        foreach ($posts as $post) {
            if (!$post instanceof Post) {
                continue;
            }
            if ($this->postManagementService->refreshPostStats($post)) {
                $count++;
            }
        }

        \App\Jobs\RefreshAccountStats::dispatch($user->id);

        return response()->json([
            'success' => true,
            'message' => "Started live sync for $count posts and accounts.",
        ]);
    }

    public function export(Request $request)
    {
        $user = Auth::user();

        $startDate = $request->input('start_date') ? Carbon::parse($request->input('start_date')) : now()->subDays(29);
        $endDate = $request->input('end_date') ? Carbon::parse($request->input('end_date')) : now();

        $posts = $this->getPostsForPeriod($user, $startDate, $endDate);

        $headers = [
            'Content-type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename=analytics_export_' . now()->format('Y-m-d') . '.csv',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = function () use ($posts, $startDate, $endDate) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Report Date Range', $startDate->format('Y-m-d') . ' to ' . $endDate->format('Y-m-d')]);
            fputcsv($file, []);
            fputcsv($file, ['Date', 'Title', 'Platforms', 'Views', 'Likes', 'Comments', 'Shares', 'Total Engagement']);

            foreach ($posts as $post) {
                $stats = ['views' => 0, 'likes' => 0, 'comments' => 0, 'shares' => 0];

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
                            $parsed = $this->postManagementService->parseStats($item);
                            $stats['views'] += (int) $parsed['views'];
                            $stats['likes'] += (int) $parsed['likes'];
                            $stats['comments'] += (int) $parsed['comments'];
                            $stats['shares'] += (int) $parsed['shares'];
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
                    $engagement,
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function recommendedBestTimes(Request $request, DetermineBestPostTimeAction $determineBestPostTimeAction)
    {
        $user = Auth::user();
        $platform = $request->input('platform');

        $result = $determineBestPostTimeAction->execute($user, $platform);

        return response()->json($result);
    }
}
