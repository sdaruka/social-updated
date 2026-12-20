<?php

namespace App\Services\AI;

use App\Models\AIConfiguration;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OpenRouterService implements AIServiceInterface
{
    protected $config;
    // OpenRouter uses the same API structure as OpenAI mostly
    protected $baseUrl = 'https://openrouter.ai/api/v1/chat/completions';

    public function __construct(AIConfiguration $config)
    {
        $this->config = $config;
    }

    public function generateContent(string $prompt, $retry = false, int $fallbackIndex = 0)
    {
        $key = $this->config->api_key;
        // Log::info('OpenRouter Key Present: ' . ($key ? 'Yes' : 'No') . ' Length: ' . strlen($key));

        if ($key === '********') {
            return ['success' => false, 'error' => 'API Key is invalid (masked value saved). Please re-enter your key in settings.'];
        }

        $model = $retry
            ? ($this->fallbackModels($this->config->selected_model)[$fallbackIndex] ?? null)
            : $this->config->selected_model;

        if (!is_string($model) || trim($model) === '') {
            return ['success' => false, 'error' => 'No valid OpenRouter fallback model configured.'];
        }

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $key,
                'HTTP-Referer' => config('app.url'),
                'X-Title' => config('app.name'),
            ])->timeout(60)
                ->post($this->baseUrl, [
                    'model' => $model,
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => "You are a world-class social media strategist. You only return content in the requested format.",
                        ],
                        [
                            'role' => 'user',
                            'content' => $prompt,
                        ],
                    ],
                    'temperature' => $this->config->settings['temperature'] ?? 1.0,
                    // 'max_tokens' => $this->config->settings['max_tokens'] ?? 1000, // Some free models error on this
                ]);

            if ($response->successful()) {
                $data = $response->json();
                $text = $data['choices'][0]['message']['content'] ?? null;

                if (!$text) {
                    return ['success' => false, 'error' => 'No content returned from OpenRouter.'];
                }

                return [
                    'success' => true,
                    'content' => $text,
                    'model' => $data['model'] ?? $model,
                    'usage' => $this->normalizeUsage($data['usage'] ?? []),
                ];
            }

            $errorData = $response->json();
            $errorMessage = (string) ($errorData['error']['message'] ?? '');
            $status = $response->status();
            $noEndpointForModel = $status === 404 && str_contains(strtolower($errorMessage), 'no endpoints found');

            // Fallback Logic
            if (in_array($status, [429, 402], true) || $noEndpointForModel) {
                $nextIndex = $retry ? ($fallbackIndex + 1) : 0;
                $fallbacks = $this->fallbackModels($this->config->selected_model);
                if (isset($fallbacks[$nextIndex])) {
                    Log::warning("OpenRouter fallback triggered ({$status}) on {$model}. Switching model.", [
                        'from_model' => $model,
                        'to_model' => $fallbacks[$nextIndex],
                    ]);
                    return $this->generateContent($prompt, true, $nextIndex);
                }
            }

            Log::error('OpenRouter API Error: ' . $response->body());
            return ['success' => false, 'error' => 'OpenRouter API Error: ' . $status];

        } catch (\Exception $e) {
            $nextIndex = $retry ? ($fallbackIndex + 1) : 0;
            $fallbacks = $this->fallbackModels($this->config->selected_model);
            if (isset($fallbacks[$nextIndex])) {
                Log::warning("OpenRouter Exception. Retrying with fallback model. Error: " . $e->getMessage(), [
                    'to_model' => $fallbacks[$nextIndex],
                ]);
                return $this->generateContent($prompt, true, $nextIndex);
            }

            Log::error('OpenRouter Service Exception: ' . $e->getMessage());
            return ['success' => false, 'error' => 'Could not connect to OpenRouter service.'];
        }
    }

    /**
     * @return array<int,string>
     */
    private function fallbackModels(?string $selectedModel): array
    {
        $candidates = [
            'google/gemini-2.0-flash-001',
            'meta-llama/llama-3.3-70b-instruct:free',
            'openrouter/auto',
        ];

        $selected = is_string($selectedModel) ? trim($selectedModel) : '';
        if ($selected === '') {
            return $candidates;
        }

        return array_values(array_filter($candidates, fn (string $m) => $m !== $selected));
    }

    public function generateImage(string $prompt, array $options = [])
    {
        $key = $this->config->api_key;
        $model = $options['model'] ?? 'google/imagen-3.0-generate-001';

        try {
            $imageEndpoint = 'https://openrouter.ai/api/v1/images/generations';

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $key,
                'HTTP-Referer' => config('app.url'),
                'X-Title' => config('app.name'),
            ])->timeout(90)
                ->post($imageEndpoint, [
                    'model' => $model,
                    'prompt' => $prompt,
                    'n' => 1,
                    'size' => $options['size'] ?? '1024x1024',
                ]);

            if ($response->successful()) {
                $data = $response->json();
                $url = $data['data'][0]['url'] ?? null;
                $base64 = $data['data'][0]['b64_json'] ?? null;

                if ($url) {
                    return ['success' => true, 'url' => $url];
                }

                if ($base64) {
                    return ['success' => true, 'url' => "data:image/png;base64,{$base64}"];
                }

                return ['success' => false, 'error' => 'No image URL returned from provider.'];
            }

            $errorMessage = (string) ($response->json('error.message') ?? $response->body());
            $errorLower = strtolower($errorMessage);
            $shouldFallback = $response->status() === 404
                || str_contains($errorLower, 'unknown request url')
                || str_contains($errorLower, 'invalid model')
                || str_contains($errorLower, 'not a valid model');

            if ($shouldFallback) {
                $fallback = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $key,
                    'HTTP-Referer' => config('app.url'),
                    'X-Title' => config('app.name'),
                ])->timeout(90)
                    ->post($this->baseUrl, [
                        'model' => $model,
                        'messages' => [
                            [
                                'role' => 'user',
                                'content' => $prompt,
                            ],
                        ],
                    ]);

                if ($fallback->successful()) {
                    $data = $fallback->json();
                    $content = $data['choices'][0]['message']['content'] ?? null;

                    if (preg_match('/\((https?:\/\/[^\)]+)\)/', (string) $content, $matches)) {
                        return ['success' => true, 'url' => $matches[1]];
                    }

                    if (filter_var($content, FILTER_VALIDATE_URL)) {
                        return ['success' => true, 'url' => $content];
                    }
                }
            }

            Log::error('OpenRouter Image Error: ' . $response->body());
            $sanitized = $this->sanitizeErrorMessage($errorMessage, $response->status());
            return ['success' => false, 'error' => $sanitized];

        } catch (\Exception $e) {
            Log::error('OpenRouter Image Service Exception: ' . $e->getMessage());
            return ['success' => false, 'error' => 'Could not connect to OpenRouter image service.'];
        }
    }

    public function generateVideo(string $prompt, array $options = [])
    {
        return [
            'success' => false,
            'error' => 'Video generation is not yet supported by this provider.',
        ];
    }

    public function analyzeMedia(string $mediaPath, string $prompt)
    {
        $key = $this->config->api_key;
        $model = $this->config->selected_model;

        try {
            if (!file_exists($mediaPath)) {
                return ['success' => false, 'error' => 'Media file not found.'];
            }

            $base64 = base64_encode(file_get_contents($mediaPath));
            $mime = mime_content_type($mediaPath);

            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $key,
                'HTTP-Referer' => config('app.url'),
                'X-Title' => config('app.name'),
            ])->timeout(60)
                ->post($this->baseUrl, [
                    'model' => $model,
                    'messages' => [
                        [
                            'role' => 'user',
                            'content' => [
                                ['type' => 'text', 'text' => $prompt],
                                [
                                    'type' => 'image_url',
                                    'image_url' => [
                                        'url' => "data:{$mime};base64,{$base64}",
                                    ],
                                ],
                            ],
                        ],
                    ],
                ]);

            if ($response->successful()) {
                $data = $response->json();
                $text = $data['choices'][0]['message']['content'] ?? null;
                return [
                    'success' => true,
                    'content' => $text,
                    'model' => $data['model'] ?? $model,
                    'usage' => $this->normalizeUsage($data['usage'] ?? []),
                ];
            }

            Log::error('OpenRouter Vision Error: ' . $response->body());
            return ['success' => false, 'error' => 'OpenRouter Vision Error: ' . $response->status()];

        } catch (\Exception $e) {
            Log::error('OpenRouter Vision Service Exception: ' . $e->getMessage());
            return ['success' => false, 'error' => 'Could not connect to OpenRouter vision service.'];
        }
    }

    public function getModels()
    {
        if (!$this->config->api_key) {
            return [];
        }

        try {
            $response = Http::timeout(15)->get('https://openrouter.ai/api/v1/models');

            if ($response->successful()) {
                $data = $response->json();
                $models = [];
                if (isset($data['data'])) {
                    foreach ($data['data'] as $model) {
                        $models[] = $model['id'];
                    }
                }
                sort($models);
                return $models;
            }
            return [];
        } catch (\Exception $e) {
            Log::error('OpenRouter getModels Error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * @param mixed $usage
     * @return array<string,int|float>
     */
    private function normalizeUsage($usage): array
    {
        if (!is_array($usage)) {
            return [];
        }

        $promptTokens = (int) ($usage['prompt_tokens'] ?? $usage['input_tokens'] ?? 0);
        $completionTokens = (int) ($usage['completion_tokens'] ?? $usage['output_tokens'] ?? 0);
        $totalTokens = (int) ($usage['total_tokens'] ?? ($promptTokens + $completionTokens));

        return array_filter([
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'total_tokens' => $totalTokens,
        ], static fn ($value) => is_int($value) && $value > 0);
    }

    private function sanitizeErrorMessage(string $message, int $status): string
    {
        $trimmed = trim($message);
        if ($trimmed === '') {
            return 'OpenRouter Image Error: ' . $status;
        }

        if (stripos($trimmed, '<!doctype') !== false || stripos($trimmed, '<html') !== false) {
            return 'OpenRouter returned an HTML error page. Please check the model and API key.';
        }

        return $trimmed;
    }
}
