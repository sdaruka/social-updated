<?php

namespace App\Listeners;

use App\Events\MessageReacted;
use Illuminate\Support\Facades\Log;

class LogMessageReacted
{
    public function handle(MessageReacted $event): void
    {
        Log::info('Message reacted event handled', [
            'conversation_id' => $event->conversationId,
            'message_id' => $event->messageId,
            'reactions_count' => is_countable($event->reactions) ? count($event->reactions) : null,
        ]);
    }
}
