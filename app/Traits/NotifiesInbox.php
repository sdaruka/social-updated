<?php

namespace App\Traits;

use App\Models\SocialAccount;
use App\Models\Comment;
use App\Models\User;
use App\Notifications\NewCommentReceived;
use App\Events\CommentReceived;

trait NotifiesInbox
{
    /**
     * Notify all users who have access to this account about a new comment.
     * This includes both the account owner and any users the account is shared with.
     */
    protected function notifyInboxUsers(SocialAccount $account, Comment $comment)
    {
        /** @var User $owner */
        $owner = $account->user;
        if ($owner) {
            $owner->notify(new NewCommentReceived($comment));
            broadcast(new CommentReceived($comment, $owner->id));
        }

        // 2. Notify Shared Users
        $sharedUsers = User::whereHas('sharedAccounts', function ($q) use ($account) {
            $q->where('social_accounts.id', $account->id);
        })->get();

        /** @var User $sharedUser */
        foreach ($sharedUsers as $sharedUser) {
            if ($owner && $sharedUser->id === $owner->id)
                continue;

            $sharedUser->notify(new NewCommentReceived($comment));
            broadcast(new CommentReceived($comment, $sharedUser->id));
        }
    }
}
