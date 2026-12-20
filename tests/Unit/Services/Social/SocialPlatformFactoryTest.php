<?php

namespace Tests\Unit\Services\Social;

use App\Models\SocialAccount;
use App\Services\Social\FacebookPlatform;
use App\Services\Social\InstagramPlatform;
use App\Services\Social\SocialPlatformFactory;
use App\Services\Social\SocialPlatformInterface;
use App\Services\Social\TikTokPlatform;
use App\Services\Social\YouTubePlatform;
use InvalidArgumentException;
use Tests\TestCase;

class SocialPlatformFactoryTest extends TestCase
{
    public function test_create_resolves_supported_platforms(): void
    {
        $cases = [
            ['tiktok', TikTokPlatform::class],
            ['facebook', FacebookPlatform::class],
            ['instagram', InstagramPlatform::class],
            ['youtube', YouTubePlatform::class],
            ['YouTube', YouTubePlatform::class],
        ];

        foreach ($cases as [$provider, $expectedClass]) {
            $account = new SocialAccount(['provider' => $provider]);
            $platform = SocialPlatformFactory::create($account);

            $this->assertInstanceOf($expectedClass, $platform);
            $this->assertInstanceOf(SocialPlatformInterface::class, $platform);
        }
    }

    public function test_create_throws_for_unsupported_platform(): void
    {
        $account = new SocialAccount(['provider' => 'linkedin']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unsupported social platform: linkedin');

        SocialPlatformFactory::create($account);
    }
}
