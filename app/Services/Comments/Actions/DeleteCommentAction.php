<?php

namespace App\Services\Comments\Actions;

use App\Exceptions\Domain\ThirdPartyApiException;
use App\Models\Comment;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class DeleteCommentAction
{
    /**
     * Handle the delete comment action.
     *
     * @param User $user
     * @param Comment $comment
     * @return bool
     * @throws ThirdPartyApiException
     */
    public function handle(User $user, Comment $comment): bool
    {
        if (!$user->hasAccessToAccount($comment->social_account_id)) {
            throw new \Exception('Unauthorized', 403);
        }

        if ($comment->platform === 'youtube') {
            $service = app(\App\Services\Comments\YouTubeCommentService::class);
            $result = $service->deleteComment($comment->socialAccount, $comment->external_id);

            if (!$result['success']) {
                throw ThirdPartyApiException::providerFailure(
                    'youtube',
                    $result['error'] ?? 'Failed to delete comment',
                    'THIRD_PARTY_API_FAILED',
                    502,
                    true
                );
            }
        }

        return $comment->delete();
    }
}
