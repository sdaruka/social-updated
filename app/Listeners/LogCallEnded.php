<?php

namespace App\Listeners;

use App\Events\CallEnded;
use Illuminate\Support\Facades\Log;

class LogCallEnded
{
    public function handle(CallEnded $event): void
    {
        Log::info('Call ended event handled', [
            'conversation_id' => $event->conversationId,
        ]);
    }
}
