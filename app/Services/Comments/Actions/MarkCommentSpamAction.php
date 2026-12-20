<?php

namespace App\Services\Comments\Actions;

use App\Models\Comment;
use App\Models\User;

class MarkCommentSpamAction
{
    /**
     * Handle the mark comment as spam action.
     *
     * @param User $user
     * @param Comment $comment
     * @return bool
     * @throws \Exception
     */
    public function handle(User $user, Comment $comment): bool
    {
        if (!$user->hasAccessToAccount($comment->social_account_id)) {
            throw new \Exception('Unauthorized', 403);
        }

        return $comment->update(['is_spam' => true]);
    }
}
