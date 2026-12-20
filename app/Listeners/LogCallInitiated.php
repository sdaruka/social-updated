<?php

namespace App\Listeners;

use App\Events\CallInitiated;
use Illuminate\Support\Facades\Log;

class LogCallInitiated
{
    public function handle(CallInitiated $event): void
    {
        Log::info('Call initiated event handled', [
            'conversation_id' => $event->conversationId,
            'calling_user_id' => $event->callingUserId,
            'recipient_id' => $event->recipientId,
        ]);
    }
}
