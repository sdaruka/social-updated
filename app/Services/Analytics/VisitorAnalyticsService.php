<?php

namespace App\Services\Analytics;

use App\Models\DailyAnalytics;
use App\Models\PageView;
use Illuminate\Support\Facades\DB;

class VisitorAnalyticsService
{
    /**
     * Live stats: active visitors in last N minutes.
     */
    public function liveVisitors(int $minutes = 5): int
    {
        return PageView::active($minutes)
            ->distinct('session_id')
            ->count('session_id');
    }

    /**
     * Today's real-time stats from raw page_views.
     */
    public function todayStats(): array
    {
        $today = PageView::today();

        return [
            'page_views' => (clone $today)->count(),
            'unique_visitors' => (clone $today)->distinct('session_id')->count('session_id'),
            'unique_users' => (clone $today)->whereNotNull('user_id')->distinct('user_id')->count('user_id'),
            'top_pages' => (clone $today)
                ->select('path', DB::raw('COUNT(*) as views'))
                ->groupBy('path')
                ->orderByDesc('views')
                ->limit(5)
                ->get()
                ->toArray(),
        ];
    }

    /**
     * Dashboard overview combining today + period aggregates.
     */
    public function dashboard(string $period = '30d'): array
    {
        return [
            'today' => $this->todayStats(),
            'live_visitors' => $this->liveVisitors(),
            'trend' => $this->visitorTrend($period),
            'top_countries' => $this->topCountries($period),
            'top_pages' => $this->topPages($period),
            'devices' => $this->deviceBreakdown($period),
            'browsers' => $this->browserBreakdown($period),
            'summary' => $this->periodSummary($period),
        ];
    }

    /**
     * Daily visitor trend for chart.
     */
    public function visitorTrend(string $period = '30d'): array
    {
        return DailyAnalytics::forPeriod($period)
            ->ofType('unique_visitors')
            ->where('metric_key', 'total')
            ->orderBy('date')
            ->get(['date', 'value'])
            ->map(fn ($row) => [
                'date' => $row->date->format('M d'),
                'visitors' => $row->value,
            ])
            ->toArray();
    }

    /**
     * Top countries by visitor count.
     */
    public function topCountries(string $period = '30d', int $limit = 10): array
    {
        return DailyAnalytics::forPeriod($period)
            ->ofType('country')
            ->select('metric_key', DB::raw('SUM(value) as total'))
            ->groupBy('metric_key')
            ->orderByDesc('total')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'country' => $row->metric_key,
                'visitors' => (int) $row->total,
            ])
            ->toArray();
    }

    /**
     * Top pages by view count.
     */
    public function topPages(string $period = '30d', int $limit = 10): array
    {
        return DailyAnalytics::forPeriod($period)
            ->ofType('path')
            ->select('metric_key', DB::raw('SUM(value) as total'))
            ->groupBy('metric_key')
            ->orderByDesc('total')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'path' => $row->metric_key,
                'views' => (int) $row->total,
            ])
            ->toArray();
    }

    /**
     * Device type breakdown.
     */
    public function deviceBreakdown(string $period = '30d'): array
    {
        return DailyAnalytics::forPeriod($period)
            ->ofType('device')
            ->select('metric_key', DB::raw('SUM(value) as total'))
            ->groupBy('metric_key')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'device' => $row->metric_key,
                'count' => (int) $row->total,
            ])
            ->toArray();
    }

    /**
     * Browser breakdown.
     */
    public function browserBreakdown(string $period = '30d'): array
    {
        return DailyAnalytics::forPeriod($period)
            ->ofType('browser')
            ->select('metric_key', DB::raw('SUM(value) as total'))
            ->groupBy('metric_key')
            ->orderByDesc('total')
            ->limit(8)
            ->get()
            ->map(fn ($row) => [
                'browser' => $row->metric_key,
                'count' => (int) $row->total,
            ])
            ->toArray();
    }

    /**
     * Period summary totals.
     */
    public function periodSummary(string $period = '30d'): array
    {
        $pageViews = DailyAnalytics::forPeriod($period)
            ->ofType('page_views')
            ->where('metric_key', 'total')
            ->sum('value');

        $uniqueVisitors = DailyAnalytics::forPeriod($period)
            ->ofType('unique_visitors')
            ->where('metric_key', 'total')
            ->sum('value');

        return [
            'total_page_views' => (int) $pageViews,
            'total_unique_visitors' => (int) $uniqueVisitors,
        ];
    }
}
