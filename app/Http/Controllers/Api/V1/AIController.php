<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AI\ResilientAIService;
use App\Services\AI\PromptRepository;
use App\Jobs\AI\AnalyzeProductJob;
use App\Jobs\AI\GenerateAISuggestionJob;
use App\Jobs\AI\GenerateUGCVisualJob;
use App\Models\AIConfiguration;
use App\Services\AI\QuotaService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AIController extends Controller
{
    protected $quota;
    protected $ai;

    public function __construct(QuotaService $quota, ResilientAIService $ai)
    {
        $this->quota = $quota;
        $this->ai = $ai;
    }
    /**
     * Suggest content based on context (Asynchronous).
     */
    public function suggest(Request $request)
    {
        $user = auth()->user();
        if (!$this->quota->canUse($user)) {
            return response()->json([
                'success' => false,
                'error' => 'AI Quota reached. Please upgrade your plan.'
            ], 403);
        }

        $request->validate([
            'type' => 'required|string',
            'context' => 'required|string|max:1000',
            'platform' => 'nullable|string',
            'tone' => 'nullable|string',
            'field_name' => 'nullable|string',
        ]);

        $jobId = Str::uuid()->toString();

        // Initialize status to prevent race condition
        Cache::put("ai_job_{$jobId}", ['status' => 'processing'], now()->addMinutes(10));

        GenerateAISuggestionJob::dispatch(auth()->user(), $request->all(), $jobId);

        return response()->json([
            'success' => true,
            'job_id' => $jobId,
            'status' => 'processing'
        ]);
    }

    /**
     * Analyze media and extract product details.
     */
    public function analyze(Request $request)
    {
        $user = auth()->user();
        if (!$this->quota->canUse($user)) {
            return response()->json([
                'success' => false,
                'error' => 'AI Quota reached. Please upgrade your plan.'
            ], 403);
        }

        $request->validate([
            'media' => 'required|file|mimes:jpeg,png,jpg,mp4,mov|max:51200',
            'type' => 'nullable|string|in:product_analyzer,merchant_analyzer'
        ]);

        $type = $request->input('type', 'product_analyzer');
        $jobId = Str::uuid()->toString();
        $path = $request->file('media')->store('ai_analysis', 'public');
        $fullPath = storage_path("app/public/{$path}");

        // Initialize status to prevent race condition
        Cache::put("ai_job_{$jobId}", [
            'status' => 'processing',
            'type' => $type
        ], now()->addMinutes(10));

        AnalyzeProductJob::dispatch(auth()->user(), $fullPath, $jobId, $type);

        return response()->json([
            'success' => true,
            'job_id' => $jobId,
            'status' => 'processing'
        ]);
    }

    /**
     * Generate UGC image or video.
     */
    public function generateVisual(Request $request)
    {
        $user = auth()->user();
        if (!$this->quota->canUse($user)) {
            return response()->json([
                'success' => false,
                'error' => 'AI Quota reached. Please upgrade your plan.'
            ], 403);
        }

        $request->validate([
            'type' => 'required|in:image,video',
            'details' => 'required|array',
        ]);

        $visualType = (string) $request->input('type');
        $details = (array) $request->input('details', []);
        $config = $this->resolveVisualConfiguration($details);
        $model = is_string($details['model'] ?? null) ? $details['model'] : null;

        if (!$config || !$this->supportsVisualGeneration($config, $visualType, $model)) {
            if ($visualType === 'video') {
                return response()->json([
                    'success' => false,
                    'error' => 'Video generation currently requires a configured provider with a saved video-capable model.',
                ], 422);
            }

            return response()->json([
                'success' => false,
                'error' => 'Image generation currently requires a configured provider with a saved image-capable model.',
            ], 422);
        }

        $jobId = Str::uuid()->toString();

        // Initialize status to prevent race condition
        Cache::put("ai_job_{$jobId}", ['status' => 'processing'], now()->addMinutes(10));

        GenerateUGCVisualJob::dispatch(auth()->user(), $request->type, $request->details, $jobId);

        return response()->json([
            'success' => true,
            'job_id' => $jobId,
            'status' => 'processing'
        ]);
    }

    /**
     * Generate viral content using specialized prompts.
     */
    public function generateViralContent(Request $request)
    {
        $user = auth()->user();
        if (!$this->quota->canUse($user)) {
            return response()->json([
                'success' => false,
                'error' => 'AI Quota reached. Please upgrade your plan.'
            ], 403);
        }

        $request->validate([
            'context' => 'required|string|max:1000',
            'platform' => 'nullable|string',
            'tone' => 'nullable|string',
        ]);

        $jobId = Str::uuid()->toString();
        Cache::put("ai_job_{$jobId}", ['status' => 'processing'], now()->addMinutes(10));

        $params = $request->all();
        $params['type'] = 'viral'; // Force viral type

        GenerateAISuggestionJob::dispatch(auth()->user(), $params, $jobId);

        return response()->json([
            'success' => true,
            'job_id' => $jobId,
            'status' => 'processing'
        ]);
    }

    /**
     * Check the status of an AI job.
     */
    public function checkStatus($jobId)
    {
        $result = Cache::get("ai_job_{$jobId}");

        if (!$result) {
            return response()->json(['status' => 'not_found'], 404);
        }

        $user = auth()->user();
        $percentage = $this->quota->getUsagePercentage($user);

        if ($percentage >= 80 && $percentage < 100) {
            $result['quota_warning'] = "You have used " . round($percentage) . "% of your AI quota.";
        }

        return response()->json($result);
    }

    /**
     * Get available models for multimedia generation.
     */
    public function getModels(Request $request)
    {
        $refresh = null;
        $refreshProvider = $request->input('refresh_provider');
        if (is_string($refreshProvider) && trim($refreshProvider) !== '') {
            $config = $this->resolveVisualConfiguration(['provider' => $refreshProvider]);
            if (!$config) {
                $refresh = [
                    'success' => false,
                    'error' => 'No configured provider with an API key was found.',
                ];
            } else {
                $result = $this->ai->testConnectivity($config, [
                    'method' => 'getModels',
                    'disable_failover' => true,
                ]);

                $models = $this->extractModelsFromResult($result);
                if ($models === []) {
                    $refresh = [
                        'success' => false,
                        'error' => $result['error'] ?? 'Provider did not return a model list.',
                        'error_code' => $result['error_code'] ?? 'AI_MODELS_EMPTY',
                    ];
                } else {
                    $this->persistCachedModels($config, $models);
                    $refresh = [
                        'success' => true,
                        'provider' => $config->provider,
                        'models' => $models,
                        'refreshed_at' => data_get($config->settings, 'models_refreshed_at'),
                    ];
                }
            }
        }

        $configs = AIConfiguration::query()
            ->get()
            ->filter(fn (AIConfiguration $config) => is_string($config->api_key) && trim($config->api_key) !== '')
            ->values();

        $results = [
            'image' => [],
            'video' => [],
            'providers' => [],
            'image_providers' => [],
            'video_providers' => [],
            'active_provider' => null,
        ];

        $active = $configs->first(fn (AIConfiguration $config) => (bool) $config->is_active);
        $results['active_provider'] = $active?->provider;

        $ordered = $configs->sortBy(fn (AIConfiguration $config) => $config->is_active ? 0 : 1)->values();

        foreach ($ordered as $config) {
            $allModels = $this->allModelsForConfig($config);

            $results['providers'][] = [
                'title' => $config->display_name ?: ucwords($config->provider),
                'value' => $config->provider,
                'refreshed_at' => data_get($config->settings, 'models_refreshed_at'),
                'models' => $allModels,
            ];

            foreach ($this->savedMediaModelsForConfig($config) as $entry) {
                $results[$entry['type']][] = $entry;
            }
        }

        $results['image_providers'] = array_values(array_map(
            fn (array $provider) => $provider,
            collect($results['image'])
                ->map(fn (array $entry) => [
                    'title' => $entry['provider'],
                    'value' => $entry['provider_value'],
                ])
                ->unique(fn (array $entry) => $entry['value'])
                ->values()
                ->all()
        ));

        $results['video_providers'] = array_values(array_map(
            fn (array $provider) => $provider,
            collect($results['video'])
                ->map(fn (array $entry) => [
                    'title' => $entry['provider'],
                    'value' => $entry['provider_value'],
                ])
                ->unique(fn (array $entry) => $entry['value'])
                ->values()
                ->all()
        ));

        if ($configs->isEmpty()) {
            Log::info('AI multimedia models requested without any active saved provider.');
        }

        if ($refresh !== null) {
            $results['refresh'] = $refresh;
        }

        return response()->json($results);
    }

    public function getQuota(Request $request)
    {
        $user = auth()->user();
        $plan = $user->plan;

        return response()->json([
            'success' => true,
            'quota' => [
                'plan_name' => $plan ? $plan->name : 'Free',
                'limit' => $this->quota->getLimit($user),
                'used' => $this->quota->getCurrentUsage($user),
                'wallet_balance' => $this->quota->getWalletBalance($user),
                'total_available' => $this->quota->getTotalAvailable($user),
                'remaining' => $this->quota->getRemaining($user),
                'percentage' => round($this->quota->getUsagePercentage($user)),
            ]
        ]);
    }

    protected function formatModelName($model)
    {
        $name = str_replace(['/', ':', '-', '_'], ' ', $model);
        return ucwords($name);
    }

    /**
     * @return array<int,array{title:string,value:string,provider:string,provider_value:string,type:string}>
     */
    protected function savedMediaModelsForConfig(AIConfiguration $config): array
    {
        $providerTitle = $config->display_name ?: ucwords($config->provider);
        $savedModels = $this->allModelsForConfig($config);

        $entries = [];

        foreach ($savedModels as $model) {
            $types = $this->detectMediaTypes($model);

            foreach ($types as $type) {
                if (!$this->supportsVisualGeneration($config, $type, $model)) {
                    continue;
                }

                $entries[] = [
                    'title' => $this->formatModelName($model),
                    'value' => $model,
                    'provider' => $providerTitle,
                    'provider_value' => $config->provider,
                    'type' => $type,
                ];
            }
        }

        return collect($entries)
            ->unique(fn (array $entry) => $entry['provider_value'] . '|' . $entry['type'] . '|' . strtolower($entry['value']))
            ->values()
            ->all();
    }

    /**
     * @return array<int,string>
     */
    protected function allModelsForConfig(AIConfiguration $config): array
    {
        $savedModels = array_values(array_unique(array_filter(array_map(
            fn ($model) => is_string($model) ? trim($model) : '',
            array_merge(
                Arr::wrap(data_get($config->settings, 'cached_models', [])),
                Arr::wrap($config->selected_model)
            )
        ))));

        if ($savedModels === []) {
            $savedModels = $this->defaultMediaModelsForProvider($config->provider);
        }

        return $savedModels;
    }

    /**
     * @return array<int,string>
     */
    protected function detectMediaTypes(string $model): array
    {
        $normalized = strtolower($model);
        $types = [];

        if (preg_match('/(dall-e|gpt-?image|flux|kontext|stable|midijourney|midjourney|imagen|canvas|recraft|black-forest|rtist|seedream|image|generate|nano[\s-]*banana|banana)/i', $normalized)) {
            $types[] = 'image';
        }

        if (preg_match('/(seedance|sora|vidu|vio|kling|luma|runway|gen-2|gen-3|pika|hailuo|minimax|cogvideo|wan|mochi|svd|sove|veo|video)/i', $normalized)) {
            $types[] = 'video';
        }

        return $types;
    }

    /**
     * @return array<int,string>
     */
    protected function defaultMediaModelsForProvider(string $provider): array
    {
        return match (strtolower($provider)) {
            'openai' => ['dall-e-3', 'sora'],
            'gemini' => [
                'gemini-3.1-flash-image-preview',
                'gemini-3-pro-image-preview',
                'gemini-2.5-flash-image',
                'veo-3.1-generate-preview',
                'veo-3.1-fast-generate-preview',
            ],
            'openrouter' => ['black-forest-labs/flux-1.1-pro'],
            default => [],
        };
    }

    protected function resolveVisualConfiguration(array $details): ?AIConfiguration
    {
        $provider = trim((string) ($details['provider'] ?? ''));
        if ($provider !== '') {
            return AIConfiguration::query()
                ->where('provider', $provider)
                ->get()
                ->first(fn (AIConfiguration $config) => is_string($config->api_key) && trim($config->api_key) !== '');
        }

        return AIConfiguration::query()
            ->where('is_active', true)
            ->get()
            ->first(fn (AIConfiguration $config) => is_string($config->api_key) && trim($config->api_key) !== '');
    }

    protected function supportsVisualGeneration(AIConfiguration $config, string $type, ?string $model = null): bool
    {
        $provider = strtolower(trim((string) $config->provider));
        $type = strtolower(trim($type));
        $model = strtolower(trim((string) $model));
        $isCustomCompatible = (bool) $config->is_custom || filled($config->base_url);

        if ($type === 'image') {
            if (in_array($provider, ['openai', 'gemini', 'openrouter'], true)) {
                return match ($provider) {
                    'openai' => $model === '' || preg_match('/(dall-e|gpt-?image)/i', $model) === 1,
                    'gemini' => $model === '' || preg_match('/(imagen|image)/i', $model) === 1,
                    'openrouter' => preg_match('/(flux|kontext|stable|midjourney|midijourney|imagen|canvas|recraft|black-forest|rtist|seedream|gpt-?image|image)/i', $model) === 1,
                    default => false,
                };
            }

            if (!$isCustomCompatible) {
                return false;
            }

            return preg_match('/(nano[\s-]*banana|banana|imagen|flux|kontext|stable|midjourney|midijourney|recraft|canvas|rtist|gpt-?image|seedream|image)/i', $model) === 1;
        }

        if ($type !== 'video') {
            return false;
        }

        if ($provider === 'openai') {
            return $model === '' || str_contains($model, 'sora');
        }

        if ($provider === 'gemini') {
            return $model === '' || preg_match('/(veo|video)/i', $model) === 1;
        }

        if (!$isCustomCompatible) {
            return false;
        }

        return preg_match('/(seedance|veo|sora|kling|runway|pika|luma|hailuo|wan|vidu|pixverse|minimax|cogvideo|video)/i', $model) === 1;
    }

    /**
     * @deprecated kept for backward readability in tests/messages
     */
    protected function supportsVisualGenerationByProvider(string $provider, string $type, ?string $model = null): bool
    {
        $config = new AIConfiguration([
            'provider' => $provider,
            'is_custom' => true,
            'base_url' => 'https://example.test/v1',
        ]);

        return $this->supportsVisualGeneration($config, $type, $model);
    }

    /**
     * @param mixed $result
     * @return array<int,string>
     */
    protected function extractModelsFromResult($result): array
    {
        if (is_array($result) && array_is_list($result)) {
            return array_values(array_filter($result, fn ($model) => is_string($model) && trim($model) !== ''));
        }

        if (is_array($result)) {
            $numericModels = [];
            foreach ($result as $key => $value) {
                if (is_int($key) && is_string($value) && trim($value) !== '') {
                    $numericModels[] = $value;
                }
            }
            if ($numericModels !== []) {
                return $numericModels;
            }

            $models = Arr::wrap($result['content'] ?? $result['models'] ?? []);
            return array_values(array_filter($models, fn ($model) => is_string($model) && trim($model) !== ''));
        }

        return [];
    }

    /**
     * @param array<int,string> $models
     */
    protected function persistCachedModels(AIConfiguration $config, array $models): void
    {
        $sanitized = array_values(array_filter($models, fn ($model) => is_string($model) && trim($model) !== ''));
        $settings = is_array($config->settings) ? $config->settings : [];
        $settings['cached_models'] = $sanitized;
        $settings['models_refreshed_at'] = now()->toIso8601String();
        $config->settings = $settings;
        $config->save();
    }
}
