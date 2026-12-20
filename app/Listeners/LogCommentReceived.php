<?php

namespace App\Listeners;

use App\Events\CommentReceived;
use Illuminate\Support\Facades\Log;

class LogCommentReceived
{
    public function handle(CommentReceived $event): void
    {
        Log::info('Comment received event handled', [
            'comment_id' => $event->comment->id ?? null,
            'social_account_id' => $event->comment->social_account_id ?? null,
            'platform' => $event->comment->platform ?? null,
        ]);
    }
}

