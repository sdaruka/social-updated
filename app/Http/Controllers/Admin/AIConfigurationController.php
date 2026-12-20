<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AI\ResilientAIService;
use App\Models\AIConfiguration;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class AIConfigurationController extends Controller
{
    public function __construct(
        private readonly ResilientAIService $ai
    ) {
    }

    public function index()
    {
        // Default Providers
        $defaultProviders = ['gemini', 'openai', 'openrouter'];
        $configurations = [];
        $availableModels = [];

        // 1. Load Defaults
        foreach ($defaultProviders as $key) {
            $config = AIConfiguration::firstOrNew(['provider' => $key]);
            if (!$config->display_name) {
                $config->display_name = match ($key) {
                    'gemini' => 'Google Gemini',
                    'openai' => 'OpenAI',
                    'openrouter' => 'OpenRouter',
                };
            }
            $configurations[$key] = $config;
        }

        // 2. Load Custom Providers
        $customConfigs = AIConfiguration::where('is_custom', true)->get();
        foreach ($customConfigs as $custom) {
            $configurations[$custom->provider] = $custom;
        }

        // 3. Process Models for ALL
        // Keep index fast and deterministic: do not do live provider calls on page load.
        // Manual "Refresh" and "Test" actions perform connectivity checks explicitly.
        foreach ($configurations as $key => $config) {
            $models = $this->cachedModels($config);
            // Defaults (fallback)
            if ($models === [] && $key === 'gemini')
                $models = ['gemini-1.5-flash', 'gemini-1.5-pro'];
            if ($models === [] && $key === 'openai')
                $models = ['gpt-4o', 'gpt-4-turbo', 'gpt-3.5-turbo'];
            if ($models === [] && $key === 'openrouter')
                $models = ['anthropic/claude-3-opus'];
            $selected = is_string($config->selected_model) ? trim($config->selected_model) : '';
            if ($selected !== '' && !in_array($selected, $models, true)) {
                array_unshift($models, $selected);
            }
            $availableModels[$key] = $models;
        }

        if (request()->wantsJson() || request()->is('api/*')) {
            $sanitizedConfigs = [];
            foreach ($configurations as $provider => $config) {
                $sanitizedConfigs[$provider] = $this->serializeConfiguration($config);
            }

            return response()->json([
                'success' => true,
                'configurations' => $sanitizedConfigs,
                'availableModels' => $availableModels
            ]);
        }

        abort(404);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'provider' => 'required|string',
            'api_key' => 'nullable|string',
            'base_url' => 'nullable|url',
            'display_name' => 'nullable|string',
            'selected_model' => 'nullable|string',
            'is_active' => 'nullable',
            'is_custom' => 'nullable|boolean'
        ]);

        $config = AIConfiguration::firstOrNew(['provider' => $validated['provider']]);

        if ($request->filled('display_name')) {
            $config->display_name = $validated['display_name'];
        }
        if ($request->filled('base_url')) {
            $config->base_url = $validated['base_url'];
        }
        if ($request->has('is_custom')) {
            $config->is_custom = $request->boolean('is_custom');
        }

        // Only update API key if provided and not a masked placeholder
        if (!empty($validated['api_key']) && !$this->isMaskedApiKeyInput($validated['api_key'])) {
            $config->api_key = $validated['api_key'];
        }

        $config->selected_model = $validated['selected_model'] ?? $config->selected_model;

        // Preserve activation state unless save explicitly includes it.
        if ($request->has('is_active')) {
            $shouldBeActive = $request->boolean('is_active');

            if ($shouldBeActive) {
                AIConfiguration::query()->where('id', '!=', $config->id)->update(['is_active' => false]);
                $config->is_active = true;
            } else {
                $config->is_active = false;
            }
        } elseif (!$config->exists) {
            $config->is_active = false;
        }

        $config->save();

        if ($request->wantsJson() || $request->is('api/*')) {
            return response()->json(['success' => true, 'message' => ucfirst($validated['provider']) . ' settings updated.']);
        }

        abort(404);
    }
    public function toggleStatus(Request $request)
    {
        $validated = $request->validate([
            'provider' => 'required|string',
            'is_active' => 'required|boolean'
        ]);

        $config = AIConfiguration::firstOrNew(['provider' => $validated['provider']]);

        if ($validated['is_active']) {
            // Activate this one, deactivate others
            AIConfiguration::query()->where('id', '!=', $config->id)->update(['is_active' => false]);
            $config->is_active = true;
        } else {
            $config->is_active = false;
        }

        $config->save();

        return response()->json(['success' => true, 'is_active' => $config->is_active]);
    }

    public function fetchModels(Request $request)
    {
        $validated = $request->validate([
            'provider' => 'required|string',
            'api_key' => 'nullable|string',
            'base_url' => 'nullable|url'
        ]);

        $provider = $validated['provider'];

        // Use provided key or fallback to stored key
        $config = AIConfiguration::firstOrNew(['provider' => $provider]);

        if (isset($validated['base_url']) && !empty($validated['base_url'])) {
            $config->base_url = $validated['base_url'];
        }

        // Don't save the key here, just use it for the request if provided
        // But we need to be careful not to expose the stored key if we manipulate the config object too much
        $apiKey = $validated['api_key'] ?? null;
        $isMaskedOrEmpty = empty($apiKey) || $this->isMaskedApiKeyInput($apiKey);

        if ($isMaskedOrEmpty) {
            $apiKey = $config->api_key;
        } else {
            $config->api_key = $apiKey;
        }

        if (empty($apiKey)) {
            return response()->json(['success' => false, 'error' => 'API Key required']);
        }

        try {
            $result = $this->ai->testConnectivity($config, [
                'method' => 'getModels',
                'disable_failover' => true,
            ]);
            $models = $this->extractModelsFromResult($result);
            if ($models === []) {
                $selected = is_string($config->selected_model) ? trim($config->selected_model) : '';
                if ($selected !== '') {
                    $this->persistCachedModels($config, [$selected]);
                    return response()->json([
                        'success' => true,
                        'models' => [$selected],
                        'warning' => $result['error'] ?? 'Provider did not return model list. Showing selected model only.',
                    ], 200);
                }

                return response()->json([
                    'success' => false,
                    'error' => $result['error'] ?? 'Unable to fetch models from provider.',
                    'error_code' => $result['error_code'] ?? 'AI_MODEL_FETCH_FAILED',
                    'provider' => $provider,
                    'retryable' => (bool) ($result['retryable'] ?? true),
                ], 200);
            }

            $this->persistCachedModels($config, $models);
            return response()->json(['success' => true, 'models' => $models]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
                'error_code' => 'AI_MODEL_FETCH_EXCEPTION',
                'provider' => $provider,
                'retryable' => true,
            ], 200);
        }
    }
    public function testConnection(Request $request)
    {
        $validated = $request->validate([
            'provider' => 'required|string',
            'api_key' => 'nullable|string',
            'base_url' => 'nullable|url'
        ]);

        $provider = $validated['provider'];
        $config = AIConfiguration::firstOrNew(['provider' => $provider]);

        if (isset($validated['base_url']) && !empty($validated['base_url'])) {
            $config->base_url = $validated['base_url'];
        }

        $apiKey = $validated['api_key'] ?? null;
        if (empty($apiKey) || $this->isMaskedApiKeyInput($apiKey)) {
            $apiKey = $config->api_key;
        } else {
            $config->api_key = $apiKey;
        }

        if (!$apiKey) {
            return response()->json(['success' => false, 'error' => 'API Key required']);
        }

        try {
            $result = $this->ai->testConnectivityProbe($config, [
                'disable_failover' => true,
                'prompt' => 'Reply with OK.',
            ]);

            if ($result['success'] ?? false) {
                return response()->json([
                    'success' => true,
                    'data' => [
                        'provider' => $provider,
                        'message' => "Connection to {$provider} successful.",
                    ],
                ]);
            }

            if (($result['error_code'] ?? null) === 'PROVIDER_INTERNAL_ERROR') {
                $modelCheck = $this->ai->testConnectivity($config, [
                    'method' => 'getModels',
                    'disable_failover' => true,
                ]);
                $models = $this->extractModelsFromResult($modelCheck);

                if ($models !== []) {
                    return response()->json([
                        'success' => true,
                        'data' => [
                            'provider' => $provider,
                            'message' => "Connection to {$provider} is valid. Provider generation endpoint is temporarily unstable.",
                        ],
                    ]);
                }
            }

            return response()->json([
                'success' => false,
                'error' => $result['error'] ?? 'Connection test failed',
                'error_code' => $result['error_code'] ?? 'AI_PROVIDER_TEST_FAILED',
                'provider' => $provider,
                'retryable' => (bool) ($result['retryable'] ?? true),
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => 'Connection failed: ' . $e->getMessage(),
                'error_code' => 'AI_PROVIDER_TEST_EXCEPTION',
                'provider' => $provider,
                'retryable' => true,
            ], 200);
        }
    }

    public function destroy($provider)
    {
        $config = AIConfiguration::where('provider', $provider)->first();

        if (!$config) {
            return response()->json(['success' => false, 'error' => 'Provider not found'], 404);
        }

        if (!$config->is_custom) {
            return response()->json(['success' => false, 'error' => 'Cannot delete default providers'], 403);
        }

        $config->delete();

        return response()->json(['success' => true, 'message' => 'Provider removed successfully']);
    }

    private function serializeConfiguration(AIConfiguration $config): array
    {
        return [
            'id' => $config->id,
            'provider' => $config->provider,
            'display_name' => $config->display_name,
            'base_url' => $config->base_url,
            'selected_model' => $config->selected_model,
            'is_active' => (bool) $config->is_active,
            'is_custom' => (bool) $config->is_custom,
            'settings' => $config->settings,
            'api_key' => $this->maskApiKey($config->api_key),
            'has_api_key' => !empty($config->api_key),
            'updated_at' => $config->updated_at,
            'created_at' => $config->created_at,
        ];
    }

    private function maskApiKey(?string $key): ?string
    {
        if (!is_string($key) || $key === '') {
            return null;
        }
        $len = strlen($key);
        if ($len <= 8) {
            return str_repeat('*', $len);
        }
        return substr($key, 0, 4) . str_repeat('*', max(4, $len - 8)) . substr($key, -4);
    }

    private function isMaskedApiKeyInput(?string $value): bool
    {
        if (!is_string($value)) {
            return false;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return false;
        }

        if ($trimmed === '********') {
            return true;
        }

        return str_contains($trimmed, '*');
    }

    /**
     * @param mixed $result
     * @return array<int,mixed>
     */
    private function extractModelsFromResult($result): array
    {
        if (is_array($result) && array_is_list($result)) {
            return $result;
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
            return array_values(array_filter($models, fn($m) => is_string($m) && trim($m) !== ''));
        }

        return [];
    }

    /**
     * @return array<int,string>
     */
    private function cachedModels(AIConfiguration $config): array
    {
        $cached = Arr::wrap(data_get($config->settings, 'cached_models', []));
        return array_values(array_filter($cached, fn ($m) => is_string($m) && trim($m) !== ''));
    }

    /**
     * @param array<int,mixed> $models
     */
    private function persistCachedModels(AIConfiguration $config, array $models): void
    {
        if (!$config->exists) {
            return;
        }

        $sanitized = array_values(array_filter($models, fn ($m) => is_string($m) && trim($m) !== ''));
        $settings = is_array($config->settings) ? $config->settings : [];
        $settings['cached_models'] = $sanitized;

        $config->settings = $settings;
        $config->save();
    }
}
