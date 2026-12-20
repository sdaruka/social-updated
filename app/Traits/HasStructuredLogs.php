<?php

namespace App\Traits;

use App\Support\Observability\ObservabilityContext;

trait HasStructuredLogs
{
    /**
     * Get the observability context for logging.
     * 
     * @param array $extra Additional context data
     * @return array
     */
    protected function getLogContext(array $extra = []): array
    {
        $context = [
            'job_id' => $this->job?->getJobId(),
            'attempt' => method_exists($this, 'attempts') ? $this->attempts() : null,
        ];

        // Try to gather common IDs if properties exist on the job
        if (isset($this->post) && is_object($this->post)) {
            $context['post_id'] = $this->post->id;
        }
        if (isset($this->account) && is_object($this->account)) {
            $context['account_id'] = $this->account->id;
            $context['provider'] = $this->account->provider;
        }
        if (isset($this->socialAccount) && is_object($this->socialAccount)) {
            $context['account_id'] = $this->socialAccount->id;
            $context['provider'] = $this->socialAccount->provider;
        }
        if (isset($this->userId)) {
            $context['user_id'] = $this->userId;
        }
        if (isset($this->media) && is_object($this->media)) {
            $context['media_id'] = $this->media->id;
        }
        if (isset($this->conversation) && is_object($this->conversation)) {
            $context['conversation_id'] = $this->conversation->id;
        }
        if (isset($this->externalMediaId)) {
            $context['external_media_id'] = (string) $this->externalMediaId;
        }

        return ObservabilityContext::context(array_merge($context, $extra));
    }
}
