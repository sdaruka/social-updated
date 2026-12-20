<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Models\Post;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $currentUser = Auth::user();
        $viewingUser = $currentUser;
        $users = [];

        if ($currentUser->role === 'admin') {
            $users = \App\Models\User::orderBy('name')->get(['id', 'name', 'email']);
            
            if ($request->filled('user_id')) {
                $viewingUser = \App\Models\User::find($request->user_id);
                if (!$viewingUser) {
                    $viewingUser = $currentUser;
                }
            }
        }

        // Fetch stats
        $accessibleAccounts = $viewingUser->allAccessibleSocialAccounts();
        
        $stats = [
            'connected_accounts' => $accessibleAccounts->count(),
            'scheduled_posts' => Post::where(function($q) use ($viewingUser, $accessibleAccounts) {
                $q->where('user_id', $viewingUser->id);
                foreach ($accessibleAccounts as $acc) {
                    $q->orWhereJsonContains('platform_accounts', (int)$acc->id)
                      ->orWhereJsonContains('platform_accounts', (string)$acc->id);
                }
            })->where('status', 'scheduled')->count(),
            'published_posts' => Post::where(function($q) use ($viewingUser, $accessibleAccounts) {
                $q->where('user_id', $viewingUser->id);
                foreach ($accessibleAccounts as $acc) {
                    $q->orWhereJsonContains('platform_accounts', (int)$acc->id)
                      ->orWhereJsonContains('platform_accounts', (string)$acc->id);
                }
            })->where('status', 'published')->count(),
            'media_count' => DB::table('media')->where('user_id', $viewingUser->id)->count(),
        ];

        // Aggregate Audience (Followers)
        $totalAudience = 0;
        foreach ($accessibleAccounts as $acc) {
            if ($acc->metadata && isset($acc->metadata['stats'])) {
                $totalAudience += (int)($acc->metadata['stats']['follower_count'] ?? 0);
            }
        }
        $stats['total_audience'] = $totalAudience;

        // Aggregate Engagement (Likes, Comments, Views, Shares) from Posts
        $posts = Post::where(function($q) use ($viewingUser, $accessibleAccounts) {
                $q->where('user_id', $viewingUser->id);
                foreach ($accessibleAccounts as $acc) {
                    $q->orWhereJsonContains('platform_accounts', (int)$acc->id)
                      ->orWhereJsonContains('platform_accounts', (string)$acc->id);
                }
            })->whereNotNull('results')->get();
        $totalLikes = 0;
        $totalComments = 0;
        $totalViews = 0;
        $totalShares = 0;

        // Helper to extract stats (Inline to avoid class dependency issues if not shared)
        $extractStats = function ($data) {
            $s = ['view_count' => 0, 'like_count' => 0, 'comment_count' => 0, 'share_count' => 0];
            
            // Check if 'stats' key exists directly (New Format)
            if (isset($data['stats'])) {
                $s['view_count'] = $data['stats']['viewCount'] ?? $data['stats']['views'] ?? $data['stats']['view_count'] ?? 0;
                $s['like_count'] = $data['stats']['likeCount'] ?? $data['stats']['likes'] ?? $data['stats']['like_count'] ?? 0;
                $s['comment_count'] = $data['stats']['commentCount'] ?? $data['stats']['comments'] ?? $data['stats']['comment_count'] ?? 0;
                $s['share_count'] = $data['stats']['shareCount'] ?? $data['stats']['shares'] ?? $data['stats']['share_count'] ?? 0;
                return $s;
            }
            
            // Check for stats at root level (Legacy Format)
            if (isset($data['viewCount']) || isset($data['views']) || isset($data['view_count'])) {
                $s['view_count'] = $data['viewCount'] ?? $data['views'] ?? $data['view_count'] ?? 0;
                $s['like_count'] = $data['likeCount'] ?? $data['likes'] ?? $data['like_count'] ?? 0;
                $s['comment_count'] = $data['commentCount'] ?? $data['comments'] ?? $data['comment_count'] ?? 0;
                $s['share_count'] = $data['shareCount'] ?? $data['shares'] ?? $data['share_count'] ?? 0;
                return $s;
            }
            return $s;
        };

        foreach ($posts as $p) {
            $results = $p->results ?? [];
            foreach ($results as $platform => $data) {
                if (!is_array($data)) continue;
                
                // Normalize to array of items (Account ID => Data)
                $items = (isset($data['id']) || isset($data['stats'])) ? [0 => $data] : $data;

                foreach ($items as $item) {
                    if (!is_array($item)) continue;
                    $s = $extractStats($item);
                    $totalViews += (int)$s['view_count'];
                    $totalLikes += (int)$s['like_count'];
                    $totalComments += (int)$s['comment_count'];
                    $totalShares += (int)$s['share_count'];
                }
            }
        }
        $stats['total_likes'] = $totalLikes;
        $stats['total_comments'] = $totalComments;
        $stats['total_views'] = $totalViews;
        $stats['total_shares'] = $totalShares;

        // Fetch recent activity (posts)
        $recentPosts = Post::where(function($q) use ($viewingUser, $accessibleAccounts) {
                $q->where('user_id', $viewingUser->id);
                foreach ($accessibleAccounts as $acc) {
                    $q->orWhereJsonContains('platform_accounts', (int)$acc->id)
                      ->orWhereJsonContains('platform_accounts', (string)$acc->id);
                }
            })
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();

        // Fetch latest invoice
        $latestInvoice = \App\Models\Invoice::where('user_id', $viewingUser->id)
            ->orderBy('created_at', 'desc')
            ->first();

        return view('dashboard', compact('stats', 'recentPosts', 'users', 'viewingUser', 'latestInvoice'));
    }
}
