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

class GenerateAISuggestionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 90;

    /**
     * Create a new job instance.
     */
    public function __construct(
        protected User $user,
        protected array $params,
        protected string $jobId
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
            // Map request types to PromptRepository keys
            $typeMap = [
                'full_post' => 'caption_generator',
                'viral' => 'viral_caption_generator',
                'title' => 'title_generator',
                'hashtags' => 'hashtag_generator',
                'video_hook' => 'video_hook',
                'content_idea' => 'content_idea',
                'field_enhancer' => 'product_field_enhancer',
                'seo_optimizer' => 'seo_optimizer',
                'youtube_desc' => 'youtube_product_desc',
                'highlights' => 'feature_highlighter'
            ];

            $type = $this->params['type'] ?? 'full_post';
            $promptKey = $typeMap[$type] ?? 'caption_generator';

            // Get specific prompt based on type
            if ($promptKey === 'caption_generator') {
                $promptData = $promptRepo->getContextualPrompt(
                    $this->user,
                    $this->params['context'],
                    $this->params['platform'] ?? 'default',
                    $this->params['tone'] ?? 'professional'
                );
            } elseif ($promptKey === 'viral_caption_generator') {
                $promptData = $promptRepo->get($promptKey, [
                    'topic' => $this->params['context'],
                    'platform' => $this->params['platform'] ?? 'default',
                    'tone' => $this->params['tone'] ?? 'professional',
                    'max_length' => 2000 // Default for long captions
                ]);
            } elseif ($promptKey === 'product_field_enhancer') {
                $promptData = $promptRepo->get($promptKey, [
                    'field_name' => $this->params['field_name'] ?? 'content',
                    'original_content' => $this->params['context'],
                    'tone' => $this->params['tone'] ?? 'professional'
                ]);
            } else {
                $promptData = $promptRepo->get($promptKey, [
                    'topic' => $this->params['context'],
                    'description' => $this->params['context'],
                    'product_title' => $this->params['product_title'] ?? 'this product',
                    'highlights' => is_array($this->params['highlights'] ?? '') ? implode(', ', $this->params['highlights']) : ($this->params['highlights'] ?? ''),
                    'type' => $this->params['meta_type'] ?? 'meta description',
                    'keywords' => $this->params['keywords'] ?? 'standard e-commerce keywords',
                    'platform' => $this->params['platform'] ?? 'default',
                    'tone' => $this->params['tone'] ?? 'professional',
                    'count' => 3
                ]);
            }

            $finalPrompt = $promptData['user'];

            // Add formatting constraints
            if ($type === 'full_post') {
                $finalPrompt .= "\n\nCRITICAL OUTPUT FORMAT: Generate EXACTLY 3 suggestions separated by |||. Format each suggestion as: [TITLE]...[/TITLE] [CONTENT]...[/CONTENT] [HASHTAGS]...[/HASHTAGS].";
            } else {
                $finalPrompt .= "\n\nOUTPUT FORMAT: Generate EXACTLY 3 suggestions separated by |||.";
            }

            $result = $ai->generateContent($finalPrompt, [
                'provider' => $this->params['provider'] ?? null,
            ]);

            if ($result['success']) {
                // Log Usage
                $providerUsed = $result['provider'] ?? null;
                $config = $providerUsed
                    ? \App\Models\AIConfiguration::where('provider', $providerUsed)->first()
                    : \App\Models\AIConfiguration::where('is_active', true)->first();
                $modelUsed = (string) ($result['model'] ?? $config->selected_model ?? 'unknown');
                $usageData = is_array($result['usage'] ?? null) ? $result['usage'] : [];
                $costData = $pricing->estimateTextCost(
                    $modelUsed,
                    $providerUsed ?? $config->provider ?? null,
                    $usageData,
                    $finalPrompt,
                    (string) ($result['content'] ?? ''),
                );

                $quota->recordUsage(
                    $this->user,
                    $providerUsed ?? $config->provider ?? 'unknown',
                    $modelUsed,
                    $costData['total_tokens'] ?: null,
                    isset($usageData['cost']) ? (float) $usageData['cost'] : $costData['cost']
                );

                Cache::put("ai_job_{$this->jobId}", [
                    'status' => 'completed',
                    'type' => $type,
                    'content' => $result['content']
                ], now()->addHours(1));
            } else {
                Cache::put("ai_job_{$this->jobId}", [
                    'status' => 'failed',
                    'error' => $result['error'] ?? 'Generation failed'
                ], now()->addHours(1));
            }

        } catch (\Exception $e) {
            Log::error("GenerateAISuggestionJob Error: " . $e->getMessage());
            Cache::put("ai_job_{$this->jobId}", [
                'status' => 'failed',
                'error' => $e->getMessage()
            ], now()->addHours(1));
        }
    }
}
