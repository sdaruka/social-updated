<?php

namespace App\Jobs\AI;

use App\Models\AIConfiguration;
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
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class GenerateUGCVisualJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $timeout = 300; // Visual gen takes longer

    /**
     * @param string $visualType 'image' or 'video'
     */
    public function __construct(
        protected User $user,
        protected string $visualType,
        protected array $details,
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
    ): void {
        try {
            $provider = $this->details['provider'] ?? null;

            $isRefinement = $this->details['is_refinement'] ?? false;
            $promptKey = $isRefinement ? 'ugc_visual_refiner' : 'ugc_visual_prompter';

            $promptData = $promptRepo->get($promptKey, [
                'visual_type' => $this->visualType,
                'product_details' => is_array($this->details['analysis']) ? json_encode($this->details['analysis']) : ($this->details['analysis'] ?? 'Unknown product'),
                'user_instructions' => $this->details['user_context'] ?? '',
                'refinement_instructions' => $this->details['refinement_instructions'] ?? '',
                'previous_url' => $this->details['previous_url'] ?? '',
                'style' => 'UGC Authentic',
                'lighting' => $this->details['lighting'] ?? 'natural',
                'color_temperature' => $this->details['color_temperature'] ?? 'neutral'
            ]);

            $model = $this->details['model'] ?? null;
            $model = $this->sanitizeModel($provider, $this->visualType, $model);

            $serviceOptions = [
                'provider' => $provider,
                'disable_failover' => true,
            ];

            if ($this->visualType === 'image') {
                $result = $ai->generateImage($promptData['user'], ['model' => $model], $serviceOptions);
            } else {
                $result = $ai->generateVideo($promptData['user'], ['model' => $model], $serviceOptions);
            }

            if ($result['success']) {
                $providerUsed = (string) ($result['provider'] ?? $provider ?? 'ai_multimedia');
                $modelUsed = (string) ($result['model'] ?? $model);
                $usageData = is_array($result['usage'] ?? null) ? $result['usage'] : [];
                $calculatedCost = isset($usageData['cost'])
                    ? (float) $usageData['cost']
                    : $pricing->estimateVisualCost($this->visualType, $modelUsed, $providerUsed);

                // Log Usage
                $quota->recordUsage(
                    $this->user,
                    $providerUsed,
                    $modelUsed,
                    isset($usageData['total_tokens']) ? (int) $usageData['total_tokens'] : null,
                    $calculatedCost
                );

                Cache::put("ai_job_{$this->jobId}", [
                    'status' => 'completed',
                    'type' => $this->visualType,
                    'url' => $result['url'] ?? $result['content'] ?? null
                ], now()->addHours(1));
            } else {
                Cache::put("ai_job_{$this->jobId}", [
                    'status' => 'failed',
                    'error' => $this->sanitizeErrorMessage($result['error'] ?? 'Generation failed')
                ], now()->addHours(1));
            }

        } catch (\Exception $e) {
            Log::error("GenerateUGCVisualJob Error: " . $e->getMessage());
            Cache::put("ai_job_{$this->jobId}", [
                'status' => 'failed',
                'error' => $this->sanitizeErrorMessage($e->getMessage())
            ], now()->addHours(1));
        }
    }

    protected function sanitizeModel(?string $provider, string $type, ?string $model): string
    {
        $m = strtolower($model ?? '');
        $provider = strtolower((string) $provider);
        $type = strtolower($type);

        $config = null;
        if ($provider !== '') {
            $config = AIConfiguration::query()->where('provider', $provider)->first();
        }

        $candidates = [];
        if ($config) {
            $candidates = array_values(array_unique(array_filter(array_map(
                fn ($value) => is_string($value) ? trim($value) : '',
                array_merge(
                    Arr::wrap(data_get($config->settings, 'cached_models', [])),
                    Arr::wrap($config->selected_model)
                )
            ))));
        }

        $findCandidate = function (array $models, string $pattern): ?string {
            foreach ($models as $candidate) {
                if (is_string($candidate) && preg_match($pattern, $candidate)) {
                    return $candidate;
                }
            }
            return null;
        };

        $imagePattern = '/(dall-e|gpt-?image|flux|kontext|stable|midjourney|midijourney|imagen|canvas|recraft|black-forest|rtist|seedream|nano[\\s-]*banana|banana|image|generate)/i';
        $videoPattern = '/(seedance|sora|vidu|vio|kling|luma|runway|gen-2|gen-3|pika|hailuo|minimax|cogvideo|wan|mochi|svd|sove|veo|video)/i';

        if ($provider === 'openai') {
            if ($type === 'image') {
                if (str_contains($m, 'dall-e') || str_contains($m, 'gpt-image')) {
                    return $model ?? 'dall-e-3';
                }
                return $findCandidate($candidates, $imagePattern) ?? 'dall-e-3';
            }
            $videoCandidate = $findCandidate($candidates, $videoPattern);
            if ($videoCandidate) {
                return $videoCandidate;
            }
            return str_contains($m, 'sora') ? ($model ?? 'sora') : 'sora-2';
        }

        if ($provider === 'gemini') {
            if ($type === 'image') {
                if (preg_match($imagePattern, $m)) {
                    return $model ?? 'gemini-3.1-flash-image-preview';
                }
                return $findCandidate($candidates, $imagePattern) ?? 'gemini-3.1-flash-image-preview';
            }
            $videoCandidate = $findCandidate($candidates, $videoPattern);
            return $videoCandidate ?? ($model ?? 'veo-3.1-generate-preview');
        }

        if ($provider === 'openrouter') {
            if ($type === 'image') {
                if (preg_match($imagePattern, $m)) {
                    return $model ?? '';
                }
                return $findCandidate($candidates, $imagePattern) ?? ($model ?? '');
            }
            if (preg_match($videoPattern, $m)) {
                return $model ?? '';
            }
            return $findCandidate($candidates, $videoPattern) ?? ($model ?? '');
        }

        // Custom / third-party provider - trust the user-selected model
        return $model ?? '';
    }

    protected function sanitizeErrorMessage(string $message): string
    {
        $trimmed = trim($message);
        if ($trimmed === '') {
            return 'Generation failed.';
        }

        if (stripos($trimmed, '<!doctype') !== false || stripos($trimmed, '<html') !== false) {
            return 'Provider returned an HTML error page. Please verify the model and API key.';
        }

        return strip_tags($trimmed);
    }
}
