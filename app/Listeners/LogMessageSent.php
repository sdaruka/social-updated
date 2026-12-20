<?php

namespace App\Listeners;

use App\Events\MessageSent;
use Illuminate\Support\Facades\Log;

class LogMessageSent
{
    public function handle(MessageSent $event): void
    {
        Log::info('Message sent event handled', [
            'message_id' => $event->message->id ?? null,
            'conversation_id' => $event->message->conversation_id ?? null,
        ]);
    }
}

