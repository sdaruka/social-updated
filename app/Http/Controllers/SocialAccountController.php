<?php

namespace App\Http\Controllers;

use App\Models\SocialAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Exception;

// Import Services
use App\Services\TikTokService;
use App\Services\YouTubeService;

class SocialAccountController extends Controller
{
    protected $tiktokService;
    protected $youtubeService;

    public function __construct(TikTokService $tiktokService, YouTubeService $youtubeService)
    {
        $this->tiktokService = $tiktokService;
        $this->youtubeService = $youtubeService;
    }

    public function index()
    {
        $user = Auth::user();
        $accounts = $user->allAccessibleSocialAccounts();

        $providerConfig = [
            'facebook' => ['icon' => 'bi-facebook', 'color' => '#1877F2', 'bg' => 'rgba(24, 119, 242, 0.1)', 'label' => 'Facebook'],
            'instagram' => ['icon' => 'bi-instagram', 'color' => '#E4405F', 'bg' => 'rgba(228, 64, 95, 0.1)', 'label' => 'Instagram'],
            'tiktok' => ['icon' => 'bi-tiktok', 'color' => '#000000', 'bg' => 'rgba(0, 0, 0, 0.05)', 'label' => 'TikTok'],
            'google' => ['icon' => 'bi-google', 'color' => '#DB4437', 'bg' => 'rgba(219, 68, 55, 0.1)', 'label' => 'Google'],
            'youtube' => ['icon' => 'bi-youtube', 'color' => '#FF0000', 'bg' => 'rgba(255, 0, 0, 0.1)', 'label' => 'YouTube'],
            'linkedin' => ['icon' => 'bi-linkedin', 'color' => '#0A66C2', 'bg' => 'rgba(10, 102, 194, 0.1)', 'label' => 'LinkedIn'],
            'twitter' => ['icon' => 'bi-twitter-x', 'color' => '#000000', 'bg' => 'rgba(0, 0, 0, 0.05)', 'label' => 'X'],
        ];

        $groupedAccounts = $accounts->groupBy('provider');

        \Log::info("SocialAccountController @index: Serving {$accounts->count()} accounts to User {$user->id}");

        return view('social-accounts.index', compact('accounts', 'providerConfig', 'groupedAccounts'));
    }

    /**
     * Show TikTok consent explanation (Audit Compliance - UX Guideline Point 2)
     */
    public function showTikTokConsent()
    {
        return view('social-accounts.tiktok-consent');
    }

    /**
     * Start TikTok OAuth after consent (Audit Compliance)
     */
    public function authorizeTikTok()
    {
        // Redirect to actual TikTok OAuth
        return $this->redirectToProvider('tiktok');
    }

    public function redirectToProvider($provider)
    {
        if (!in_array($provider, ['facebook', 'google', 'instagram', 'linkedin', 'twitter', 'tiktok', 'youtube'])) {
            return redirect()->back()->with('error', 'Unsupported provider.');
        }

        $scopes = [];

        if ($provider === 'facebook') {
            $scopes = [
                'public_profile',
                'email',
                'pages_show_list',
                'pages_read_engagement',
                'pages_read_user_content',
                'pages_manage_metadata',
                'pages_manage_posts',
                'pages_manage_engagement',
                'pages_messaging',
                'business_management',
                'instagram_basic',
                'instagram_manage_messages',
                'instagram_manage_comments',
                'instagram_manage_insights',
                'instagram_content_publish',
                'read_insights'
            ];
        } elseif (in_array($provider, ['google', 'youtube'])) {
            $scopes = [
                'https://www.googleapis.com/auth/youtube.readonly',
                'https://www.googleapis.com/auth/youtube.upload',
                'https://www.googleapis.com/auth/youtube',
                // 'https://www.googleapis.com/auth/youtube.force-ssl', // Required for comments
                'https://www.googleapis.com/auth/userinfo.profile',
                'https://www.googleapis.com/auth/userinfo.email'
            ];

            session(['social_connect_intent' => true, 'social_connect_provider' => $provider]);

            return Socialite::driver('google')
                ->scopes($scopes)
                ->with(['access_type' => 'offline', 'prompt' => 'consent select_account'])
                ->redirectUrl(url('/auth/google/callback'))
                ->redirect();
        } elseif ($provider === 'tiktok') {
            $scopes = [
                'user.info.basic',
                'user.info.profile',
                'user.info.stats',
                'video.list',
                'video.upload',
                'video.publish',
            ];

            // TikTok: Standard OAuth flow
            // Note: TikTok shows consent screen on first authorization or after manual revocation
            return Socialite::driver('tiktok')
                ->scopes($scopes)
                ->redirectUrl(route('social-accounts.callback', 'tiktok'))
                ->redirect();
        }

        $driver = ($provider === 'youtube') ? 'google' : $provider;
        $callbackProvider = ($driver === 'google') ? 'google' : $provider;
        return Socialite::driver($driver)
            ->scopes($scopes)
            ->redirectUrl(route('social-accounts.callback', $callbackProvider))
            ->redirect();
    }

