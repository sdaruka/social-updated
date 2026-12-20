<?php

namespace App\Services\Social;

use Illuminate\Support\Facades\Log;
use App\Models\SocialAccount;

abstract class AbstractSocialPlatform implements SocialPlatformInterface
{
    /**
     * Log a platform-specific error.
     */
    protected function logError(string $platform, string $action, \Exception $e): void
    {
        Log::error("SocialPlatform [{$platform}] Error during [{$action}]: " . $e->getMessage(), [
            'exception' => $e,
            'trace' => $e->getTraceAsString(),
        ]);
    }

    /**
     * Delete a post from the platform (Default: Not Supported).
     */
    public function deletePost(SocialAccount $account, string $platformPostId): array
    {
        return $this->errorResponse("Deletion is not supported for " . $account->provider . ".");
    }

    /**
     * Standardized error response format.
     */
    protected function errorResponse(string $message, int $code = 400): array
    {
        return [
            'success' => false,
            'message' => $message,
            'code' => $code,
        ];
    }

    /**
     * Fetch recent comments for a social account (Default: Not Supported).
     */
    public function getComments(SocialAccount $account, int $limit = 20): array
    {
        return $this->errorResponse("Fetching comments is not supported for " . $account->provider . ".");
    }

    /**
     * Reply to a specific comment on the platform (Default: Not Supported).
     */
    public function replyToComment(SocialAccount $account, string $commentId, string $message): array
    {
        return $this->errorResponse("Replying to comments is not supported for " . $account->provider . ".");
    }
}
