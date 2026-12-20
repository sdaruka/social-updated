<?php

namespace App\Listeners;

use App\Events\ClientTyping;
use Illuminate\Support\Facades\Log;

class LogClientTyping
{
    public function handle(ClientTyping $event): void
    {
        Log::info('Client typing event handled', [
            'conversation_id' => $event->conversation_id,
            'is_typing' => $event->is_typing,
        ]);
    }
}

