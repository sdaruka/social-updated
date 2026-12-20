<?php

namespace App\Services\Webhooks;

use App\Http\Controllers\Api\Concerns\HandlesWebhookEvents;

class MetaWebhookProcessor
{
    use HandlesWebhookEvents;

    public function handle(array $payload): void
    {
        $this->processWebhookEvents($payload);
    }
}
