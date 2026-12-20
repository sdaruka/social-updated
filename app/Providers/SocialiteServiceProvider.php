<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Event;
use SocialiteProviders\Manager\SocialiteWasCalled;
use App\Models\SocialApp;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SocialiteServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
       // Prevent crashing during migrations if table doesn't exist yet
       // WRAPPED IN TRY-CATCH to prevent "Access Denied" form crashing artisan commands
        try {
            if (!Schema::hasTable('social_apps')) {
                return;
            }
        } catch (\Exception $e) {
            // If DB connection fails (e.g. wrong credentials), just ignore this provider
            return;
        }

        // Fetch only active providers to minimize overhead
        // Use try-catch to avoid issues during initial setup/seeding
        try {
            $socialApps = SocialApp::where('is_active', true)->get();

            foreach ($socialApps as $app) {
                // Dynamically set the config for services.{provider}
                // matching the structure in config/services.php
                Config::set("services.{$app->provider}", [
                    'client_id' => $app->client_id,
                    'client_secret' => $app->client_secret,
                    // Use a dynamic route or pull from 'settings' column if you saved it there
                    'redirect' => rtrim(config('app.url'), '/') . "/auth/{$app->provider}/callback",
                    'guzzle' => [
                        'verify' => false, // Disable SSL verification for local dev
                    ], 
                ]);
            }
        } catch (\Exception $e) {
            // Log error or silently fail if DB connection isn't ready
        }
    }
}
