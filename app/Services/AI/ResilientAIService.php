<?php

namespace App\Services\AI;

use App\Models\AIConfiguration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ResilientAIService
{
    /**
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    public function generateContent(string $prompt, array $options = []): array
    {
        return $this->execute('generateContent', [$prompt], $options);
    }

    /**
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    public function analyzeMedia(string $mediaPath, string $prompt, array $options = []): array
    {
        return $this->execute('analyzeMedia', [$mediaPath, $prompt], $options);
    }

    /**
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    public function generateImage(string $prompt, array $payload = [], array $options = []): array
    {
        return $this->execute('generateImage', [$prompt, $payload], $options);
    }

    /**
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    public function generateVideo(string $prompt, array $payload = [], array $options = []): array
    {
        return $this->execute('generateVideo', [$prompt, $payload], $options);
    }

    /**
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    public function testConnectivity(AIConfiguration $config, array $options = []): array
    {
        $method = (string) ($options['method'] ?? 'getModels');
        $args = (array) ($options['args'] ?? []);

        return $this->executeForChain(
            configs: collect([$config]),
            method: $method,
            args: $args,
            options: array_merge([
                'disable_failover' => true,
                'record_failures' => false,
                'ignore_circuit' => true,
                'max_attempts' => 1,
            ], $options)
        );
    }

    /**
     * Use a minimal content probe to validate provider connectivity without relying on /models.
     *
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    public function testConnectivityProbe(AIConfiguration $config, array $options = []): array
    {
        $prompt = (string) ($options['prompt'] ?? 'Reply with OK.');

        return $this->executeForChain(
            configs: collect([$config]),
            method: 'generateContent',
            args: [$prompt],
            options: array_merge([
                'disable_failover' => true,
                'record_failures' => false,
                'ignore_circuit' => true,
                'max_attempts' => 1,
            ], $options)
        );
    }

    /**
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    private function execute(string $method, array $args, array $options = []): array
    {
        $preferredProvider = $options['provider'] ?? null;
        $chain = AIServiceFactory::activeConfigurations(
            is_string($preferredProvider) ? $preferredProvider : null
        );

        if (in_array($method, ['generateImage', 'generateVideo'], true)) {
            $visualType = $method === 'generateImage' ? 'image' : 'video';
            $chain = $chain->filter(fn(AIConfiguration $c) => $this->isVisualCapable($c, $visualType));
        }

        if ($chain->isEmpty()) {
            $label = match ($method) {
                'generateImage' => 'image',
                'generateVideo' => 'video',
                default => 'AI',
            };
            return $this->failed("No active {$label}-capable provider configured.", null, 'NO_ACTIVE_PROVIDER');
        }

        return $this->executeForChain($chain, $method, $args, $options);
    }

    /**
     * Check whether a configuration is potentially capable of visual generation.
     */
    private function isVisualCapable(AIConfiguration $config, string $type): bool
    {
        $provider = strtolower(trim((string) $config->provider));

        // Known first-party providers with visual APIs
        if (in_array($provider, ['openai', 'gemini', 'openrouter'], true)) {
            return true;
        }

        // For custom / third-party providers, check whether any saved model
        // looks like it could handle images or videos.
        $models = array_merge(
            (array) data_get($config->settings, 'cached_models', []),
            array_filter([$config->selected_model]),
        );

        $imagePattern = '/(dall-e|gpt-?image|flux|kontext|stable|midjourney|midijourney|imagen|canvas|recraft|black-forest|rtist|seedream|nano[\s-]*banana|banana|image|generate)/i';
        $videoPattern = '/(seedance|sora|vidu|veo|kling|luma|runway|pika|hailuo|minimax|cogvideo|wan|mochi|video)/i';
        $pattern = $type === 'image' ? $imagePattern : $videoPattern;

        foreach ($models as $model) {
            if (is_string($model) && preg_match($pattern, $model)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param \Illuminate\Support\Collection<int,AIConfiguration> $configs
     * @param array<int,mixed> $args
     * @param array<string,mixed> $options
     * @return array<string,mixed>
     */
    private function executeForChain($configs, string $method, array $args, array $options): array
    {
        $maxAttempts = max(1, (int) ($options['max_attempts'] ?? config('ai.resilience.max_attempts_per_provider', 2)));
        $allowFailover = !($options['disable_failover'] ?? false);
        $recordFailures = (bool) ($options['record_failures'] ?? true);
        $ignoreCircuit = (bool) ($options['ignore_circuit'] ?? false);
        $lastError = 'Unknown AI error';
        $lastCode = 'AI_UNKNOWN';
        $tried = [];

        foreach ($configs as $config) {
            if (!$ignoreCircuit && $this->isCircuitOpen($config->provider)) {
                continue;
            }

            $tried[] = $config->provider;
            $service = AIServiceFactory::createFromConfig($config);

            for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
                try {
                    $result = $service->{$method}(...$args);

                    if ($this->isSuccessResult($method, $result)) {
                        $this->registerSuccess($config->provider);
                        $result['provider'] = $config->provider;
                        return $result;
                    }

                    $lastError = $this->extractErrorMessage($result, $method);
                    $lastCode = $this->extractErrorCode($result, $method);
                } catch (\Throwable $e) {
                    $lastError = $e->getMessage();
                    $lastCode = 'AI_PROVIDER_EXCEPTION';
                }
            }

            if ($recordFailures) {
                $this->registerFailure($config->provider, $lastError);
            }
            if (!$allowFailover) {
                break;
            }
        }

        return $this->failed($lastError, $tried !== [] ? end($tried) : null, $lastCode);
    }

    /**
     * @param mixed $result
     */
    private function isSuccessResult(string $method, $result): bool
    {
        if ($method === 'getModels') {
            if (!is_array($result)) {
                return false;
            }

            if (array_is_list($result)) {
                return count($result) > 0;
            }

            $models = $result['models'] ?? $result['content'] ?? null;
            return is_array($models) && array_is_list($models) && count($models) > 0;
        }
        return is_array($result) && (($result['success'] ?? false) === true);
    }

    /**
     * @param mixed $result
     */
    private function extractErrorMessage($result, string $method): string
    {
        if (is_array($result)) {
            $error = $result['error'] ?? $result['message'] ?? null;
            if (is_string($error) && trim($error) !== '') {
                return $error;
            }

            if ($method === 'getModels') {
                return 'Provider returned no models. Check API key, endpoint, and model-list permissions.';
            }
        }

        return 'AI provider returned unsuccessful response';
    }

    /**
     * @param mixed $result
     */
    private function extractErrorCode($result, string $method): string
    {
        if (is_array($result) && is_string($result['error_code'] ?? null) && trim($result['error_code']) !== '') {
            return (string) $result['error_code'];
        }

        if ($method === 'getModels') {
            return 'AI_MODELS_EMPTY';
        }

        return 'AI_PROVIDER_RESPONSE_FAILED';
    }

    private function isCircuitOpen(string $provider): bool
    {
        $state = Cache::get($this->circuitKey($provider));
        if (!is_array($state)) {
            return false;
        }

        $openUntil = isset($state['open_until']) ? (int) $state['open_until'] : 0;
        return $openUntil > now()->timestamp;
    }

    private function registerSuccess(string $provider): void
    {
        Cache::forget($this->circuitKey($provider));
    }

    private function registerFailure(string $provider, string $error): void
    {
        $key = $this->circuitKey($provider);
        $state = Cache::get($key, ['failures' => 0]);
        $failures = ((int) ($state['failures'] ?? 0)) + 1;
        $threshold = max(1, (int) config('ai.resilience.circuit_breaker_failures', 3));
        $cooldown = max(10, (int) config('ai.resilience.circuit_breaker_cooldown_seconds', 120));

        $newState = [
            'failures' => $failures,
            'last_error' => $error,
            'last_failure_at' => now()->toIso8601String(),
            'open_until' => $failures >= $threshold ? now()->addSeconds($cooldown)->timestamp : 0,
        ];
        Cache::put($key, $newState, now()->addSeconds($cooldown + 60));

        Log::warning('AI provider failure registered', [
            'provider' => $provider,
            'failures' => $failures,
            'open_until' => $newState['open_until'],
            'error' => $error,
        ]);
    }

    /**
     * @return array<string,mixed>
     */
    private function failed(string $error, ?string $provider, string $code): array
    {
        return [
            'success' => false,
            'error' => $error,
            'provider' => $provider,
            'error_code' => $code,
            'retryable' => true,
        ];
    }

    private function circuitKey(string $provider): string
    {
        return 'ai:circuit:' . strtolower(trim($provider));
    }
}
