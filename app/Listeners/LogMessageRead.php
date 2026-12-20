<?php

namespace App\Listeners;

use App\Events\MessageRead;
use Illuminate\Support\Facades\Log;

class LogMessageRead
{
    public function handle(MessageRead $event): void
    {
        Log::info('Message read event handled', [
            'conversation_id' => $event->conversation_id,
            'message_id' => $event->message_id,
            'read_at' => $event->read_at,
        ]);
    }
}
