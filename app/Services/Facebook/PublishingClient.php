<?php

namespace App\Services\Facebook;

use App\Models\SocialAccount;
use App\Services\FacebookService;

class PublishingClient
{
    public function __construct(private readonly FacebookService $facebookService)
    {
    }

    public function publishToFacebookPage(SocialAccount $account, string $message, array $mediaFiles = []): array
    {
        return $this->facebookService->publishToFacebookPage($account, $message, $mediaFiles);
    }

    public function publishReelToFacebookPage(SocialAccount $account, string $message, string $videoPath): array
    {
        return $this->facebookService->publishReelToFacebookPage($account, $message, $videoPath);
    }

    public function publishToInstagram(SocialAccount $account, string $caption, array $mediaFiles = []): array
    {
        return $this->facebookService->publishToInstagram($account, $caption, $mediaFiles);
    }
}

