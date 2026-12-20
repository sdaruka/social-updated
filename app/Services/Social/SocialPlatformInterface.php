<?php

namespace App\Services\Social;

use App\Models\SocialAccount;
use App\Models\Post;

interface SocialPlatformInterface
{
    /**
     * Get platform-specific user profile/stats.
     */
    public function getProfile(SocialAccount $account): array;

    /**
     * Publish a post to the platform.
     */
    public function publishPost(SocialAccount $account, Post $post): array;

    /**
     * Fetch statistics for a specific post.
     */
    public function getPostStats(SocialAccount $account, string $platformPostId): array;

    /**
     * Delete a post from the platform.
     */
    public function deletePost(SocialAccount $account, string $platformPostId): array;

    /**
     * Handle platform-specific webhook data.
     */
    public function handleWebhook(array $data): void;

    /**
     * Fetch recent comments for a social account.
     */
    public function getComments(SocialAccount $account, int $limit = 20): array;

    /**
     * Reply to a specific comment on the platform.
     */
    public function replyToComment(SocialAccount $account, string $commentId, string $message): array;
}
