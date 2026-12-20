<?php

namespace App\Observers;

use App\Models\Message;
use App\Services\Engagements\EngagementSyncService;

class MessageEngagementObserver
{
    public function __construct(
        private readonly EngagementSyncService $syncService
    ) {
    }

    public function saved(Message $message): void
    {
        $this->syncService->syncFromMessage($message);
    }

    public function deleted(Message $message): void
    {
        $this->syncService->deleteForSource(Message::class, $message->id);
    }
}
