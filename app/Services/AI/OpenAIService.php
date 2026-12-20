<?php

namespace App\Services\AI;

use App\Models\AIConfiguration;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class OpenAIService implements AIServiceInterface
{
    protected $config;
    protected $baseUrl = 'https://api.openai.com/v1/chat/completions';
    protected $apiRoot = 'https://api.openai.com/v1';
    protected bool $isCustomProvider = false;

    public function __construct(AIConfiguration $config)
    {
        $this->config = $config;
        if (!empty($config->base_url)) {
            $this->apiRoot = rtrim($config->base_url, '/');
        }
        $this->baseUrl = $this->apiRoot . '/chat/completions';
        $this->isCustomProvider = (bool) $config->is_custom || !empty($config->base_url);
    }

    public function generateContent(string $prompt)
    {
        try {
            $response = Http::withToken($this->config->api_key)
                ->timeout(60)
                ->post($this->baseUrl, [
                    'model' => $this->config->selected_model ?? 'gpt-4',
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
                    'max_tokens' => $this->config->settings['max_tokens'] ?? 1000,
                ]);

            if ($response->successful()) {
                $data = $response->json();
                $text = $data['choices'][0]['message']['content'] ?? null;

                if (!$text) {
                    return ['success' => false, 'error' => 'No content returned from OpenAI.'];
                }

                return [
                    'success' => true,
                    'content' => $text,
                    'model' => $data['model'] ?? ($this->config->selected_model ?? null),
                    'usage' => $this->normalizeUsage($data['usage'] ?? []),
                ];
            }

            $normalized = $this->normalizeProviderError($response);
            Log::error('OpenAI API Error', [
                'status' => $response->status(),
                'provider' => $this->config->provider,
                'error_code' => $normalized['error_code'],
                'error' => $normalized['error'],
            ]);

            return [
                'success' => false,
                'error' => $normalized['error'],
                'error_code' => $normalized['error_code'],
                'retryable' => $normalized['retryable'],
            ];

        } catch (\Exception $e) {
            Log::error('OpenAI Service Exception: ' . $e->getMessage());
            return ['success' => false, 'error' => 'Could not connect to OpenAI service.'];
        }
    }

    public function generateImage(string $prompt, array $options = [])
    {
        try {
            $url = $this->apiRoot . '/images/generations';

            $requestedModel = $options['model'] ?? 'dall-e-3';
            // Custom providers know their own models — pass through as-is
            $model = $this->isCustomProvider
                ? $requestedModel
                : (str_contains(strtolower($requestedModel), 'dall-e') || str_contains(strtolower($requestedModel), 'gpt-image') ? $requestedModel : 'dall-e-3');

            $response = Http::withToken($this->config->api_key)
                ->timeout(60)
                ->post($url, [
                    'model' => $model,
                    'prompt' => $prompt,
                    'n' => 1,
                    'size' => $options['size'] ?? '1024x1024',
                    'quality' => $this->normalizeImageQuality($options['quality'] ?? null),
                ]);

            if ($response->successful()) {
                $data = $response->json();
                return [
                    'success' => true,
                    'url' => $data['data'][0]['url'] ?? null,
                    'revised_prompt' => $data['data'][0]['revised_prompt'] ?? null,
                ];
            }

            Log::error('OpenAI Image Error: ' . $response->body());
            $errorData = $response->json();
            $errorMessage = $errorData['error']['message'] ?? 'OpenAI API Error';

            if (isset($errorData['error']['code']) && $errorData['error']['code'] === 'billing_hard_limit_reached') {
                $errorMessage = "OpenAI Billing limit reached. Please check your OpenAI account credits.";
            }

            return ['success' => false, 'error' => $errorMessage];

        } catch (\Exception $e) {
            Log::error('OpenAI Image Service Exception: ' . $e->getMessage());
            return ['success' => false, 'error' => 'Could not connect to OpenAI image service.'];
        }
    }

    public function generateVideo(string $prompt, array $options = [])
    {
        try {
            $model = $this->normalizeVideoModel($options['model'] ?? null);
            $seconds = $this->normalizeVideoSeconds($options['seconds'] ?? null);
            $size = $this->normalizeVideoSize($options['size'] ?? null);

            $request = Http::withToken($this->config->api_key)
                ->timeout(120)
                ->asMultipart();

            $referencePath = $options['input_reference'] ?? null;
            if (is_string($referencePath) && $referencePath !== '' && file_exists($referencePath)) {
                $request = $request->attach('input_reference', fopen($referencePath, 'r'), basename($referencePath));
            }

            $response = $request->post($this->apiRoot . '/videos', [
                ['name' => 'model', 'contents' => $model],
                ['name' => 'prompt', 'contents' => $prompt],
                ['name' => 'seconds', 'contents' => $seconds],
                ['name' => 'size', 'contents' => $size],
            ]);

            if (!$response->successful()) {
                $normalized = $this->normalizeProviderError($response);
                return [
                    'success' => false,
                    'error' => $normalized['error'],
                    'error_code' => $normalized['error_code'],
                    'retryable' => $normalized['retryable'],
                ];
            }

            $videoId = (string) ($response->json('id') ?? '');
            if ($videoId === '') {
                return ['success' => false, 'error' => 'Video provider did not return a job id.'];
            }

            return $this->pollVideoUntilComplete($videoId, $model);
        } catch (\Exception $e) {
            Log::error('OpenAI Video Service Exception: ' . $e->getMessage());
            return ['success' => false, 'error' => 'Could not connect to OpenAI video service.'];
        }
    }

    public function analyzeMedia(string $mediaPath, string $prompt)
    {
        try {
            if (!file_exists($mediaPath)) {
                return ['success' => false, 'error' => 'Media file not found.'];
            }

            $base64 = base64_encode(file_get_contents($mediaPath));
            $mime = mime_content_type($mediaPath);

            $response = Http::withToken($this->config->api_key)
                ->timeout(60)
                ->post($this->baseUrl, [
                    'model' => $this->config->selected_model ?? 'gpt-4o',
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
                    'max_tokens' => 1000,
                ]);

            if ($response->successful()) {
                $data = $response->json();
                $text = $data['choices'][0]['message']['content'] ?? null;
                return [
                    'success' => true,
                    'content' => $text,
                    'model' => $data['model'] ?? ($this->config->selected_model ?? null),
                    'usage' => $this->normalizeUsage($data['usage'] ?? []),
                ];
            }

            Log::error('OpenAI Vision Error: ' . $response->body());
            return ['success' => false, 'error' => 'OpenAI Vision Error: ' . $response->status()];

        } catch (\Exception $e) {
            Log::error('OpenAI Vision Service Exception: ' . $e->getMessage());
            return ['success' => false, 'error' => 'Could not connect to OpenAI vision service.'];
        }
    }

    public function getModels()
    {
        if (!$this->config->api_key) {
            return [];
        }

        try {
            $url = $this->apiRoot . '/models';

            $response = Http::withToken($this->config->api_key)
                ->timeout(15)
                ->get($url);

            if ($response->successful()) {
                $data = $response->json();
                $models = [];
                if (isset($data['data'])) {
                    foreach ($data['data'] as $model) {
                        // Filter for chat models if you want, but OpenAI list is huge
                        // For now, let's just return all ids
                        $models[] = $model['id'];
                    }
                }
                // Sort them so gpt-4 is easy to find
                sort($models);
                return $models;
            }

            // If it failed (e.g., 500 error from custom provider)
            // Just return empty array to prevent array map crashes in controller
            return [];

        } catch (\Exception $e) {
            Log::error('OpenAI getModels Error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * @return array{error:string,error_code:string,retryable:bool}
     */
    private function normalizeProviderError($response): array
    {
        $status = $response->status();
        $errorData = $response->json();
        $message = (string) ($errorData['error']['message'] ?? '');
        $type = strtolower((string) ($errorData['error']['type'] ?? ''));
        $code = strtoupper((string) ($errorData['error']['code'] ?? ('OPENAI_HTTP_' . $status)));
        $retryable = $status >= 500 || in_array($status, [408, 409, 425, 429], true);

        // Some OpenAI-compatible providers return transient internal database errors.
        if ($code === 'DATABASE_ERROR' || $type === 'internal_error') {
            return [
                'error' => 'Provider temporary internal error. Please retry in a moment.',
                'error_code' => 'PROVIDER_INTERNAL_ERROR',
                'retryable' => true,
            ];
        }

        return [
            'error' => $message !== '' ? $message : ('OpenAI API Error: ' . $status),
            'error_code' => $code,
            'retryable' => $retryable,
        ];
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
        ], static fn($value) => is_int($value) && $value > 0);
    }

    /**
     * @return array<string,mixed>
     */
    private function pollVideoUntilComplete(string $videoId, string $model): array
    {
        for ($attempt = 0; $attempt < 18; $attempt++) {
            if ($attempt > 0) {
                sleep(10);
            }

            $response = Http::withToken($this->config->api_key)
                ->timeout(60)
                ->get($this->apiRoot . '/videos/' . $videoId);

            if (!$response->successful()) {
                $normalized = $this->normalizeProviderError($response);
                return [
                    'success' => false,
                    'error' => $normalized['error'],
                    'error_code' => $normalized['error_code'],
                    'retryable' => $normalized['retryable'],
                ];
            }

            $status = strtolower((string) ($response->json('status') ?? ''));
            if ($status === 'completed') {
                return $this->downloadVideo($videoId, (string) ($response->json('model') ?? $model));
            }

            if ($status === 'failed') {
                return [
                    'success' => false,
                    'error' => (string) ($response->json('error.message') ?? 'OpenAI video generation failed.'),
                ];
            }
        }

        return [
            'success' => false,
            'error' => 'Video generation is still in progress. Please retry in a few minutes.',
            'error_code' => 'AI_VIDEO_TIMEOUT',
            'retryable' => true,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    private function downloadVideo(string $videoId, string $model): array
    {
        $response = Http::withToken($this->config->api_key)
            ->timeout(120)
            ->get($this->apiRoot . '/videos/' . $videoId . '/content');

        if (!$response->successful()) {
            $normalized = $this->normalizeProviderError($response);
            return [
                'success' => false,
                'error' => $normalized['error'],
                'error_code' => $normalized['error_code'],
                'retryable' => $normalized['retryable'],
            ];
        }

        $path = 'ai/generated-videos/' . Str::uuid() . '.mp4';
        Storage::disk('public')->put($path, $response->body());

        return [
            'success' => true,
            'url' => asset(Storage::url($path)),
            'model' => $model,
            'video_id' => $videoId,
        ];
    }

    private function normalizeVideoModel(?string $model): string
    {
        if ($this->isCustomProvider && $model !== null && trim($model) !== '') {
            return $model;
        }
        $value = strtolower(trim((string) $model));
        return in_array($value, ['sora-2', 'sora-2-pro', 'sora'], true) ? $value : 'sora-2';
    }

    private function normalizeVideoSeconds(mixed $seconds): string
    {
        $value = (string) $seconds;
        return in_array($value, ['4', '8', '12'], true) ? $value : '4';
    }

    private function normalizeVideoSize(mixed $size): string
    {
        $value = strtolower(trim((string) $size));
        return in_array($value, ['720x1280', '1280x720', '1024x1792', '1792x1024'], true)
            ? $value
            : '720x1280';
    }

    private function normalizeImageQuality(?string $quality): string
    {
        $value = strtolower(trim((string) $quality));
        return in_array($value, ['low', 'medium', 'high', 'auto'], true) ? $value : 'auto';
    }
}
