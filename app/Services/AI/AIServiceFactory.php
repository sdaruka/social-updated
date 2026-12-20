<?php

namespace App\Services\AI;

use App\Models\AIConfiguration;
use App\Services\AI\GeminiService;
use App\Services\AI\OpenAIService;
use App\Services\AI\OpenRouterService;
use Exception;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Collection;

class AIServiceFactory
{
    public static function create($provider = null)
    {
        $config = $provider
            ? AIConfiguration::where('provider', $provider)->first()
            : AIConfiguration::where('is_active', true)->first();
        
        if (!$config || (!$config->api_key && !$config->is_custom)) {
             throw new Exception("AI provider not configured or missing API key.");
        }

        return self::createFromConfig($config);
    }

    public static function createFromConfig(AIConfiguration $config): AIServiceInterface
    {
        switch ($config->provider) {
            case 'gemini':
                return new GeminiService($config);
            case 'openai':
                return new OpenAIService($config);
            case 'openrouter':
                return new OpenRouterService($config);
            default:
                // Fallback for custom providers that follow OpenAI spec (DeepSeek, etc)
                if ($config->is_custom || !empty($config->base_url)) {
                     return new OpenAIService($config);
                }
                throw new Exception("Unsupported AI provider: {$config->provider}");
        }
    }

    /**
     * @return Collection<int, AIConfiguration>
     */
    public static function activeConfigurations(?string $preferredProvider = null): Collection
    {
        $configs = AIConfiguration::query()
            ->whereNotNull('api_key')
            ->get()
            ->filter(fn (AIConfiguration $c) => is_string($c->api_key) && trim($c->api_key) !== '')
            ->values();

        $priority = [
            'gemini' => 0,
            'openai' => 1,
            'openrouter' => 2,
        ];

        $sorted = $configs->sortBy(function (AIConfiguration $c) use ($priority): array {
            $provider = strtolower((string) $c->provider);
            $updatedAtTs = $c->updated_at instanceof Carbon ? $c->updated_at->getTimestamp() : 0;
            return [
                $c->is_active ? 0 : 1,
                $c->is_custom ? 1 : 0,
                $priority[$provider] ?? 50,
                -$updatedAtTs,
            ];
        })->values();

        if ($preferredProvider === null || $preferredProvider === '') {
            return $sorted;
        }

        $preferred = $sorted->filter(fn (AIConfiguration $c) => $c->provider === $preferredProvider);
        $others = $sorted->reject(fn (AIConfiguration $c) => $c->provider === $preferredProvider);

        return $preferred->concat($others)->values();
    }
}

