<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Broadcast;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\Admin\PlanController;
use App\Http\Controllers\Api\V1\Admin\RoleController;
use App\Http\Controllers\Api\V1\Admin\PermissionController;
use App\Http\Controllers\Api\V1\SchedulingController;
use App\Http\Controllers\Api\WebhookController;
use App\Http\Controllers\Api\V1\System\PrometheusController;

Route::prefix('v1')->group(function () {
    // Auth Routes
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:5,1');

    // Public Webhooks
    Route::match(['get', 'post'], '/webhooks/post-stats', [WebhookController::class, 'handlePostStats']);
    Route::match(['get', 'post'], '/webhooks/facebook', [WebhookController::class, 'handleFacebookWebhook']);
    Route::match(['get', 'post'], '/webhooks/instagram', [WebhookController::class, 'handleInstagramWebhook']);
    Route::match(['get', 'post'], '/webhooks/tiktok', [WebhookController::class, 'handleTikTokWebhook']);
    Route::match(['get', 'post'], '/webhooks/youtube', [WebhookController::class, 'handleYouTubeWebhook']);
    Route::get('/checkout/verify/stripe', [\App\Http\Controllers\Api\V1\CheckoutController::class, 'verifyStripe'])->name('api.checkout.verify.stripe');
    Route::get('/checkout/verify/paypal', [\App\Http\Controllers\Api\V1\CheckoutController::class, 'verifyPaypal'])->name('api.checkout.verify.paypal');
    // Social Auth Callback (Must be public as it comes from external redirect without Auth Header)
    Route::get('/social-accounts/auth/callback/{provider}', [\App\Http\Controllers\Api\V1\SocialAccountController::class, 'handleCallback'])->name('api.social-accounts.callback');

    // Public Data
    Route::get('/plans', [\App\Http\Controllers\Api\V1\PublicController::class, 'plans'])->middleware('license.extended');
    Route::get('/openapi', [\App\Http\Controllers\Api\V1\OpenApiController::class, 'show']);

    // System Health
    Route::get('/health', [\App\Http\Controllers\Api\V1\HealthController::class, 'basic']);
    Route::get('/health/detailed', [\App\Http\Controllers\Api\V1\HealthController::class, 'detailed']);
    Route::get('/health/components/{component}', [\App\Http\Controllers\Api\V1\HealthController::class, 'component']);

    // Changelog
    Route::get('/changelog/latest', [\App\Http\Controllers\Api\V1\ChangelogController::class, 'index']);
    Route::get('/changelog/all', [\App\Http\Controllers\Api\V1\ChangelogController::class, 'all']);

    // Protected Routes
    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::put('/auth/password', [AuthController::class, 'changePassword']);
        Route::post('/auth/logout-others', [AuthController::class, 'logoutOthers']);

        // User Profile
        Route::put('/user/profile', [\App\Http\Controllers\Api\V1\UserController::class, 'update']);
        Route::get('/user/location', [\App\Http\Controllers\Api\V1\UserController::class, 'geoLocate']);
        Route::post('/user/export', [\App\Http\Controllers\Api\V1\UserController::class, 'export']);
        Route::get('/user/export/download', [\App\Http\Controllers\Api\V1\UserController::class, 'downloadExport'])->name('api.user.export.download');
        Route::delete('/user/account', [\App\Http\Controllers\Api\V1\UserController::class, 'destroyAccount']);

        // Two-Factor Authentication
        Route::post('/user/two-factor-authentication', [\App\Http\Controllers\Api\V1\TwoFactorController::class, 'store']);
        Route::post('/user/confirmed-two-factor-authentication', [\App\Http\Controllers\Api\V1\TwoFactorController::class, 'confirm']);
        Route::delete('/user/two-factor-authentication', [\App\Http\Controllers\Api\V1\TwoFactorController::class, 'destroy']);

        // Admin Routes
        // Note: Admin role bypasses these checks via Gate::before in AppServiceProvider
        Route::prefix('admin')->group(function () {

            // System Monitoring
            Route::get('metrics', [\App\Http\Controllers\Api\V1\System\MetricsController::class, 'index']);
            Route::get('metrics/token-health', [\App\Http\Controllers\Api\V1\System\MetricsController::class, 'tokenHealth']);
            Route::get('metrics/prometheus', [PrometheusController::class, 'index'])->middleware('can:view_dashboard');
            Route::post('token-ops/accounts/{socialAccount}/retry-refresh', [\App\Http\Controllers\Api\V1\System\TokenOpsController::class, 'retryAccount']);
            Route::post('token-ops/retry-refresh', [\App\Http\Controllers\Api\V1\System\TokenOpsController::class, 'retryBulk']);

            // Roles & Permissions
            Route::middleware('can:view_roles')->group(function () {
                Route::get('roles', [RoleController::class, 'index']);
                Route::get('permissions', [PermissionController::class, 'index']);
            });
            Route::middleware('can:create_roles')->post('roles', [RoleController::class, 'store']);
            Route::middleware('can:edit_roles')->put('roles/{role}', [RoleController::class, 'update']);
            Route::middleware('can:delete_roles')->delete('roles/{role}', [RoleController::class, 'destroy']);

            // Permissions Management (usually restricted to high-level admins/roles with this specific permission)
            Route::post('permissions', [PermissionController::class, 'store'])->middleware('can:manage_roles'); // Grouping under manage_roles for now

            // Users
            Route::middleware('can:view_users')->group(function () {
                Route::get('users', [\App\Http\Controllers\Api\V1\Admin\UserController::class, 'index']);
                Route::get('users/create', [\App\Http\Controllers\Api\V1\Admin\UserController::class, 'create']);
                Route::get('users/{user}/edit', [\App\Http\Controllers\Api\V1\Admin\UserController::class, 'edit']);
                Route::get('users/{user}/manager-assets', [\App\Http\Controllers\Api\V1\Admin\UserController::class, 'getManagerAssets']);
            });
            Route::post('users', [\App\Http\Controllers\Api\V1\Admin\UserController::class, 'store'])->middleware('can:create_users');
            Route::put('users/{user}', [\App\Http\Controllers\Api\V1\Admin\UserController::class, 'update'])->middleware('can:edit_users');
            Route::delete('users/{user}', [\App\Http\Controllers\Api\V1\Admin\UserController::class, 'destroy'])->middleware('can:delete_users');

            Route::post('users/{user}/impersonate', [AuthController::class, 'impersonate'])->middleware('role:admin'); // Keep sensitive impersonation as admin-only for safety

            // Plans
            Route::middleware(['can:view_plans', 'license.extended'])->group(function () {
                Route::get('plans', [PlanController::class, 'index']);
                Route::get('plans/{plan}', [PlanController::class, 'show']);
            });
            Route::post('plans', [PlanController::class, 'store'])->middleware(['can:create_plans', 'license.extended']);
            Route::put('plans/{plan}', [PlanController::class, 'update'])->middleware(['can:edit_plans', 'license.extended']);
            Route::delete('plans/{plan}', [PlanController::class, 'destroy'])->middleware(['can:delete_plans', 'license.extended']);

            // Social Apps
            Route::apiResource('social-apps', \App\Http\Controllers\Admin\SocialAppController::class)->middleware('can:manage_settings');

            // AI Settings
            Route::prefix('ai-settings')->middleware('can:manage_settings')->group(function () {
                Route::get('/', [\App\Http\Controllers\Admin\AIConfigurationController::class, 'index']);
                Route::post('/', [\App\Http\Controllers\Admin\AIConfigurationController::class, 'update']);
                Route::post('/toggle', [\App\Http\Controllers\Admin\AIConfigurationController::class, 'toggleStatus']);
                Route::post('/test', [\App\Http\Controllers\Admin\AIConfigurationController::class, 'testConnection']);
                Route::post('/fetch-models', [\App\Http\Controllers\Admin\AIConfigurationController::class, 'fetchModels']);
                Route::delete('/{provider}', [\App\Http\Controllers\Admin\AIConfigurationController::class, 'destroy']);
            });

            // System Logs
            Route::get('/logs', [\App\Http\Controllers\Admin\LogController::class, 'index'])->middleware('can:view_logs');
            Route::delete('/logs', [\App\Http\Controllers\Admin\LogController::class, 'clear'])->middleware('can:delete_logs');

            // Dashboard & Health
            Route::get('/dashboard', [\App\Http\Controllers\Admin\DashboardController::class, 'index'])->middleware('can:view_dashboard');
            Route::get('/system-health', [\App\Http\Controllers\Admin\DashboardController::class, 'systemHealth'])->middleware('can:view_dashboard');
            Route::get('/live/whip-health', [\App\Http\Controllers\Admin\DashboardController::class, 'whipHealth'])->middleware('can:view_dashboard');

            // Visitor Analytics
            Route::prefix('analytics')->middleware('can:view_dashboard')->group(function () {
                Route::get('/overview', [\App\Http\Controllers\Api\V1\Admin\AnalyticsController::class, 'overview']);
                Route::get('/visitors', [\App\Http\Controllers\Api\V1\Admin\AnalyticsController::class, 'visitors']);
                Route::get('/countries', [\App\Http\Controllers\Api\V1\Admin\AnalyticsController::class, 'countries']);
                Route::get('/pages', [\App\Http\Controllers\Api\V1\Admin\AnalyticsController::class, 'pages']);
                Route::get('/devices', [\App\Http\Controllers\Api\V1\Admin\AnalyticsController::class, 'devices']);
                Route::get('/live', [\App\Http\Controllers\Api\V1\Admin\AnalyticsController::class, 'live']);
            });

            // Horizon SSO
            Route::get('/horizon/auth', [\App\Http\Controllers\Api\V1\Admin\HorizonController::class, 'auth']);

            // Payment Settings
            Route::get('/payment-settings', [\App\Http\Controllers\Admin\PaymentGatewayController::class, 'index'])->middleware('can:view_settings');
            Route::put('/payment-settings', [\App\Http\Controllers\Admin\PaymentGatewayController::class, 'update'])->middleware('can:edit_settings');

            // Revenue & Orders
            Route::get('/orders', [\App\Http\Controllers\Admin\OrderController::class, 'index'])->middleware('can:view_orders');
            Route::get('/orders/{order}', [\App\Http\Controllers\Admin\OrderController::class, 'show'])->middleware('can:view_orders');

            // Manage Posts
            Route::get('/posts', [\App\Http\Controllers\Admin\PostController::class, 'index'])->middleware('can:view_posts');

            // Global Search
            Route::get('/search', [\App\Http\Controllers\Admin\SearchController::class, 'globalSearch'])->middleware('can:view_search');

            // Social App Testing Routes
            Route::prefix('social')->middleware('can:manage_settings')->group(function () {
                Route::post('/{platform}/test', [\App\Http\Controllers\Admin\SocialAppController::class, 'testConnection']);
                Route::get('/{platform}/scopes', [\App\Http\Controllers\Admin\SocialAppController::class, 'getScopes']);
            });

            // WooCommerce
            Route::prefix('woocommerce')->middleware('can:manage_settings')->group(function () {
                Route::get('/gst-slabs', [\App\Http\Controllers\Api\V1\Admin\WooCommerceGstSlabController::class, 'index']);
                Route::post('/gst-slabs', [\App\Http\Controllers\Api\V1\Admin\WooCommerceGstSlabController::class, 'store']);
                Route::put('/gst-slabs/{slab}', [\App\Http\Controllers\Api\V1\Admin\WooCommerceGstSlabController::class, 'update']);
                Route::delete('/gst-slabs/{slab}', [\App\Http\Controllers\Api\V1\Admin\WooCommerceGstSlabController::class, 'destroy']);

                Route::post('/products/from-ai', [\App\Http\Controllers\Api\V1\Admin\WooCommerceProductController::class, 'createFromAI']);
                Route::post('/products/variable', [\App\Http\Controllers\Api\V1\Admin\WooCommerceProductController::class, 'buildVariable']);
                Route::post('/gst-profiles', [\App\Http\Controllers\Api\V1\Admin\WooCommerceGstProfileController::class, 'store']);
            });
        });

        // Dashboard
        Route::get('/dashboard/stats', [\App\Http\Controllers\Api\V1\DashboardStatsController::class, 'index']);
        Route::get('/analytics', [\App\Http\Controllers\Api\V1\AnalyticsController::class, 'index']);
        Route::get('/analytics/recommended-best-times', [\App\Http\Controllers\Api\V1\AnalyticsController::class, 'recommendedBestTimes']);

        // User Transactions
        Route::get('/transactions', [\App\Http\Controllers\Api\V1\TransactionController::class, 'index']);

        // Social Accounts
        Route::get('/social-accounts', [\App\Http\Controllers\Api\V1\SocialAccountController::class, 'index']);

        // Social Auth API
        Route::get('/social-accounts/auth/init', [\App\Http\Controllers\Api\V1\SocialAccountController::class, 'initAuth']);
        // Callback moved to public section
        Route::get('/social-accounts/auth/pages', [\App\Http\Controllers\Api\V1\SocialAccountController::class, 'getPages']);
        Route::post('/social-accounts/auth/pages', [\App\Http\Controllers\Api\V1\SocialAccountController::class, 'storePages']);

        Route::put('/social-accounts/{socialAccount}', [\App\Http\Controllers\Api\V1\SocialAccountController::class, 'update']);
        Route::post('/social-accounts/{socialAccount}/toggle', [\App\Http\Controllers\Api\V1\SocialAccountController::class, 'toggle']);
        Route::post('/social-accounts/{socialAccount}/refresh', [\App\Http\Controllers\Api\V1\SocialAccountController::class, 'refresh']);
        Route::delete('/social-accounts/{socialAccount}', [\App\Http\Controllers\Api\V1\SocialAccountController::class, 'destroy']);

        // Media Library
        Route::get('/media', [\App\Http\Controllers\Api\V1\MediaController::class, 'index']);
        Route::post('/media/upload', [\App\Http\Controllers\Api\V1\MediaController::class, 'upload']);
        Route::get('/media/import/list', [\App\Http\Controllers\Api\V1\MediaController::class, 'socialMediaList']);
        Route::post('/media/import', [\App\Http\Controllers\Api\V1\MediaController::class, 'importFromSocial']);
        Route::post('/media/status', [\App\Http\Controllers\Api\V1\MediaController::class, 'status']);
        Route::put('/media/{media}', [\App\Http\Controllers\Api\V1\MediaController::class, 'update']);
        Route::delete('/media/{media}', [\App\Http\Controllers\Api\V1\MediaController::class, 'destroy']);
        Route::post('/media/{media}/reformat', [\App\Http\Controllers\Api\V1\MediaController::class, 'reformat']);
        Route::get('/media/{media}/frames', [\App\Http\Controllers\Api\V1\MediaController::class, 'extractFrames']);
        Route::post('/media/{media}/watermark', [\App\Http\Controllers\Api\V1\MediaController::class, 'applyWatermark']);

        // Repurpose
        Route::prefix('repurpose')->group(function () {
            Route::get('/', [\App\Http\Controllers\Api\V1\RepurposeController::class, 'index']);
            Route::post('/', [\App\Http\Controllers\Api\V1\RepurposeController::class, 'store']);
            Route::get('/{repurposeJob}', [\App\Http\Controllers\Api\V1\RepurposeController::class, 'show']);
        });

        // Posts
        Route::post('/posts', [\App\Http\Controllers\Api\V1\PostController::class, 'store'])->middleware('plan_limit:posts_per_month');
        Route::apiResource('posts', \App\Http\Controllers\Api\V1\PostController::class)->except(['store']);
        Route::post('/posts/{post}/retry', [\App\Http\Controllers\Api\V1\PostController::class, 'retry']);
        Route::post('/scheduling/smart-schedule', [\App\Http\Controllers\Api\V1\PostController::class, 'smartSchedule']);
        Route::get('/calendar/events', [\App\Http\Controllers\Api\V1\PostController::class, 'calendarEvents']);
        Route::post('/posts/reschedule', [\App\Http\Controllers\Api\V1\PostController::class, 'reschedule']);

        // Inbox (Comments)
        Route::get('/inbox', [\App\Http\Controllers\Api\V1\InboxController::class, 'index'])->name('inbox.index');
        Route::post('/inbox/sync', [\App\Http\Controllers\Api\V1\InboxController::class, 'sync']);
        Route::post('/inbox/ai-reply', [\App\Http\Controllers\Api\V1\InboxController::class, 'aiReply']);
        Route::post('/inbox/{comment}/reply', [\App\Http\Controllers\Api\V1\InboxController::class, 'reply']);
        Route::delete('/inbox/{comment}', [\App\Http\Controllers\Api\V1\InboxController::class, 'delete']);
        Route::post('/inbox/{comment}/spam', [\App\Http\Controllers\Api\V1\InboxController::class, 'spam']);

        // Unified Engagements
        Route::get('/engagements', [\App\Http\Controllers\Api\V1\EngagementController::class, 'index']);
        Route::patch('/engagements/{engagement}', [\App\Http\Controllers\Api\V1\EngagementController::class, 'update']);
        Route::post('/engagements/bulk', [\App\Http\Controllers\Api\V1\EngagementController::class, 'bulkUpdate']);
        Route::apiResource('reply-templates', \App\Http\Controllers\Api\V1\ReplyTemplateController::class)
            ->only(['index', 'store', 'update', 'destroy']);
        Route::apiResource('auto-reply-rules', \App\Http\Controllers\Api\V1\AutoReplyRuleController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        // Messages / Chat
        Route::prefix('chat')->group(function () {
            Route::get('/', [\App\Http\Controllers\Api\V1\ChatController::class, 'index']);
            Route::post('/sync', [\App\Http\Controllers\Api\V1\ChatController::class, 'sync']);
            Route::get('/search', [\App\Http\Controllers\Api\V1\ChatController::class, 'search']);
            Route::get('/{id}', [\App\Http\Controllers\Api\V1\ChatController::class, 'show']);
            Route::post('/{id}/send', [\App\Http\Controllers\Api\V1\ChatController::class, 'send']);
            Route::post('/{id}/archive', [\App\Http\Controllers\Api\V1\ChatController::class, 'archive']);
            Route::post('/{id}/read', [\App\Http\Controllers\Api\V1\ChatController::class, 'markAsRead']);
            Route::post('/{id}/typing', [\App\Http\Controllers\Api\V1\ChatController::class, 'typing']);
            Route::post('/{id}/contact', [\App\Http\Controllers\Api\V1\ChatController::class, 'updateContact']);
            Route::post('/{id}/message/{messageId}/reaction', [\App\Http\Controllers\Api\V1\ChatController::class, 'addReaction']);
            Route::post('/{id}/message/{messageId}/unsend', [\App\Http\Controllers\Api\V1\ChatController::class, 'unsend']);
            Route::get('/{id}/replies/smart', [\App\Http\Controllers\Api\V1\ChatController::class, 'getSmartReplies']);
            Route::delete('/{id}', [\App\Http\Controllers\Api\V1\ChatController::class, 'destroy']);

            // Calling
            Route::post('/{id}/call/initiate', [\App\Http\Controllers\Api\V1\ChatController::class, 'initiateCall']);
            Route::post('/{id}/call/accept', [\App\Http\Controllers\Api\V1\ChatController::class, 'acceptCall']);
            Route::post('/{id}/call/end', [\App\Http\Controllers\Api\V1\ChatController::class, 'endCall']);
            Route::post('/{id}/call/signal', [\App\Http\Controllers\Api\V1\ChatController::class, 'signal']);
        });

        // Live Studio
        Route::prefix('live')->group(function () {
            Route::get('/', [\App\Http\Controllers\Api\V1\LiveController::class, 'index']);
            Route::get('/capabilities', [\App\Http\Controllers\Api\V1\LiveController::class, 'capabilities']);
            Route::put('/tiktok-rtmp', [\App\Http\Controllers\Api\V1\LiveController::class, 'saveTikTokRtmp']);
            Route::post('/broadcast', [\App\Http\Controllers\Api\V1\LiveController::class, 'createBroadcast']);
            Route::post('/playlist', [\App\Http\Controllers\Api\V1\LiveController::class, 'streamPlaylist']);
            Route::post('/end', [\App\Http\Controllers\Api\V1\LiveController::class, 'endBroadcast']);
            Route::post('/whip/session', [\App\Http\Controllers\Api\V1\LiveController::class, 'createWhipSession']);
            Route::delete('/whip/session', [\App\Http\Controllers\Api\V1\LiveController::class, 'endWhipSession']);
            Route::get('/chat', [\App\Http\Controllers\Api\V1\LiveController::class, 'getChat']);
            Route::post('/chat/send', [\App\Http\Controllers\Api\V1\LiveController::class, 'sendChat']);
        });

        // Knowledge Base
        Route::apiResource('knowledge-base', \App\Http\Controllers\Api\V1\KnowledgeBaseController::class);

        // AI
        Route::prefix('ai')->group(function () {
            // Limited endpoints (Generating content costs credits)
            Route::middleware('plan_limit:ai_requests_per_day')->group(function () {
                Route::post('/suggest', [\App\Http\Controllers\Api\V1\AIController::class, 'suggest']);
                Route::post('/generate-viral', [\App\Http\Controllers\Api\V1\AIController::class, 'generateViralContent']);
                Route::post('/analyze', [\App\Http\Controllers\Api\V1\AIController::class, 'analyze']);
                Route::post('/generate-visual', [\App\Http\Controllers\Api\V1\AIController::class, 'generateVisual']);
            });

            // Utility endpoints (Free/Status checks)
            Route::get('/quota', [\App\Http\Controllers\Api\V1\AIController::class, 'getQuota']);
            Route::get('/status/{jobId}', [\App\Http\Controllers\Api\V1\AIController::class, 'checkStatus']);
            Route::get('/models', [\App\Http\Controllers\Api\V1\AIController::class, 'getModels']);
        });

        // Commerce
        Route::prefix('commerce')->group(function () {
            Route::get('/settings', [\App\Http\Controllers\Api\V1\CommerceController::class, 'getSettings']);
            Route::post('/settings', [\App\Http\Controllers\Api\V1\CommerceController::class, 'saveSettings']);
            Route::delete('/settings/{id}', [\App\Http\Controllers\Api\V1\CommerceController::class, 'deleteSettings']);
            Route::get('/generations', [\App\Http\Controllers\Api\V1\CommerceController::class, 'getGenerations']);
            Route::post('/products/from-ai', [\App\Http\Controllers\Api\V1\ProductPipelineController::class, 'store']);
            Route::get('/products', [\App\Http\Controllers\Api\V1\CommerceController::class, 'getProducts']);
            Route::get('/categories', [\App\Http\Controllers\Api\V1\CommerceController::class, 'getCategories']);
            Route::get('/tags', [\App\Http\Controllers\Api\V1\CommerceController::class, 'getTags']);
            Route::get('/tax-classes', [\App\Http\Controllers\Api\V1\CommerceController::class, 'getTaxClasses']);
            Route::post('/create', [\App\Http\Controllers\Api\V1\CommerceController::class, 'createProduct']);
            Route::post('/publish', [\App\Http\Controllers\Api\V1\CommerceController::class, 'publishProduct']);
        });

        // Checkout & Payments
        Route::middleware('license.extended')->group(function () {
            Route::get('/checkout/{plan}', [\App\Http\Controllers\Api\V1\CheckoutController::class, 'index']);
            Route::post('/checkout/process', [\App\Http\Controllers\Api\V1\CheckoutController::class, 'process']);
            Route::post('/checkout/verify/razorpay', [\App\Http\Controllers\Api\V1\CheckoutController::class, 'verifyRazorpay']);
        
            // Invoices
            Route::get('/invoices', [\App\Http\Controllers\Api\V1\InvoiceController::class, 'index']);
            Route::get('/invoices/{id}', [\App\Http\Controllers\Api\V1\InvoiceController::class, 'show']);
            Route::get('/invoices/{id}/download', [\App\Http\Controllers\Api\V1\InvoiceController::class, 'download']);
        });

        // Search
        Route::get('/search', [\App\Http\Controllers\Api\V1\SearchController::class, 'globalSearch']);

        // Broadcasting Auth
        Broadcast::routes(['middleware' => ['auth:sanctum']]);
    });
});