    public function handleProviderCallback($provider)
    {
        try {
            $isConnecting = session('social_connect_intent');
            $intendedProvider = session('social_connect_provider', $provider);

            // If we are connecting (not logging in), use the whitelisted login callback URI
            $callbackUrl = $isConnecting ? url('/auth/google/callback') : route('social-accounts.callback', $provider);

            $driver = ($intendedProvider === 'youtube' || $intendedProvider === 'google') ? 'google' : $intendedProvider;

            $socialUser = Socialite::driver($driver)
                ->redirectUrl($callbackUrl)
                ->user();

            if ($isConnecting) {
                session()->forget(['social_connect_intent', 'social_connect_provider']);
            }

            $provider = $intendedProvider; // Use the intended provider for the rest of the method
            $user = Auth::user();

            // --- FACEBOOK: Fetch Pages ---
            if ($provider === 'facebook') {
                $shortLivedToken = $socialUser->token;
                $token = $shortLivedToken;

                // Exchange for Long-Lived Token
                try {
                    $facebookService = app(\App\Services\FacebookService::class);
                    $exchangeResponse = $facebookService->exchangeForLongLivedToken($shortLivedToken);

                    if ($exchangeResponse['success']) {
                        $token = $exchangeResponse['access_token'];
                        Log::info('Facebook: Exchanged for long-lived token.');
                    } else {
                        Log::error('Facebook: Failed to exchange token: ' . $exchangeResponse['error']);
                        throw new Exception('Could not establish a permanent connection to Facebook. Please check App ID/Secret configuration.');
                    }
                } catch (\Exception $e) {
                    Log::warning('Facebook: Token exchange exception: ' . $e->getMessage());
                }

                // Fetch all pages using a loop to handle pagination (Facebook default limit is often low)
                $allPages = [];
                $nextUrl = "https://graph.facebook.com/v24.0/me/accounts?" . http_build_query([
                    'access_token' => $token,
                    'limit' => 100, // Increase limit to 100 per request
                    'fields' => 'id,name,access_token,picture{url},category,fan_count,instagram_business_account{id,username,profile_picture_url,media_count,followers_count}'
                ]);

                while ($nextUrl) {
                    $response = Http::get($nextUrl);
                    if ($response->successful()) {
                        $pData = $response->json();
                        $allPages = array_merge($allPages, $pData['data'] ?? []);
                        $nextUrl = $pData['paging']['next'] ?? null;
                    } else {
                        Log::error('Facebook: Failed to fetch pages: ' . $response->body());
                        $nextUrl = null;
                    }
                }

                if (!empty($allPages)) {
                    session([
                        'social_pages' => $allPages,
                        'social_provider' => $provider,
                        'social_user_token' => $token
                    ]);

                    return redirect()->route('social-accounts.select-pages');
                }
            }
            // --- GOOGLE/YOUTUBE: Fetch Channels ---
            elseif (in_array($provider, ['google', 'youtube'])) {
                $token = $socialUser->token;
                $response = Http::get("https://www.googleapis.com/youtube/v3/channels", [
                    'access_token' => $token,
                    'part' => 'snippet,contentDetails,statistics',
                    'mine' => 'true'
                ]);

                if ($response->successful() && !empty($response->json('items'))) {
                    session([
                        'social_pages' => $response->json('items'),
                        'social_provider' => $provider,
                        'social_user_token' => $token,
                        'social_refresh_token' => $socialUser->refreshToken,
                        'social_expires_in' => $socialUser->expiresIn
                    ]);
                    return redirect()->route('social-accounts.select-pages');
                }
            }

            // --- Default Single Account (TikTok, Twitter, etc) ---
            $account = $this->connectAccount(
                $user,
                $provider,
                $socialUser,
                $socialUser->token,
                $socialUser->refreshToken,
                $socialUser->expiresIn
            );

            // For TikTok, immediately fetch correct username from API
            if ($provider === 'tiktok' && $account) {
                try {
                    $userStats = $this->tiktokService->getUserStats($account);
                    if ($userStats['success'] && isset($userStats['data']['username'])) {
                        $account->update([
                            'name' => $userStats['data']['username'],
                            'avatar' => $userStats['data']['avatar_url'] ?? $account->avatar,
                        ]);
                    }
                } catch (\Exception $e) {
                    \Log::warning('Failed to fetch TikTok username: ' . $e->getMessage());
                }
            }

            return redirect()->route('social-accounts.index')->with('success', ucfirst($provider) . ' account connected successfully.');

        } catch (Exception $e) {
            return redirect()->route('social-accounts.index')->with('error', 'Failed to connect ' . ucfirst($provider) . ' account: ' . $e->getMessage());
        }
    }

