<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

use Illuminate\Support\Facades\Schedule;
use App\Jobs\RefreshPostStats;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

use App\Jobs\RefreshAccountStats;

use App\Jobs\PublishScheduledPosts;
use App\Jobs\SyncAnalyticsJob;


Schedule::command('location:update')->monthly();
Schedule::job(new RefreshPostStats)->hourly();
Schedule::job(new RefreshAccountStats)->hourly();
Schedule::job(new SyncAnalyticsJob)->daily();
Schedule::job(new PublishScheduledPosts)->everyMinute();
Schedule::command('social:refresh-stats')->hourly();
Schedule::command('social-accounts:refresh')->everyThirtyMinutes();

Schedule::call(function () {
    $users = \App\Models\User::all();
    foreach ($users as $user) {
        \App\Jobs\SyncCommentsJob::dispatch($user->id, false); // Quick Sync
    }
})->everyTenMinutes();

Schedule::call(function () {
    $users = \App\Models\User::all();
    foreach ($users as $user) {
        \App\Jobs\SyncCommentsJob::dispatch($user->id, true); // Deep Sync (Signature Refresh)
    }
})->dailyAt('02:00');

// Keep Horizon running (restart only if stopped).
// Shared Hosting Fix: Run in background so schedule:run finishes and doesn't time out.
Schedule::command('horizon:ensure-running')
    ->everyMinute()
    ->withoutOverlapping(2)
    ->runInBackground()
    ->description('Start Horizon Process if not running');

// Capture Horizon metrics snapshots for dashboards.
Schedule::command('horizon:snapshot')->everyFiveMinutes();

// Force restart Horizon every hour to prevent memory leaks and stale processes
Schedule::command('horizon:terminate')->hourly();


Schedule::command('monitor:resources')->everyTenMinutes();
Schedule::command('monitor:queue-health')->everyFiveMinutes()->withoutOverlapping(2);

// Kill long-sleeping DB connections (opt-in via env).
Schedule::command('db:kill-sleeping')->everyMinute()->withoutOverlapping(4);

Schedule::command('license:verify')->daily()->runInBackground();

// Aggregate raw page_views into daily summaries & purge old data
Schedule::command('analytics:aggregate')->dailyAt('02:30')->withoutOverlapping(10);
