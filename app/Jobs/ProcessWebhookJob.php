<?php

namespace App\Jobs;

use App\Services\Webhooks\MetaWebhookProcessor;
use App\Services\Webhooks\WebhookSignatureVerifier;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessWebhookJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        private readonly string $platform,
        private readonly array $payload,
        private readonly string $rawBody,
        private readonly array $headers,
    ) {
        $this->onQueue('webhooks');
    }

    public function platform(): string
    {
        return $this->platform;
    }

    public function handle(
        WebhookSignatureVerifier $verifier,
        MetaWebhookProcessor $metaProcessor,
    ): void {
        if (!$verifier->verify($this->platform, $this->rawBody, $this->headers)) {
            Log::warning('Webhook signature verification failed', [
                'platform' => $this->platform,
            ]);
            return;
        }

        if (in_array($this->platform, ['facebook', 'instagram'], true)) {
            $metaProcessor->handle($this->payload);
            return;
        }

        Log::info('Webhook received (unhandled platform)', [
            'platform' => $this->platform,
            'payload' => $this->payload,
        ]);
    }
}
