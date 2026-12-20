<?php

namespace App\Services;

use App\Models\AIConfiguration;
use App\Services\AI\AIServiceInterface;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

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

                return ['success' => true, 'content' => $text];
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
        // Fallback to imagen-3 if no model specified or text model selected
        $model = str_contains(strtolower($options['model'] ?? ''), 'imagen')
            ? $options['model']
            : 'imagen-3.0-generate-001';

        try {
            // Google AI Image Generation endpoint (Imagen 3)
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

                // Return as data URL for now, or we could save it to disk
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
        return [
            'success' => false,
            'error' => 'Video generation is not yet supported by this provider.',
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
                return ['success' => true, 'content' => $text];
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
}
