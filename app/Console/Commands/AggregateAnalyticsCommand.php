<?php

namespace App\Console\Commands;

use App\Models\DailyAnalytics;
use App\Models\PageView;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AggregateAnalyticsCommand extends Command
{
    protected $signature = 'analytics:aggregate
                            {--date= : Specific date to aggregate (YYYY-MM-DD), defaults to yesterday}
                            {--purge-days=0 : Purge raw page_views older than N days (0 = use config)}';

    protected $description = 'Aggregate raw page_views into daily_analytics summaries and optionally purge old data';

    public function handle(): int
    {
        $date = $this->option('date')
            ? \Carbon\Carbon::parse($this->option('date'))->toDateString()
            : now()->subDay()->toDateString();

        $this->info("Aggregating analytics for {$date}...");

        try {
            $this->aggregateDate($date);
            $this->info('Aggregation complete.');

            $purgeDays = (int) $this->option('purge-days') ?: (int) config('observability.analytics.raw_retention_days', 90);
            if ($purgeDays > 0) {
                $this->purgeOldData($purgeDays);
            }

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error('Aggregation failed: ' . $e->getMessage());
            Log::error('Analytics aggregation failed', ['date' => $date, 'error' => $e->getMessage()]);
            return self::FAILURE;
        }
    }

    private function aggregateDate(string $date): void
    {
        $query = PageView::whereDate('visited_at', $date);

        if ($query->count() === 0) {
            $this->warn("No page views found for {$date}.");
            return;
        }

        // Total page views
        $this->upsertMetric($date, 'page_views', 'total', $query->count());

        // Unique visitors (distinct session_id)
        $uniqueVisitors = (clone $query)->distinct('session_id')->count('session_id');
        $this->upsertMetric($date, 'unique_visitors', 'total', $uniqueVisitors);

        // Views by path (top 50)
        $byPath = (clone $query)
            ->select('path', DB::raw('COUNT(*) as cnt'))
            ->groupBy('path')
            ->orderByDesc('cnt')
            ->limit(50)
            ->get();

        foreach ($byPath as $row) {
            $this->upsertMetric($date, 'path', $row->path, $row->cnt);
        }

        // Unique visitors by country
        $byCountry = (clone $query)
            ->whereNotNull('country')
            ->select('country', 'country_name', DB::raw('COUNT(DISTINCT session_id) as cnt'))
            ->groupBy('country', 'country_name')
            ->orderByDesc('cnt')
            ->get();

        foreach ($byCountry as $row) {
            $key = $row->country . '|' . ($row->country_name ?: $row->country);
            $this->upsertMetric($date, 'country', $key, $row->cnt);
        }

        // Device breakdown
        $byDevice = (clone $query)
            ->whereNotNull('device_type')
            ->select('device_type', DB::raw('COUNT(DISTINCT session_id) as cnt'))
            ->groupBy('device_type')
            ->get();

        foreach ($byDevice as $row) {
            $this->upsertMetric($date, 'device', $row->device_type, $row->cnt);
        }

        // Browser breakdown
        $byBrowser = (clone $query)
            ->whereNotNull('browser')
            ->select('browser', DB::raw('COUNT(DISTINCT session_id) as cnt'))
            ->groupBy('browser')
            ->orderByDesc('cnt')
            ->limit(15)
            ->get();

        foreach ($byBrowser as $row) {
            $this->upsertMetric($date, 'browser', $row->browser, $row->cnt);
        }

        // OS breakdown
        $byOs = (clone $query)
            ->whereNotNull('os')
            ->select('os', DB::raw('COUNT(DISTINCT session_id) as cnt'))
            ->groupBy('os')
            ->orderByDesc('cnt')
            ->limit(15)
            ->get();

        foreach ($byOs as $row) {
            $this->upsertMetric($date, 'os', $row->os, $row->cnt);
        }

        $this->info("Aggregated: {$query->count()} views, {$uniqueVisitors} unique visitors.");
    }

    private function upsertMetric(string $date, string $type, string $key, int $value): void
    {
        DailyAnalytics::updateOrCreate(
            ['date' => $date, 'metric_type' => $type, 'metric_key' => $key],
            ['value' => $value]
        );
    }

    private function purgeOldData(int $days): void
    {
        $cutoff = now()->subDays($days)->toDateString();
        $deleted = PageView::where('visited_at', '<', $cutoff)->delete();

        if ($deleted > 0) {
            $this->info("Purged {$deleted} raw page_view records older than {$days} days.");
        }
    }
}