    private function connectAccount($user, $provider, $socialUser, $token, $refreshToken = null, $expiresIn = null, $metadata = null)
    {
        // Return the created/updated account for further processing
        $name = $socialUser->getName() ?? $socialUser->getNickname();

        // TikTok: Try to get the actual username (handle) instead of display name
        if ($provider === 'tiktok') {
            // Check if raw user data has username/handle
            $raw = $socialUser->getRaw();

            // TikTok API v2 returns display_name and username separately
            if (isset($raw['data']['user']['username'])) {
                $name = $raw['data']['user']['username'];
            } elseif (isset($raw['username'])) {
                $name = $raw['username'];
            } elseif (isset($raw['profile_deep_link'])) {
                // Extract username from profile link: https://www.tiktok.com/@username
                if (preg_match('/@([^\/\?]+)/', $raw['profile_deep_link'], $matches)) {
                    $name = $matches[1];
                }
            } else {
                // Fallback to nickname if nothing else available
                $name = $socialUser->getNickname() ?? $socialUser->getName();
            }
        } elseif (in_array($provider, ['twitter', 'instagram'])) {
            $name = $socialUser->getNickname() ?? $socialUser->getName();
        }

        $metadata = $metadata ?? [];
        $metadata['original_name'] = $socialUser->getName();
        $metadata['nickname'] = $socialUser->getNickname();

        $account = SocialAccount::withTrashed()
            ->where('user_id', $user->id)
            ->where('provider', $provider)
            ->where('provider_account_id', $socialUser->getId())
            ->first();

        if ($account) {
            if ($account->trashed()) {
                $account->restore();
            }

            $account->update([
                'token' => $token,
                'refresh_token' => $refreshToken ?? $account->refresh_token,
                'token_expires_at' => $expiresIn ? now()->addSeconds($expiresIn) : $account->token_expires_at,
                'name' => $name,
                'avatar' => $socialUser->getAvatar(),
                'metadata' => $metadata
            ]);
        } else {
            $account = $user->socialAccounts()->create([
                'provider' => $provider,
                'provider_account_id' => $socialUser->getId(),
                'name' => $name,
                'avatar' => $socialUser->getAvatar(),
                'token' => $token,
                'refresh_token' => $refreshToken,
                'token_expires_at' => $expiresIn ? now()->addSeconds($expiresIn) : null,
                'metadata' => $metadata
            ]);
        }

        \Log::info("Social account connected/updated: {$provider} for user {$user->id}");

        return $account;
    }

