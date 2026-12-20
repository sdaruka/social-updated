<?php

namespace App\Listeners;

use App\Events\ClientSignal;
use Illuminate\Support\Facades\Log;

class LogClientSignal
{
    public function handle(ClientSignal $event): void
    {
        Log::info('Client signal event handled', [
            'conversation_id' => $event->conversationId,
            'sender_id' => $event->senderId,
            'signal_type' => is_array($event->data) ? ($event->data['type'] ?? null) : null,
        ]);
    }
}

