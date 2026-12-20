<?php

namespace App\Listeners;

use App\Events\MediaProcessed;
use Illuminate\Support\Facades\Log;

class LogMediaProcessed
{
    public function handle(MediaProcessed $event): void
    {
        Log::info('Media processed event handled', [
            'media_id' => $event->media->id ?? null,
            'user_id' => $event->media->user_id ?? null,
            'error' => $event->errorMessage,
        ]);
    }
}