    public function selectPages()
    {
        $pages = session('social_pages');
        $provider = session('social_provider');

        if (!$pages || !$provider) {
            return redirect()->route('social-accounts.index');
        }

        $formattedPages = [];

        if ($provider === 'facebook') {
            foreach ($pages as $page) {
                // Facebook Page
                $formattedPages[] = [
                    'id' => $page['id'],
                    'name' => $page['name'],
                    'avatar' => \App\Http\Controllers\Api\AttachmentProxyController::proxify($page['picture']['data']['url'] ?? null),
                    'category' => 'Facebook Page',
                    'access_token' => $page['access_token'],
                    'type' => 'facebook_page',
                    'original_page_id' => $page['id']
                ];

                // Instagram Business Account
                if (isset($page['instagram_business_account'])) {
                    $ig = $page['instagram_business_account'];
                    $formattedPages[] = [
                        'id' => $ig['id'],
                        'name' => $ig['username'],
                        'avatar' => \App\Http\Controllers\Api\AttachmentProxyController::proxify($ig['profile_picture_url'] ?? null),
                        'category' => 'Instagram Business',
                        'access_token' => $page['access_token'], // Uses Page token
                        'type' => 'instagram_business',
                        'original_page_id' => $page['id']
                    ];
                }
            }
        } elseif (in_array($provider, ['google', 'youtube'])) {
            foreach ($pages as $page) {
                $formattedPages[] = [
                    'id' => $page['id'],
                    'name' => $page['snippet']['title'],
                    'avatar' => \App\Http\Controllers\Api\AttachmentProxyController::proxify($page['snippet']['thumbnails']['default']['url'] ?? null),
                    'category' => 'YouTube Channel',
                    'access_token' => session('social_user_token'),
                    'type' => 'youtube_channel'
                ];
            }
        } else {
            $formattedPages = $pages;
        }

        return view('social-accounts.select-pages', [
            'pages' => $formattedPages,
            'provider' => $provider
        ]);
    }

    public function storePages(Request $request)
    {
        $request->validate([
            'pages' => 'required|array',
            'provider' => 'required|string'
        ]);

        $rawPages = session('social_pages');
        $provider = session('social_provider');
        $user = Auth::user();

        if (!$rawPages || $provider != $request->provider) {
            return redirect()->route('social-accounts.index')->with('error', 'Session expired. Please try again.');
        }

        // Reconstruct available items
        $availableItems = [];
        if ($provider === 'facebook') {
            foreach ($rawPages as $page) {
                // FB Page
                $availableItems[$page['id']] = [
                    'id' => $page['id'],
                    'name' => $page['name'],
                    'avatar' => $page['picture']['data']['url'] ?? null,
                    'token' => $page['access_token'],
                    'type' => 'facebook_page',
                    'provider' => 'facebook',
                    'metadata' => ['stats' => ['follower_count' => $page['fan_count'] ?? 0]]
                ];

                // IG Account
                if (isset($page['instagram_business_account'])) {
                    $ig = $page['instagram_business_account'];
                    $availableItems[$ig['id']] = [
                        'id' => $ig['id'],
                        'name' => $ig['username'],
                        'avatar' => $ig['profile_picture_url'] ?? null,
                        'token' => $page['access_token'],
                        'type' => 'instagram_business',
                        'provider' => 'instagram',
                        'metadata' => [
                            'page_id' => $page['id'],
                            'stats' => [
                                'follower_count' => $ig['followers_count'] ?? 0,
                                'media_count' => $ig['media_count'] ?? 0
                            ]
                        ]
                    ];
                }
            }
        } elseif (in_array($provider, ['google', 'youtube'])) {
            foreach ($rawPages as $page) {
                $availableItems[$page['id']] = [
                    'id' => $page['id'],
                    'name' => $page['snippet']['title'],
                    'avatar' => $page['snippet']['thumbnails']['default']['url'] ?? null,
                    'token' => session('social_user_token'),
                    'type' => 'youtube_channel',
                    'provider' => 'youtube',
                    'metadata' => [
                        'stats' => [
                            'follower_count' => $page['statistics']['subscriberCount'] ?? 0,
                            'media_count' => $page['statistics']['videoCount'] ?? 0,
                            'view_count' => $page['statistics']['viewCount'] ?? 0,
                        ]
                    ]
                ];
            }
        }

        $count = 0;
        foreach ($request->pages as $selectedId) {
            if (isset($availableItems[$selectedId])) {
                $item = $availableItems[$selectedId];

                // Mock SocialUser for consistency
                $socialUser = new \Laravel\Socialite\Two\User();
                $socialUser->id = $item['id'];
                $socialUser->name = $item['name'];
                $socialUser->avatar = $item['avatar'];

                try {
                    $metadata = $item['metadata'] ?? [];
                    $metadata['type'] = $item['type'];

                    $refreshToken = ($item['provider'] === 'youtube' || $item['provider'] === 'google') ? session('social_refresh_token') : null;
                    $expiresIn = ($item['provider'] === 'youtube' || $item['provider'] === 'google') ? session('social_expires_in') : null;

                    $this->connectAccount(
                        $user,
                        $item['provider'],
                        $socialUser,
                        $item['token'],
                        $refreshToken,
                        $expiresIn,
                        $metadata
                    );
                    $count++;
                } catch (Exception $e) {
                    Log::error("Failed to connect {$item['type']} {$item['id']}: " . $e->getMessage());
                }
            }
        }

        session()->forget(['social_pages', 'social_provider', 'social_user_token', 'social_refresh_token', 'social_expires_in']);

        return redirect()->route('social-accounts.index')->with('success', "$count accounts connected successfully.");
    }

