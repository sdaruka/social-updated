<?php

namespace App\Listeners;

use App\Events\MediaProcessingProgress;
use Illuminate\Support\Facades\Log;

class LogMediaProcessingProgress
{
    public function handle(MediaProcessingProgress $event): void
    {
        Log::info('Media processing progress event handled', [
            'media_id' => $event->mediaId,
            'user_id' => $event->userId,
            'percentage' => $event->percentage,
        ]);
    }
}

