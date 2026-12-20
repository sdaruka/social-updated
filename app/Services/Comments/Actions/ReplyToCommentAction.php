<?php

namespace App\Services\Comments\Actions;

use App\Exceptions\Domain\ThirdPartyApiException;
use App\Models\Comment;
use App\Models\User;
use App\Support\Observability\ObservabilityContext;
use Illuminate\Support\Facades\Log;

class ReplyToCommentAction
{
    /**
     * Handle the reply to comment action.
     *
     * @param User $user
     * @param Comment $comment
     * @param string $content
     * @return Comment
     * @throws ThirdPartyApiException
     */
    public function handle(User $user, Comment $comment, string $content): Comment
    {
        $context = ObservabilityContext::context([
            'comment_id' => $comment->id,
            'post_id' => $comment->post_id,
            'account_id' => $comment->social_account_id,
            'provider' => $comment->platform,
            'user_id' => $user->id,
        ]);

        if (!$user->hasAccessToAccount($comment->social_account_id)) {
            throw new \Exception('Unauthorized', 403);
        }

        try {
            $service = \App\Services\Social\SocialPlatformFactory::create($comment->socialAccount);
        } catch (\InvalidArgumentException $e) {
            throw ThirdPartyApiException::providerFailure(
                $comment->platform,
                "Reply not supported for {$comment->platform}.",
                'THIRD_PARTY_UNSUPPORTED',
                400,
                false
            );
        }

        // For most platforms with restricted nesting, we must reply to the root parent.
        $targetExternalId = $comment->external_id;
        $platformsWithRestrictedNesting = ['youtube', 'instagram', 'facebook'];

        if (in_array($comment->platform, $platformsWithRestrictedNesting) && $comment->parent_id) {
            // Ensure root_parent is loaded or fetch it
            $rootParent = $comment->root_parent;
            if ($rootParent) {
                $targetExternalId = $rootParent->external_id;
            }
        }

        $result = $service->replyToComment($comment->socialAccount, $targetExternalId, $content);

        if ($result['success']) {
            return Comment::create([
                'social_account_id' => $comment->social_account_id,
                'external_id' => $result['data']['id'] ?? $result['data']['external_id'] ?? 'reply_' . uniqid(),
                'parent_id' => $comment->id,
                'author_name' => 'Me',
                'author_avatar' => $user->avatar,
                'content' => $content,
                'platform' => $comment->platform,
                'is_reply_by_me' => true,
                'published_at' => now(),
                'post_id' => $comment->post_id,
            ]);
        }

        Log::error('Inbox reply failed', array_merge($context, [
            'provider_response' => $result,
        ]));

        throw ThirdPartyApiException::providerFailure(
            $comment->platform,
            $result['error'] ?? 'Unknown error',
            'THIRD_PARTY_API_FAILED',
            502,
            true
        );
    }
}