    public function destroy(SocialAccount $social_account)
    {
        if ($social_account->user_id != Auth::id())
            abort(403);
        $social_account->delete();
        return redirect()->back()->with('success', 'Account disconnected successfully.');
    }

    public function update(Request $request, SocialAccount $social_account)
    {
        if ($social_account->user_id != Auth::id())
            abort(403);
        $request->validate(['name' => 'required|string|max:255']);
        $social_account->update(['name' => $request->name]);
        return redirect()->back()->with('success', 'Account name updated successfully.');
    }

    // --- UPDATED REFRESH LOGIC ---
    public function refresh(SocialAccount $social_account)
    {
        try {
            $socialAccount = $social_account;
            // Allow refresh if user owns the account OR if it is shared with them
            $isOwner = $socialAccount->user_id == Auth::id();
            $isShared = Auth::user()->sharedAccounts()->where('social_accounts.id', $socialAccount->id)->exists();

            if (!$isOwner && !$isShared) {
                abort(403, 'You do not have permission to refresh this account.');
            }

            $updatedData = [];
            $token = $socialAccount->token;
            $error = null;

            // 1. FACEBOOK / INSTAGRAM
            if ($socialAccount->provider === 'facebook' || $socialAccount->provider === 'instagram') {
                $type = $socialAccount->metadata['type'] ?? null;

                if ($type === 'facebook_page') {
                    $endpoint = "https://graph.facebook.com/v24.0/{$socialAccount->provider_account_id}";
                    $response = Http::get($endpoint, ['access_token' => $token, 'fields' => 'fan_count,picture{url},name']);

                    if ($response->successful()) {
                        $data = $response->json();
                        $updatedData['follower_count'] = $data['fan_count'] ?? 0;
                        $updatedData['avatar'] = $data['picture']['data']['url'] ?? null;
                        $updatedData['name'] = $data['name'] ?? null;
                    } else {
                        $error = 'Facebook API Error: ' . $response->json('error.message', $response->body());
                        Log::error("Facebook Refresh Failed: " . $response->body());
                    }
                } elseif ($type === 'instagram_business') {
                    $facebookService = app(\App\Services\FacebookService::class);
                    $response = $facebookService->getInstagramUserStats($socialAccount);

                    if ($response['success']) {
                        $data = $response['data'];
                        $updatedData['follower_count'] = $data['followers_count'] ?? 0;
                        $updatedData['media_count'] = $data['media_count'] ?? 0;
                        $updatedData['avatar'] = $data['avatar'] ?? null;
                        $updatedData['name'] = $data['username'] ?? null;
                        $updatedData['biography'] = $data['biography'] ?? null;
                        $updatedData['website'] = $data['website'] ?? null;
                    } else {
                        $error = 'Instagram API Error: ' . $response['error'];
                        Log::error("Instagram Refresh Failed: " . $response['error']);
                    }
                }
            }
            // 2. TIKTOK (Using Service for Token Refresh)
            elseif ($socialAccount->provider === 'tiktok') {
                $response = $this->tiktokService->getUserStats($socialAccount);
                if ($response['success']) {
                    $data = $response['data'];
                    $updatedData['follower_count'] = $data['follower_count'] ?? 0;
                    $updatedData['following_count'] = $data['following_count'] ?? 0;
                    $updatedData['likes_count'] = $data['likes_count'] ?? 0;

                    // Update name to username (handle) and avatar
                    $updatedData['name'] = $data['username'] ?? $data['display_name'] ?? null;
                    $updatedData['avatar'] = $data['avatar_url'] ?? null;
                } else {
                    $error = $response['error'] ?? 'TikTok update failed';
                }
            }
            // 3. YOUTUBE (Using Service for Token Refresh)
            elseif ($socialAccount->provider === 'youtube') {
                $response = $this->youtubeService->getChannelStats($socialAccount);
                if ($response['success']) {
                    $data = $response['data'];
                    $updatedData['follower_count'] = $data['statistics']['subscriberCount'] ?? 0;
                    $updatedData['media_count'] = $data['statistics']['videoCount'] ?? 0;
                    $updatedData['view_count'] = $data['statistics']['viewCount'] ?? 0;
                } else {
                    $error = $response['error'] ?? 'YouTube update failed';
                }
            }

            // Save to DB
            if (!empty($updatedData)) {
                $meta = $socialAccount->metadata ?? [];
                $meta['stats'] = array_merge($meta['stats'] ?? [], $updatedData);

                $socialAccount->metadata = $meta;
                if (isset($updatedData['avatar']))
                    $socialAccount->avatar = $updatedData['avatar'];
                if (isset($updatedData['name']))
                    $socialAccount->name = $updatedData['name'];

                $socialAccount->save();
                return back()->with('success', 'Stats updated successfully.');
            }

            $msg = $error ?? 'Update Failed. Your session may be expired. Please Reconnect.';
            return back()->with('error', $msg);

        } catch (\Exception $e) {
            Log::error('Refresh Stats Error: ' . $e->getMessage());
            return back()->with('error', 'Error: ' . $e->getMessage());
        }
    }
    // --- TOGGLE ACTIVE STATUS ---
    public function toggleActive(SocialAccount $social_account)
    {
        if ($social_account->user_id != Auth::id())
            abort(403);

        $social_account->is_active = !$social_account->is_active;
        $social_account->save();

        $status = $social_account->is_active ? 'enabled' : 'disabled';
        return back()->with('success', "Account {$status} successfully.");
    }

    /**
     * Get TikTok Creator Info for Frontend
     */
    public function getCreatorInfo(SocialAccount $social_account)
    {
        Log::info('TikTok: Fetching creator info for account', ['id' => $social_account->id, 'user_id' => Auth::id()]);

        if ($social_account->user_id != Auth::id()) {
            Log::warning('TikTok: Unauthorized access attempt', ['account_user' => $social_account->user_id, 'current_user' => Auth::id()]);
            abort(403);
        }

        if ($social_account->provider !== 'tiktok') {
            return response()->json(['success' => false, 'error' => 'Only TikTok accounts support creator info.'], 400);
        }

        $result = $this->tiktokService->getCreatorInfo($social_account);
        if ($result['success']) {
            return response()->json($result['data']);
        }

        return response()->json(['success' => false, 'error' => $result['error']], 422);
    }
}
