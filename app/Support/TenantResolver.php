<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\PersonalAccessToken;

class TenantResolver
{
    /**
     * Cache TTL in seconds (5 minutes)
     */
    private const CACHE_TTL = 300;

    /**
     * Resolve tenant ID from the current request with caching.
     */
    public static function resolveTenantId(?Request $request = null): ?int
    {
        $user = self::resolveUser($request);

        if ($user === null) {
            return null;
        }

        // Cache tenant_id by user_id to avoid repeated lookups
        $cacheKey = "tenant:user:{$user->id}";

        return Cache::remember(
            $cacheKey,
            self::CACHE_TTL,
            fn () => $user->tenantId()
        );
    }

    /**
     * Resolve user ID from the current request with caching.
     */
    public static function resolveUserId(?Request $request = null): ?int
    {
        $user = self::resolveUser($request);

        return $user?->id;
    }

    /**
     * Resolve user from request or Sanctum token with caching.
     */
    private static function resolveUser(?Request $request = null): ?User
    {
        $request = $request ?: (app()->bound('request') ? request() : null);

        // Check if user is already authenticated on request
        if ($request && $request->user() instanceof User) {
            return $request->user();
        }

        $token = $request?->bearerToken();
        if (!is_string($token) || trim($token) === '') {
            return null;
        }

        // Cache user by token hash to avoid repeated token lookups
        $tokenHash = hash('sha256', $token);
        $cacheKey = "tenant:token:{$tokenHash}";

        return Cache::remember(
            $cacheKey,
            self::CACHE_TTL,
            function () use ($token) {
                $accessToken = PersonalAccessToken::findToken($token);
                $tokenable = $accessToken?->tokenable;

                return $tokenable instanceof User ? $tokenable : null;
            }
        );
    }

    /**
     * Clear cached tenant data for a user.
     * Call this when user's tenant changes.
     */
    public static function clearUserCache(User $user): void
    {
        $cacheKey = "tenant:user:{$user->id}";
        Cache::forget($cacheKey);
    }

    /**
     * Clear cached token data.
     * Call this when token is revoked.
     */
    public static function clearTokenCache(string $token): void
    {
        $tokenHash = hash('sha256', $token);
        $cacheKey = "tenant:token:{$tokenHash}";
        Cache::forget($cacheKey);
    }
}
