<?php

namespace App\Services\Social;

use App\Models\SocialAccount;
use App\Services\Social\TikTok\TikTokAnalyticsService;
use App\Services\Social\TikTok\TikTokPublishingService;
use App\Services\Social\TikTok\TikTokTokenService;

class TikTokService
{
    private TikTokTokenService $tokenService;
    private TikTokAnalyticsService $analyticsService;
    private TikTokPublishingService $publishingService;

    public function __construct(
        ?TikTokTokenService $tokenService = null,
        ?TikTokAnalyticsService $analyticsService = null,
        ?TikTokPublishingService $publishingService = null
    ) {
        $this->tokenService = $tokenService ?? new TikTokTokenService();
        $this->analyticsService = $analyticsService ?? new TikTokAnalyticsService($this->tokenService);
        $this->publishingService = $publishingService ?? new TikTokPublishingService(
            $this->tokenService,
            $this->analyticsService
        );
    }

    public function getCreatorInfo(SocialAccount $account): array
    {
        return $this->publishingService->getCreatorInfo($account);
    }

    public function publishVideo(
        SocialAccount $account,
        string $videoPath,
        string $title,
        array $options = [],
        ?string $videoUrl = null
    ): array {
        return $this->publishingService->publishVideo($account, $videoPath, $title, $options, $videoUrl);
    }

    public function checkPublishStatus(SocialAccount $account, string $publishId): array
    {
        return $this->publishingService->checkPublishStatus($account, $publishId);
    }

    public function ensureValidToken(SocialAccount $account, bool $force = false): void
    {
        $this->tokenService->ensureValidToken($account, $force);
    }

    public function getVideoDetails(SocialAccount $account, string $videoId): array
    {
        return $this->analyticsService->getVideoDetails($account, $videoId);
    }

    public function getVideoStats(SocialAccount $account, array $filters = []): array
    {
        return $this->analyticsService->getVideoStats($account, $filters);
    }

    public function getUserStats(SocialAccount $account): array
    {
        return $this->analyticsService->getUserStats($account);
    }

    public function getDemographics(SocialAccount $account): array
    {
        return $this->analyticsService->getDemographics($account);
    }

    public function listVideos(SocialAccount $account, int $maxCount = 20): array
    {
        return $this->analyticsService->listVideos($account, $maxCount);
    }

    public function deletePost(SocialAccount $account, string $postId): array
    {
        return $this->publishingService->deletePost($account, $postId);
    }
}

