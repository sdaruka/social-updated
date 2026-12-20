<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Live\WhipHealthCheckService;
use App\Services\System\HealthReportService;
use App\Services\System\SocialTokenHealthService;
use App\Services\System\ServerMonitor;
use App\Traits\SanitizesUtf8;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    use SanitizesUtf8;

    public function __construct(
        private readonly SocialTokenHealthService $tokenHealthService
    ) {
    }

    public function index()
    {
        $this->authorize('view_dashboard');

        try {
            // Fetch system stats
            $stats = [
                'total_users' => User::count(),
                'total_posts' => DB::table('posts')->count(),
                'post_status_counts' => DB::table('posts')
                    ->selectRaw('status, count(*) as total')
                    ->groupBy('status')
                    ->pluck('total', 'status'),
                'total_plans' => \App\Models\Plan::where('is_active', true)->count(),
                'active_plans' => User::where('plan_expires_at', '>', now())->count(),
                'revenue_by_currency' => \App\Models\Order::where('status', 'paid')
                    ->selectRaw('currency, sum(amount) as total')
                    ->groupBy('currency')
                    ->pluck('total', 'currency'),
                'token_ops' => $this->tokenHealthService->widgetMetrics(),
            ];

            $stats['monthly_growth'] = User::selectRaw('count(*) as count, DATE_FORMAT(created_at, "%b") as month, DATE_FORMAT(created_at, "%Y-%m") as sort_month')
                ->where('created_at', '>=', now()->subMonths(6))
                ->groupBy('month', 'sort_month')
                ->orderBy('sort_month')
                ->get();

            // Platform usage (Published only)
            $platformStats = [];
            DB::table('posts')->where('status', 'published')->select('platforms')->orderBy('id')->chunk(500, function ($posts) use (&$platformStats) {
                foreach ($posts as $post) {
                    if ($post->platforms) {
                        $platforms = json_decode($post->platforms, true);
                        if (is_array($platforms)) {
                            foreach ($platforms as $p) {
                                $platformStats[$p] = ($platformStats[$p] ?? 0) + 1;
                            }
                        }
                    }
                }
            });
            $stats['platform_stats'] = $platformStats;

            // Fetch recent registrations
            $recentUsers = User::orderBy('created_at', 'desc')->limit(5)->get();

            // Issue Center (Failed posts)
            $failedPosts = DB::table('posts')
                ->join('users', 'posts.user_id', '=', 'users.id')
                ->where('posts.status', 'failed')
                ->orderBy('posts.updated_at', 'desc')
                ->limit(5)
                ->get(['posts.id', 'posts.updated_at as failed_at', 'users.name as user_name', 'posts.content']);

            // Webhook Health
            $webhookHealth = [
                'facebook' => \Illuminate\Support\Facades\Cache::get('webhook_last_received_facebook'),
                'instagram' => \Illuminate\Support\Facades\Cache::get('webhook_last_received_instagram'),
                'tiktok' => \Illuminate\Support\Facades\Cache::get('webhook_last_received_tiktok'),
                'youtube' => \Illuminate\Support\Facades\Cache::get('webhook_last_received_youtube'),
            ];

            $payload = [
                'success' => true,
                'stats' => $stats,
                'recentUsers' => $recentUsers,
                'failedPosts' => $failedPosts,
                'webhookHealth' => $webhookHealth
            ];

            return response()->json($this->sanitizeDataUtf8($payload));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Dashboard 500 error', ['msg' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            return response()->json(['success' => false, 'error' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()], 500);
        }
    }

    public function systemHealth(ServerMonitor $monitor, HealthReportService $healthReportService)
    {
        $this->authorize('view_dashboard');

        $detailed = $healthReportService->reportDetailed();

        $payload = [
            'success' => true,
            'status' => $detailed['status'],
            'trace_id' => $detailed['trace_id'] ?? null,
            'health' => $monitor->getStats(),
            'detailed' => $detailed,
        ];

        return response()->json($this->sanitizeDataUtf8($payload));
    }

    public function whipHealth(WhipHealthCheckService $whipHealthCheckService)
    {
        $this->authorize('view_dashboard');

        $report = $whipHealthCheckService->report();

        return response()->json($this->sanitizeDataUtf8([
            'success' => true,
            'data' => $report,
        ]));
    }
}
