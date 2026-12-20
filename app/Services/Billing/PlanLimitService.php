<?php

namespace App\Services\Billing;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

class PlanLimitService
{
    /**
     * Cache TTL in seconds (5 minutes)
     */
    private const CACHE_TTL = 300;

    /**
     * Check if a user can add another social account.
     */
    public function canAddSocialAccount(User $user): bool
    {
        $limit = $this->getLimit($user, 'max_accounts', 5);
        return $user->socialAccounts()->count() < $limit;
    }

    /**
     * Check if a user can publish another post this month.
     */
    public function canPublishPost(User $user): bool
    {
        $limit = $this->getLimit($user, 'max_posts_monthly', 50);

        $startOfMonth = now()->startOfMonth();
        $postCount = $user->posts()
            ->where('created_at', '>=', $startOfMonth)
            ->where('status', 'published')
            ->count();

        return $postCount < $limit;
    }

    /**
     * Check if user can start a repurpose job based on plan limits.
     */
    public function canRepurpose(User $user): bool
    {
        $limit = $this->getLimit($user, 'max_repurpose_monthly', 10);

        $startOfMonth = now()->startOfMonth();
        $repurposeCount = $user->repurposeJobs()
            ->where('created_at', '>=', $startOfMonth)
            ->count();

        return $repurposeCount < $limit;
    }

    /**
     * Get the remaining repurpose jobs for this month.
     */
    public function getRemainingRepurposeJobs(User $user): int
    {
        $limit = $this->getLimit($user, 'max_repurpose_monthly', 10);

        $startOfMonth = now()->startOfMonth();
        $repurposeCount = $user->repurposeJobs()
            ->where('created_at', '>=', $startOfMonth)
            ->count();

        return max(0, $limit - $repurposeCount);
    }

    /**
     * Helper to get limit from user's plan or metadata with caching.
     */
    protected function getLimit(User $user, string $key, $default)
    {
        // Cache key for plan limits
        $cacheKey = "plan:limits:user:{$user->id}:{$key}";

        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($user, $key, $default) {
            // 1. Check direct override in metadata
            if (isset($user->metadata[$key])) {
                return $user->metadata[$key];
            }

            // 2. Check Plan limits
            if ($user->plan && isset($user->plan->limits[$key])) {
                return $user->plan->limits[$key];
            }

            // 3. Fallback
            return $default;
        });
    }

    /**
     * Clear cached limits for a user.
     * Call this when user's plan changes.
     */
    public function clearCache(User $user): void
    {
        $pattern = "plan:limits:user:{$user->id}:*";
        
        // Laravel doesn't support wildcard deletion directly, 
        // so we clear common keys
        $keys = [
            "plan:limits:user:{$user->id}:max_accounts",
            "plan:limits:user:{$user->id}:max_posts_monthly",
            "plan:limits:user:{$user->id}:max_repurpose_monthly",
        ];

        foreach ($keys as $key) {
            Cache::forget($key);
        }
    }
}
