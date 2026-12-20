<?php

namespace App\Jobs\AI;

use App\Models\User;
use App\Services\AI\ModelPricingService;
use App\Services\AI\PromptRepository;
use App\Services\AI\QuotaService;
use App\Services\AI\ResilientAIService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class AnalyzeProductJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 120;

    /**
     * Create a new job instance.
     */
    public function __construct(
        protected User $user,
        protected string $mediaPath,
        protected string $jobId,
        protected string $type = 'product_analyzer'
    ) {
    }

    /**
     * Execute the job.
     */
    public function handle(
        PromptRepository $promptRepo,
        QuotaService $quota,
        ResilientAIService $ai,
        ModelPricingService $pricing,
    ): void
    {
        try {
            $promptData = $promptRepo->get($this->type);

            $result = $ai->analyzeMedia($this->mediaPath, $promptData['user']);

            if ($result['success']) {
                $analysis = $result['content'];
                $providerUsed = (string) ($result['provider'] ?? 'gemini');
                $modelUsed = (string) ($result['model'] ?? 'multimodal');
                $usageData = is_array($result['usage'] ?? null) ? $result['usage'] : [];
                $costData = $pricing->estimateTextCost(
                    $modelUsed,
                    $providerUsed,
                    $usageData,
                    (string) ($promptData['user'] ?? ''),
                    (string) $analysis,
                );

                $quota->recordUsage(
                    $this->user,
                    $providerUsed,
                    $modelUsed,
                    $costData['total_tokens'] ?: null,
                    isset($usageData['cost']) ? (float) $usageData['cost'] : $costData['cost']
                );

                Cache::put("ai_job_{$this->jobId}", [
                    'status' => 'completed',
                    'type' => 'analysis',
                    'result' => $analysis
                ], now()->addHours(1));
            } else {
                Cache::put("ai_job_{$this->jobId}", [
                    'status' => 'failed',
                    'error' => $result['error'] ?? 'Analysis failed'
                ], now()->addHours(1));
            }

        } catch (\Exception $e) {
            Log::error("AnalyzeProductJob Error: " . $e->getMessage());
            Cache::put("ai_job_{$this->jobId}", [
                'status' => 'failed',
                'error' => $e->getMessage()
            ], now()->addHours(1));
        }
    }
}
