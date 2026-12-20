<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Auth\LoginController;

Route::get('/clear-cache-temp', function() {
    \Artisan::call('config:clear');
    \Artisan::call('cache:clear');
    \Artisan::call('view:clear');
    return "All Laravel caches cleared successfully!";
});


// 1. Static Assets & Public Routes that MUST not be SPA (e.g. Sitemap, Proxy)
Route::get('/build/sw.js', function () {
    $path = public_path('build/sw.js');
    if (!file_exists($path)) {
        abort(404);
    }
    return response()->file($path, [
        'Content-Type' => 'application/javascript',
        'Service-Worker-Allowed' => '/',
    ]);
});
Route::get('/sw.js', function () {
    $path = file_exists(public_path('build/sw.js')) ? public_path('build/sw.js') : public_path('sw.js');
    if (!file_exists($path)) {
        abort(404);
    }
    return response()->file($path, [
        'Content-Type' => 'application/javascript',
        'Service-Worker-Allowed' => '/',
    ]);
});
Route::get('/sitemap.xml', [App\Http\Controllers\SitemapController::class, 'index']);
Route::get('/proxy/attachment', [App\Http\Controllers\Api\AttachmentProxyController::class, 'proxy'])->name('proxy.attachment');
Route::any('/home/central_webhook_callback', [App\Http\Controllers\Api\WebhookController::class, 'handleFacebookWebhook']);

// 2. Authentication & Social Auth (OAuth Callbacks MUST be server-side)
// Note: Regular login now uses API endpoint /api/v1/auth/login (token-based)
// Route::post('logout', [LoginController::class, 'logout'])->name('logout');
Route::any('logout', function () {
    Auth::logout();
    Session::flush();
    return response('<!DOCTYPE html>
    <html><body>
    <script>
        localStorage.removeItem("token");
        localStorage.removeItem("user");
        localStorage.removeItem("original_admin_token");
        localStorage.removeItem("original_admin_user");
        sessionStorage.clear();
        window.location.href = "/login";
    </script>
    </body></html>');
})->name('logout'); // Handles both POST (Admin) and GET (Manual)
// REQUIRED: Browser-based OAuth Redirects (Cannot be done via API/AJAX)
// These routes handle the redirect to Google/Facebook and the return callback.
Route::get('/auth/{provider}', [LoginController::class, 'redirectToProvider'])->name('login.social');
Route::get('/auth/{provider}/callback', [LoginController::class, 'handleProviderCallback']);

// Horizon SSO Bridge (Must be before SPA catch-all)
Route::get('/admin/horizon/sso', [\App\Http\Controllers\Admin\HorizonProxyController::class, 'connect'])
    ->name('horizon.sso')
    ->middleware('signed');

// 3. Protected Backend Routes
Route::middleware(['auth'])->group(function () {
    // Invoices & Transactions moved to API
});
// NOTE: OAuth redirects MUST remain in web.php (not API) because OAuth providers require browser redirects
// Route::get('/social-accounts/connect/{provider}', [SocialAccountController::class, 'redirectToProvider'])->name('social-accounts.connect')->middleware('plan_limit:social_accounts');
// Route::get('/social-accounts/callback/{provider}', [SocialAccountController::class, 'handleProviderCallback'])->name('social-accounts.callback')->middleware('plan_limit:social_accounts');
// Route::get('/social-accounts/tiktok-consent', [SocialAccountController::class, 'showTikTokConsent'])->name('social-accounts.tiktok.consent');
// Route::get('/social-accounts/tiktok-authorize', [SocialAccountController::class, 'authorizeTikTok'])->name('social-accounts.tiktok.authorize');

// Web Setup Wizard (Installer)
use App\Http\Controllers\InstallController;

Route::prefix('install')->middleware(['web'])->group(function () {
    Route::get('/', [InstallController::class, 'welcome'])->name('install.welcome');
    Route::get('/permissions', [InstallController::class, 'permissions'])->name('install.permissions');
    Route::get('/license', [InstallController::class, 'license'])->name('install.license');
    Route::post('/license/verify', [InstallController::class, 'verifyLicense'])->name('install.verify');
    Route::post('/license/trial', [InstallController::class, 'startTrial'])->name('install.start_trial');
    Route::get('/database', [InstallController::class, 'database'])->name('install.database');
    Route::post('/database/setup', [InstallController::class, 'setupDatabase'])->name('install.setup_db');
    Route::get('/migrate', [InstallController::class, 'migrate'])->name('install.migrate');
    Route::post('/migrate/run', [InstallController::class, 'runMigration'])->name('install.run_migration');
    Route::get('/admin', [InstallController::class, 'admin'])->name('install.admin');
    Route::post('/admin/setup', [InstallController::class, 'setupAdmin'])->name('install.setup_admin');
    Route::get('/complete', [InstallController::class, 'complete'])->name('install.complete');
});

// Trial & Activation Routes
Route::get('/trial-expired', function () {
    return view('installer.trial-expired');
})->name('trial.expired');

Route::post('/activate-license', [App\Http\Controllers\TrialAuthController::class, 'activate'])->name('license.activate');

// 4. SPA Entry Point catch-all
// We allow ANY route to return the 'spa' view. 
// The SPA's Vue Router handles authentication and authorization (via state preserved in LocalStorage/SessionStorage).
// Exclude 'api', 'sanctum', and 'up' (Health) routes.
// PWA Manifest (Handle both .json and .webmanifest requests)
Route::get('/manifest.json', function () {
    return response()->file(public_path('build/manifest.webmanifest'), [
        'Content-Type' => 'application/manifest+json',
    ]);
});

Route::get('/manifest.webmanifest', function () {
    return response()->file(public_path('build/manifest.webmanifest'), [
        'Content-Type' => 'application/manifest+json',
    ]);
});

Route::get('/login', function () {
    return view('spa');
})->name('login');

Route::get('/health', [\App\Http\Controllers\Api\V1\HealthController::class, 'basic']);

Route::get('/{any?}', function () {
    return view('spa');
})->where('any', '^(?!api|sanctum|_debugbar|up|horizon|health).*$')->name('spa');

// 5. Legacy/Compatibility redirects
Route::get('/home', function () {
    return redirect('/dashboard');
})->name('home');
