<?php

namespace App\Listeners;

use App\Events\CallAccepted;
use Illuminate\Support\Facades\Log;

class LogCallAccepted
{
    public function handle(CallAccepted $event): void
    {
        Log::info('Call accepted event handled', [
            'conversation_id' => $event->conversationId,
        ]);
    }
}
