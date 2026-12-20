<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class AttachmentProxyController extends Controller
{
    protected $youtubeService;
    protected $tiktokService;
    protected $facebookService;

    public function __construct(
        \App\Services\Social\YouTubeService $youtubeService,
        \App\Services\Social\TikTokService $tiktokService,
        \App\Services\Social\FacebookService $facebookService
    ) {
        $this->youtubeService = $youtubeService;
        $this->tiktokService = $tiktokService;
        $this->facebookService = $facebookService;
    }

    public static function proxify($url)
    {
        if (!$url || !filter_var($url, FILTER_VALIDATE_URL))
            return $url;

        // If it's already a relative path or local URL, return as is
        if (!str_starts_with($url, 'http'))
            return $url;

        // If it's a social media CDN URL, wrap it in the proxy
        $allowedDomains = [
            'fbcdn.net',
            'fbsbx.com',
            'cdninstagram.com',
            'googleusercontent.com',
            'yt3.ggpht.com',
            'tiktokcdn.com',
            'ttwstatic.com'
        ];

        foreach ($allowedDomains as $domain) {
            if (str_contains($url, $domain)) {
                return route('proxy.attachment', ['url' => $url]);
            }
        }

        return $url;
    }

    public function proxy(Request $request)
    {
        $url = $request->query('url');

        if (!$url || !filter_var($url, FILTER_VALIDATE_URL)) {
            Log::warning("AttachmentProxy: Invalid or missing URL: " . ($url ?? 'null'));
            abort(400, 'Invalid URL');
        }

        // Only allow Facebook/Instagram/Google/TikTok CDN URLs for security
        $allowedDomains = [
            'fbcdn.net',
            'facebook.com',
            'fbsbx.com',
            'cdninstagram.com',
            'instagram.com',
            'googleusercontent.com',
            'yt3.ggpht.com',
            'youtube.com',
            'tiktokcdn.com',
            'tiktok.com',
            'ttwstatic.com'
        ];

        $isAllowed = false;
        foreach ($allowedDomains as $domain) {
            if (str_contains($url, $domain)) {
                $isAllowed = true;
                break;
            }
        }

        if (!$isAllowed) {
            Log::warning("AttachmentProxy: Domain not allowed: " . parse_url($url, PHP_URL_HOST));
            abort(403, 'URL not allowed');
        }

        try {
            $response = Http::timeout(15)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                    'Referer' => 'https://www.facebook.com/',
                ])
                ->get($url);

            if ($response->failed()) {
                $status = $response->status();
                $body = $response->body();

                // Lower log level for expected signature expirations or missing assets from CDNs
                if ($status === 403 || $status === 404) {
                    // Log::info("AttachmentProxy: Remote asset unavailable ({$status}) for URL: {$url}. Body: " . substr($body, 0, 100));
                } else {
                    Log::error("AttachmentProxy: Remote fetch failed ({$status}): " . $body);
                }

                // Automatic Recovery on 403 (Expiry)
                if ($status === 403) {
                    $newUrl = $this->handleExpiredUrl($url);
                    if ($newUrl && $newUrl !== $url) {
                        Log::info("AttachmentProxy: Successfully recovered new URL for expired asset. Redirecting.");
                        return redirect(route('proxy.attachment', ['url' => $newUrl]));
                    }
                }

                // Graceful fallback for images (avatars often expire)
                if (str_contains($url, 'avatar') || str_contains($url, 'profile') || $status === 403) {
                    $fallbackPath = public_path('images/no-avatar.svg');
                    if (file_exists($fallbackPath)) {
                        return response()->file($fallbackPath, [
                            'Content-Type' => 'image/svg+xml',
                            'Cache-Control' => 'public, max-age=3600'
                        ]);
                    }
                }

                abort($status, 'Attachment not found');
            }

            return response($response->body())
                ->header('Content-Type', $response->header('Content-Type'))
                ->header('Cache-Control', 'public, max-age=3600');

        } catch (\Exception $e) {
            Log::error("AttachmentProxy: Exception during fetch: " . $e->getMessage(), [
                'url' => $url,
                'trace' => $e->getTraceAsString()
            ]);

            // Fallback on exception too if it looks like an image request
            $fallbackPath = public_path('images/no-avatar.svg');
            if (file_exists($fallbackPath)) {
                return response()->file($fallbackPath, [
                    'Content-Type' => 'image/svg+xml',
                    'Cache-Control' => 'public, max-age=3600'
                ]);
            }

            return response()->json(['error' => 'Attachment proxy error: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Attempt to recover a fresh URL for an expired asset by identifying its SocialAccount
     */
    protected function handleExpiredUrl($url)
    {
        // 1. Check Circuit Breaker (Cache)
        // If we failed to recover this URL recently, don't hammer the DB/APIs again.
        $cacheKey = 'proxy_recovery_fail_' . md5($url);
        if (Cache::has($cacheKey)) {
            return null;
        }

        try {
            $account = \App\Models\SocialAccount::where('avatar', $url)->first();
            if (!$account) {
                // Determine if we should cache this miss to avoid repeated DB lookups for non-existent accounts
                // For now, let's cache it for 5 minutes
                Cache::put($cacheKey, 1, 300);
                return null;
            }

            Log::info("AttachmentProxy: Attempting recovery for {$account->provider} account: {$account->id}");

            $freshUrl = null;

            if ($account->provider === 'facebook' || $account->provider === 'instagram') {
                $type = $account->metadata['type'] ?? null;
                if ($type === 'facebook_page') {
                    $res = $this->facebookService->getPageStats($account);
                    $freshUrl = $res['data']['picture']['data']['url'] ?? null;
                } elseif ($type === 'instagram_business') {
                    $res = $this->facebookService->getInstagramUserStats($account);
                    $freshUrl = $res['data']['avatar'] ?? null;
                }
            } elseif ($account->provider === 'tiktok') {
                $res = $this->tiktokService->getUserStats($account);
                $freshUrl = $res['data']['avatar_url'] ?? null;
            } elseif ($account->provider === 'youtube' || $account->provider === 'google') {
                $res = $this->youtubeService->getChannelStats($account);
                $freshUrl = $res['data']['snippet']['thumbnails']['default']['url'] ?? null;
            }

            if ($freshUrl && $freshUrl !== $url) {
                $account->update(['avatar' => $freshUrl]);
                return $freshUrl;
            } else {
                // Recovery attempted but failed to get a NEW url.
                // Cache this failure for 15 mins.
                Cache::put($cacheKey, 1, 900);
            }

        } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {
            Log::error("AttachmentProxy: Decryption failed for account recovery. Marking inactive.");
            // Determine account context if possible, otherwise we just stop
            if (isset($account)) {
                $account->update(['is_active' => false]);
            }
            // Cache failure for longer (1 hour) since this won't fix itself
            Cache::put($cacheKey, 1, 3600);

        } catch (\Exception $e) {
            Log::warning("AttachmentProxy: Recovery failed: " . $e->getMessage());
            // Transient failure? Cache for 5 mins
            Cache::put($cacheKey, 1, 300);
        }

        return null;
    }
}
