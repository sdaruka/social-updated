<?php

namespace App\Services\AI;

use App\Models\AIConfiguration;
use App\Services\AI\AIServiceInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class GeminiService implements AIServiceInterface
{
    protected $config;
    protected $baseUrl = 'https://generativelanguage.googleapis.com/v1beta/models/';

    // Constructor now allows optional injection or uses default legacy config for backward compatibility if needed,
    // but the Factory will inject the config model.
    public function __construct(AIConfiguration $config = null)
    {
        $this->config = $config;
    }

    public function generateContent($prompt)
    {
        // Fallback for legacy usage if config object isn't passed (though we aim to move away from this)
        $apiKey = $this->config ? $this->config->api_key : config('services.gemini.key');
        $model = $this->config ? ($this->config->selected_model ?? 'gemini-1.5-flash') : 'gemini-1.5-flash';

        // JSON settings
        $temperature = $this->config ? ($this->config->settings['temperature'] ?? 1) : 1;
        $requestedTokens = $this->config ? ($this->config->settings['maxOutputTokens'] ?? 1000) : 1000;
        // Force minimum 2048 for stability
        $maxOutputTokens = max(2048, $requestedTokens);

        if (!$apiKey) {
            Log::error('Gemini API Key is missing.');
            return [
                'success' => false,
                'error' => 'API configuration missing.',
                'error_code' => 'AI_API_KEY_MISSING',
                'retryable' => false,
            ];
        }

        try {
            $url = $this->baseUrl . $model . ":generateContent?key=" . $apiKey;

            $payload = [
                'contents' => [
                    ['parts' => [['text' => $prompt]]]
                ],
                'system_instruction' => [
                    'parts' => [
                        ['text' => "You are a world-class social media strategist. You only return content in the requested format. You never include introductory text."]
                    ]
                ],
                'generationConfig' => [
                    'temperature' => $temperature,
                    'maxOutputTokens' => $maxOutputTokens,
                ]
            ];

            // Enable Google Search if trending/searching is mentioned
            if (preg_match('/(trending|search|current affairs|today|news)/i', $prompt)) {
                $payload['tools'] = [
                    ['google_search_retrieval' => (object) []]
                ];
            }

            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
            ])->timeout(60)->post($url, $payload);

            if ($response->successful()) {
                $data = $response->json();
                $candidate = $data['candidates'][0] ?? [];
                $text = $candidate['content']['parts'][0]['text'] ?? null;
                $finishReason = $candidate['finishReason'] ?? 'UNKNOWN';

                if ($finishReason !== 'STOP') {
                    Log::warning('Gemini Finish Reason: ' . $finishReason, ['text_partial' => $text]);
                }

                if (!$text) {
                    return ['success' => false, 'error' => 'Safety filters blocked the response.'];
                }

                return [
                    'success' => true,
                    'content' => $text,
                    'model' => $model,
                    'usage' => $this->normalizeUsage($data['usageMetadata'] ?? []),
                ];
            }

            $normalized = $this->normalizeGoogleError($response);
            Log::error('Gemini API Error', [
                'status' => $response->status(),
                'provider' => $this->config?->provider ?? 'gemini',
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
            Log::error('Gemini Service Exception: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Could not connect to Gemini service.',
                'error_code' => 'AI_PROVIDER_EXCEPTION',
                'retryable' => true,
            ];
        }
    }

    public function generateImage(string $prompt, array $options = [])
    {
        $apiKey = $this->config ? $this->config->api_key : config('services.gemini.key');
        $requestedModel = (string) ($options['model'] ?? '');
        $model = $requestedModel !== '' ? $requestedModel : 'gemini-3.1-flash-image-preview';
        $isImagen = str_contains(strtolower($model), 'imagen');

        try {
            if (!$isImagen) {
                $url = $this->baseUrl . $model . ":generateContent?key=" . $apiKey;
                $response = Http::withHeaders([
                    'Content-Type' => 'application/json',
                ])->timeout(90)->post($url, [
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => $prompt],
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'responseModalities' => ['Image'],
                    ],
                ]);

                if ($response->successful()) {
                    $data = $response->json();
                    $parts = $data['candidates'][0]['content']['parts'] ?? [];
                    $base64 = null;

                    foreach ($parts as $part) {
                        $inline = $part['inlineData'] ?? $part['inline_data'] ?? null;
                        if (is_array($inline) && !empty($inline['data'])) {
                            $base64 = $inline['data'];
                            break;
                        }
                    }

                    if (!$base64) {
                        return ['success' => false, 'error' => 'No image data returned from Gemini.'];
                    }

                    return [
                        'success' => true,
                        'url' => "data:image/png;base64,{$base64}"
                    ];
                }

                Log::error('Gemini Image Error: ' . $response->body());
                return ['success' => false, 'error' => 'Gemini Image Error: ' . $response->status()];
            }

            $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:predict?key=" . $apiKey;
            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
            ])->timeout(90)->post($url, [
                'instances' => [
                    ['prompt' => $prompt]
                ],
                'parameters' => [
                    'sampleCount' => 1
                ]
            ]);

            if ($response->successful()) {
                $data = $response->json();
                $base64 = $data['predictions'][0]['bytesBase64Encoded'] ?? null;

                if (!$base64) {
                    return ['success' => false, 'error' => 'No image data returned from Gemini.'];
                }

                return [
                    'success' => true,
                    'url' => "data:image/png;base64,{$base64}"
                ];
            }

            Log::error('Gemini Image Error: ' . $response->body());
            return ['success' => false, 'error' => 'Gemini Image Error: ' . $response->status()];

        } catch (\Exception $e) {
            Log::error('Gemini Image Exception: ' . $e->getMessage());
            return ['success' => false, 'error' => 'Could not connect to Gemini image service.'];
        }
    }

    public function generateVideo(string $prompt, array $options = [])
    {
        $apiKey = $this->config ? $this->config->api_key : config('services.gemini.key');
        $model = (string) ($options['model'] ?? 'veo-3.1-generate-preview');

        if (!$apiKey) {
            return [
                'success' => false,
                'error' => 'API configuration missing.',
                'error_code' => 'AI_API_KEY_MISSING',
                'retryable' => false,
            ];
        }

        try {
            $baseUrl = 'https://generativelanguage.googleapis.com/v1beta';
            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
                'x-goog-api-key' => $apiKey,
            ])->timeout(60)->post("{$baseUrl}/models/{$model}:predictLongRunning", [
                'instances' => [
                    ['prompt' => $prompt],
                ],
            ]);

            if (!$response->successful()) {
                $normalized = $this->normalizeGoogleError($response);
                return [
                    'success' => false,
                    'error' => $normalized['error'],
                    'error_code' => $normalized['error_code'],
                    'retryable' => $normalized['retryable'],
                ];
            }

            $operation = (string) ($response->json('name') ?? '');
            if ($operation === '') {
                return [
                    'success' => false,
                    'error' => 'Video provider did not return an operation id.',
                    'error_code' => 'AI_VIDEO_OPERATION_MISSING',
                    'retryable' => true,
                ];
            }

            return $this->pollVideoOperation($baseUrl, $operation, $apiKey, $model);
        } catch (\Exception $e) {
            Log::error('Gemini Video Service Exception: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Could not connect to Gemini video service.',
                'error_code' => 'AI_PROVIDER_EXCEPTION',
                'retryable' => true,
            ];
        }
    }

    /**
     * @return array<string,mixed>
     */
    private function pollVideoOperation(string $baseUrl, string $operation, string $apiKey, string $model): array
    {
        for ($attempt = 0; $attempt < 18; $attempt++) {
            if ($attempt > 0) {
                sleep(10);
            }

            $status = Http::withHeaders([
                'Content-Type' => 'application/json',
                'x-goog-api-key' => $apiKey,
            ])->timeout(60)->get("{$baseUrl}/{$operation}");

            if (!$status->successful()) {
                $normalized = $this->normalizeGoogleError($status);
                return [
                    'success' => false,
                    'error' => $normalized['error'],
                    'error_code' => $normalized['error_code'],
                    'retryable' => $normalized['retryable'],
                ];
            }

            if (!$status->json('done')) {
                continue;
            }

            if (is_array($status->json('error'))) {
                return [
                    'success' => false,
                    'error' => (string) ($status->json('error.message') ?? 'Gemini video generation failed.'),
                    'error_code' => (string) ($status->json('error.status') ?? 'AI_VIDEO_FAILED'),
                    'retryable' => true,
                ];
            }

            $uri = (string) ($status->json('response.generateVideoResponse.generatedSamples.0.video.uri') ?? '');
            if ($uri === '') {
                return [
                    'success' => false,
                    'error' => 'Video provider did not return a video URI.',
                    'error_code' => 'AI_VIDEO_URI_MISSING',
                    'retryable' => true,
                ];
            }

            $download = Http::withHeaders([
                'x-goog-api-key' => $apiKey,
            ])->timeout(120)->get($uri);

            if (!$download->successful()) {
                $normalized = $this->normalizeGoogleError($download);
                return [
                    'success' => false,
                    'error' => $normalized['error'],
                    'error_code' => $normalized['error_code'],
                    'retryable' => $normalized['retryable'],
                ];
            }

            $path = 'ai/generated-videos/' . Str::uuid() . '.mp4';
            Storage::disk('public')->put($path, $download->body());

            return [
                'success' => true,
                'url' => asset(Storage::url($path)),
                'model' => $model,
                'video_uri' => $uri,
            ];
        }

        return [
            'success' => false,
            'error' => 'Video generation is still in progress. Please retry in a few minutes.',
            'error_code' => 'AI_VIDEO_TIMEOUT',
            'retryable' => true,
        ];
    }

    public function analyzeMedia(string $mediaPath, string $prompt)
    {
        $apiKey = $this->config ? $this->config->api_key : config('services.gemini.key');
        $model = $this->config ? ($this->config->selected_model ?? 'gemini-1.5-flash') : 'gemini-1.5-flash';

        try {
            if (!file_exists($mediaPath)) {
                return ['success' => false, 'error' => 'Media file not found.'];
            }

            $base64 = base64_encode(file_get_contents($mediaPath));
            $mime = mime_content_type($mediaPath);

            $url = $this->baseUrl . $model . ":generateContent?key=" . $apiKey;

            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
            ])->timeout(60)->post($url, [
                        'contents' => [
                            [
                                'parts' => [
                                    ['text' => $prompt],
                                    [
                                        'inline_data' => [
                                            'mime_type' => $mime,
                                            'data' => $base64
                                        ]
                                    ]
                                ]
                            ]
                        ],
                        'generationConfig' => [
                            'temperature' => 1,
                            'maxOutputTokens' => 2048,
                        ]
                    ]);

            if ($response->successful()) {
                $data = $response->json();
                $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;
                return [
                    'success' => true,
                    'content' => $text,
                    'model' => $model,
                    'usage' => $this->normalizeUsage($data['usageMetadata'] ?? []),
                ];
            }

            Log::error('Gemini Vision Error: ' . $response->body());
            return ['success' => false, 'error' => 'Gemini Vision Error: ' . $response->status()];

        } catch (\Exception $e) {
            Log::error('Gemini Vision Service Exception: ' . $e->getMessage());
            return ['success' => false, 'error' => 'Could not connect to Gemini vision service.'];
        }
    }

    public function getModels()
    {
        // Fallback for key
        $apiKey = $this->config ? $this->config->api_key : config('services.gemini.key');

        if (!$apiKey) {
            return [
                'success' => false,
                'error' => 'API key is missing.',
                'error_code' => 'AI_API_KEY_MISSING',
                'retryable' => false,
            ];
        }

        try {
            // Gemini API for models
            $url = "https://generativelanguage.googleapis.com/v1beta/models?key={$apiKey}";
            $response = Http::timeout(10)->get($url);

            if ($response->successful()) {
                $data = $response->json();
                $models = [];
                if (isset($data['models'])) {
                    foreach ($data['models'] as $model) {
                        // Filter for content generation models if possible, but for now just take them all
                        if (isset($model['name'])) {
                            // Strip 'models/' prefix
                            $models[] = str_replace('models/', '', $model['name']);
                        }
                    }
                }
                return $models;
            }
            $normalized = $this->normalizeGoogleError($response);
            return [
                'success' => false,
                'error' => $normalized['error'],
                'error_code' => $normalized['error_code'],
                'retryable' => $normalized['retryable'],
            ];
        } catch (\Exception $e) {
            Log::error('Gemini getModels Error: ' . $e->getMessage());
            return [
                'success' => false,
                'error' => 'Could not connect to Gemini models endpoint.',
                'error_code' => 'AI_MODELS_REQUEST_FAILED',
                'retryable' => true,
            ];
        }
    }

    /**
     * @return array{error:string,error_code:string,retryable:bool}
     */
    private function normalizeGoogleError($response): array
    {
        $status = $response->status();
        $data = $response->json();
        $message = '';
        if (is_string($data['error'] ?? null) && trim((string) $data['error']) !== '') {
            $message = (string) $data['error'];
        } else {
            $message = (string) ($data['error']['message'] ?? '');
        }
        $providerCode = (string) ($data['error']['status'] ?? ($data['error']['code'] ?? ''));
        $errorCode = strtoupper($providerCode !== '' ? $providerCode : ('GEMINI_HTTP_' . $status));
        $retryable = $status >= 500 || in_array($status, [408, 409, 425, 429], true);

        if ($status >= 500) {
            return [
                'error' => 'Provider temporary internal error. Please retry in a moment.',
                'error_code' => 'PROVIDER_INTERNAL_ERROR',
                'retryable' => true,
            ];
        }

        return [
            'error' => $message !== '' ? $message : ('Gemini API Error: ' . $status),
            'error_code' => $errorCode,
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

        $promptTokens = (int) ($usage['promptTokenCount'] ?? $usage['prompt_tokens'] ?? 0);
        $completionTokens = (int) ($usage['candidatesTokenCount'] ?? $usage['completion_tokens'] ?? 0);
        $totalTokens = (int) ($usage['totalTokenCount'] ?? $usage['total_tokens'] ?? ($promptTokens + $completionTokens));

        return array_filter([
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'total_tokens' => $totalTokens,
        ], static fn ($value) => is_int($value) && $value > 0);
    }
}

