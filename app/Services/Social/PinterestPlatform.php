<?php

namespace App\Services\Social;

use App\Models\SocialAccount;
use App\Models\Post;
use App\Services\Social\Pinterest\PinterestService;
use Exception;

class PinterestPlatform extends AbstractSocialPlatform
{
    protected PinterestService $pinterestService;

    public function __construct(PinterestService $pinterestService)
    {
        $this->pinterestService = $pinterestService;
    }

    public function getProfile(SocialAccount $account): array
    {
        try {
            $data = $this->pinterestService->getProfile($account);
            return ['success' => true, 'data' => $data];
        } catch (Exception $e) {
            $this->logError('Pinterest', 'getProfile', $e);
            return $this->errorResponse($e->getMessage());
        }
    }

    public function publishPost(SocialAccount $account, Post $post): array
    {
        try {
            // Pinterest requires a board_id. We'll try to find one from account metadata or use first available.
            $metadata = $account->metadata ?? [];
            $boardId = $metadata['pinterest_board_id'] ?? null;

            if (!$boardId) {
                $boards = $this->pinterestService->getBoards($account);
                if (empty($boards)) {
                    throw new Exception('No Pinterest boards found. Please create a board first.');
                }
                $boardId = $boards[0]['id'];
            }

            $versions = $post->versions ?? [];
            $commonContent = is_array($post->content) ? ($post->content['content'] ?? '') : (is_string($post->content) ? $post->content : '');
            $hashtags = $post->hashtags ?? (is_array($post->content) ? ($post->content['hashtags'] ?? '') : '');

            $title = $post->title ?? 'Post from Publio';
            $description = $versions['pinterest']['content'] ?? ($commonContent . ($hashtags ? "\n\n" . $hashtags : ''));
            $link = config('app.url'); // Fallback link

            // Pinterest requires an image.
            $mediaUrl = $post->media_url ?? null;
            if (!$mediaUrl && !empty($post->attachments)) {
                $mediaUrl = $post->attachments[0]['url'] ?? null;
            }

            if (!$mediaUrl) {
                throw new Exception('Pinterest requires an image attachment.');
            }

            $response = $this->pinterestService->publishPin($account, $boardId, $title, $description, $link, $mediaUrl);
            
            return ['success' => true, 'data' => $response];
        } catch (Exception $e) {
            $this->logError('Pinterest', 'publishPost', $e);
            return $this->errorResponse($e->getMessage());
        }
    }

    public function getPostStats(SocialAccount $account, string $platformPostId): array
    {
        try {
            $data = $this->pinterestService->getPinAnalytics($account, $platformPostId);
            return ['success' => true, 'data' => $data];
        } catch (Exception $e) {
            $this->logError('Pinterest', 'getPostStats', $e);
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
