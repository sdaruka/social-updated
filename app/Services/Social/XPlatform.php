<?php

namespace App\Services\Social;

use App\Models\SocialAccount;
use App\Models\Post;
use App\Services\Social\X\XService;
use Exception;

class XPlatform extends AbstractSocialPlatform
{
    protected XService $xService;

    public function __construct(XService $xService)
    {
        $this->xService = $xService;
    }

    public function getProfile(SocialAccount $account): array
    {
        try {
            $data = $this->xService->getProfile($account);
            return ['success' => true, 'data' => $data];
        } catch (Exception $e) {
            $this->logError('X', 'getProfile', $e);
            return $this->errorResponse($e->getMessage());
        }
    }

    public function publishPost(SocialAccount $account, Post $post): array
    {
        try {
            $versions = $post->versions ?? [];
            $commonContent = is_array($post->content) ? ($post->content['content'] ?? '') : (is_string($post->content) ? $post->content : '');
            $hashtags = $post->hashtags ?? (is_array($post->content) ? ($post->content['hashtags'] ?? '') : '');

            $text = $versions['twitter']['content'] ?? ($commonContent . ($hashtags ? "\n\n" . $hashtags : ''));

            $response = $this->xService->publishTweet($account, $text);
            
            return ['success' => true, 'data' => $response];
        } catch (Exception $e) {
            $this->logError('X', 'publishPost', $e);
            return $this->errorResponse($e->getMessage());
        }
    }

    public function getPostStats(SocialAccount $account, string $platformPostId): array
    {
        try {
            $data = $this->xService->getTweetAnalytics($account, $platformPostId);
            return ['success' => true, 'data' => $data];
        } catch (Exception $e) {
            $this->logError('X', 'getPostStats', $e);
            return $this->errorResponse($e->getMessage());
        }
    }

    public function handleWebhook(array $data): void
    {
    }

    public function getComments(SocialAccount $account, int $limit = 20): array
    {
        return ['success' => false, 'error' => 'Not implemented'];
    }

    public function replyToComment(SocialAccount $account, string $commentId, string $message): array
    {
        return ['success' => false, 'error' => 'Not implemented'];
    }
}
