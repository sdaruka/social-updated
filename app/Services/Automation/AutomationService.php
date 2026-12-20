<?php

namespace App\Services\Automation;

use App\Models\Post;
use App\Models\Workflow;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class AutomationService
{
    /**
     * Trigger workflows for a specific event.
     */
    public function triggerEvent(string $eventType, $payload): void
    {
        $workflows = Workflow::where('trigger_type', $eventType)
            ->where('is_active', true)
            ->get();

        foreach ($workflows as $workflow) {
            $this->dispatchWorkflow($workflow, $payload);
        }
    }

    /**
     * Dispatch a single n8n workflow.
     */
    protected function dispatchWorkflow(Workflow $workflow, $payload): void
    {
        try {
            Http::timeout(10)->post($workflow->n8n_webhook_url, [
                'event' => $workflow->trigger_type,
                'workflow_id' => $workflow->id,
                'timestamp' => now()->toIso8601String(),
                'payload' => $payload,
            ]);

            Log::info("Automation: Triggered workflow [{$workflow->name}] for event [{$workflow->trigger_type}]");
        } catch (\Exception $e) {
            Log::error("Automation: Workflow [{$workflow->name}] failed: " . $e->getMessage());
        }
    }
}
