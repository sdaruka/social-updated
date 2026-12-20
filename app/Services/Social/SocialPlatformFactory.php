<?php

namespace App\Services\Social;

use App\Models\SocialAccount;
use InvalidArgumentException;

class SocialPlatformFactory
{
    /**
     * Create the appropriate social platform service for the given account.
     */
    public static function create(SocialAccount $account): SocialPlatformInterface
    {
        $platform = strtolower($account->provider);

        $className = match ($platform) {
            'tiktok' => \App\Services\Social\TikTokPlatform::class,
            'facebook' => \App\Services\Social\FacebookPlatform::class,
            'instagram' => \App\Services\Social\InstagramPlatform::class,
            'youtube' => \App\Services\Social\YouTubePlatform::class,
            'pinterest' => \App\Services\Social\PinterestPlatform::class,
            'linkedin' => \App\Services\Social\LinkedInPlatform::class,
            'twitter' => \App\Services\Social\XPlatform::class,
            default => throw new InvalidArgumentException("Unsupported social platform: {$platform}"),
        };

        return app($className);
    }
}
