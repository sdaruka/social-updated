<?php

namespace App\Observers;

use App\Models\Comment;
use App\Services\Engagements\EngagementSyncService;

class CommentEngagementObserver
{
    public function __construct(
        private readonly EngagementSyncService $syncService
    ) {
    }

    public function saved(Comment $comment): void
    {
        $this->syncService->syncFromComment($comment);
    }

    public function deleted(Comment $comment): void
    {
        $this->syncService->deleteForSource(Comment::class, $comment->id);
    }
}
