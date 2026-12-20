<?php

namespace App\Listeners;

use App\Events\MessageReactionUpdated;
use Illuminate\Support\Facades\Log;

class LogMessageReactionUpdated
{
    public function handle(MessageReactionUpdated $event): void
    {
        Log::info('Message reaction updated event handled', [
            'conversation_id' => $event->conversationId,
            'message_id' => $event->messageId,
            'reactions_count' => is_countable($event->reactions) ? count($event->reactions) : null,
        ]);
    }
}
