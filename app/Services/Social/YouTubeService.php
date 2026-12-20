<?php

namespace App\Services\Social;

use App\Models\SocialAccount;
use App\Services\Social\YouTube\YouTubeAnalyticsService;
use App\Services\Social\YouTube\YouTubeImportService;
use App\Services\Social\YouTube\YouTubeLiveService;
use App\Services\Social\YouTube\YouTubePublishingService;
use App\Services\Social\YouTube\YouTubeTokenService;

class YouTubeService
{
    protected $accessToken;

    private YouTubeTokenService $tokenService;
    private YouTubeLiveService $liveService;
    private YouTubePublishingService $publishingService;
    private YouTubeAnalyticsService $analyticsService;
    private YouTubeImportService $importService;

    public function __construct(
        $accessToken = null,
        ?YouTubeTokenService $tokenService = null,
        ?YouTubeLiveService $liveService = null,
        ?YouTubePublishingService $publishingService = null,
        ?YouTubeAnalyticsService $analyticsService = null,
        ?YouTubeImportService $importService = null
    ) {
        $this->accessToken = $accessToken;
        $this->tokenService = $tokenService ?? new YouTubeTokenService();
        $this->liveService = $liveService ?? new YouTubeLiveService($this->tokenService);
        $this->publishingService = $publishingService ?? new YouTubePublishingService($this->tokenService);
        $this->analyticsService = $analyticsService ?? new YouTubeAnalyticsService($this->tokenService);
        $this->importService = $importService ?? new YouTubeImportService();
    }

    public function createLiveBroadcast(SocialAccount $account, $title, $description = '', $privacy = 'public'): array
    {
        return $this->liveService->createLiveBroadcast($account, $title, $description, $privacy);
    }

    public function transitionBroadcast($broadcastId, $status): array
    {
        return $this->liveService->transitionBroadcast($this->accessToken, $broadcastId, $status);
    }

    public function getLiveChatMessages($liveChatId, $pageToken = null): array
    {
        return $this->liveService->getLiveChatMessages($this->accessToken, $liveChatId, $pageToken);
    }

    public function sendLiveChatMessage($liveChatId, $message): array
    {
        return $this->liveService->sendLiveChatMessage($this->accessToken, $liveChatId, $message);
    }

    public function publishVideo(
        SocialAccount $account,
        $videoPath,
        $title,
        $description,
        $visibility = 'public',
        $thumbnailPath = null,
        $madeForKids = false,
        $categoryId = '22'
    ): array {
        return $this->publishingService->publishVideo(
            $account,
            $videoPath,
            $title,
            $description,
            $visibility,
            $thumbnailPath,
            $madeForKids,
            $categoryId
        );
    }

    public function deletePost(SocialAccount $account, $postId): array
    {
        return $this->publishingService->deletePost($account, $postId);
    }

    public function setThumbnail(SocialAccount $account, $videoId, $imagePath): void
    {
        $this->publishingService->setThumbnail($account, $videoId, $imagePath);
    }

    public function getVideoDetails(SocialAccount $account, $videoId): array
    {
        return $this->analyticsService->getVideoDetails($account, $videoId);
    }

    public function downloadVideo($videoIdOrUrl, $savePath): array
    {
        return $this->importService->downloadVideo($videoIdOrUrl, $savePath);
    }

    public function getVideosDetails(SocialAccount $account, array $videoIds): array
    {
        return $this->analyticsService->getVideosDetails($account, $videoIds);
    }

    public function getVideoStats(SocialAccount $account, $videoId): array
    {
        return $this->analyticsService->getVideoStats($account, $videoId);
    }

    public function getChannelStats(SocialAccount $account): array
    {
        return $this->analyticsService->getChannelStats($account);
    }

    public function getDemographics(SocialAccount $account): array
    {
        return $this->analyticsService->getDemographics($account);
    }

    public function listVideos(SocialAccount $account, $limit = 20): array
    {
        return $this->analyticsService->listVideos($account, $limit);
    }

    public function ensureValidToken(SocialAccount $account, bool $force = false): void
    {
        $this->tokenService->ensureValidToken($account, $force);
    }
}

