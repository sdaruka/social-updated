<?php

namespace App\Services\AI;

class ModelPricingService
{
    /**
     * @param array<string,mixed> $usage
     * @return array{prompt_tokens:int,completion_tokens:int,total_tokens:int,cost:float}
     */
    public function estimateTextCost(
        ?string $model,
        ?string $provider,
        array $usage = [],
        ?string $promptText = null,
        ?string $completionText = null,
    ): array {
        $promptTokens = $this->intOrNull($usage['prompt_tokens'] ?? null);
        $completionTokens = $this->intOrNull($usage['completion_tokens'] ?? null);
        $totalTokens = $this->intOrNull($usage['total_tokens'] ?? null);

        if ($promptTokens === null && $promptText !== null) {
            $promptTokens = $this->estimateTokensFromText($promptText);
        }
        if ($completionTokens === null && $completionText !== null) {
            $completionTokens = $this->estimateTokensFromText($completionText);
        }

        if ($totalTokens === null && $promptTokens !== null && $completionTokens !== null) {
            $totalTokens = $promptTokens + $completionTokens;
        }

        if ($totalTokens !== null && $promptTokens === null && $completionTokens === null) {
            $promptTokens = $totalTokens;
            $completionTokens = 0;
        }

        $promptTokens = max(0, (int) ($promptTokens ?? 0));
        $completionTokens = max(0, (int) ($completionTokens ?? 0));
        $totalTokens = max(0, (int) ($totalTokens ?? ($promptTokens + $completionTokens)));

        $rates = $this->resolveTextRates($model, $provider);
        $cost = (($promptTokens / 1_000_000) * $rates['input_per_million'])
            + (($completionTokens / 1_000_000) * $rates['output_per_million']);

        return [
            'prompt_tokens' => $promptTokens,
            'completion_tokens' => $completionTokens,
            'total_tokens' => $totalTokens,
            'cost' => $this->normalizeAmount($cost),
        ];
    }

    public function estimateVisualCost(string $type, ?string $model = null, ?string $provider = null): float
    {
        $type = strtolower(trim($type));
        $modelKey = $this->normalizeModel($model, $provider);
        $visualConfig = (array) config('ai.pricing.visual', []);
        $modelMap = (array) ($visualConfig['models'] ?? []);
        $modelRule = (array) ($modelMap[$modelKey] ?? []);

        if (isset($modelRule[$type])) {
            return $this->normalizeAmount((float) $modelRule[$type]);
        }

        $fallback = $type === 'video'
            ? (float) ($visualConfig['video_default'] ?? 0.5000)
            : (float) ($visualConfig['image_default'] ?? 0.0400);

        return $this->normalizeAmount($fallback);
    }

    /**
     * Approximate token count from text length (safe billing fallback when provider usage is missing).
     */
    public function estimateTokensFromText(string $text): int
    {
        $chars = mb_strlen($text, 'UTF-8');
        if ($chars <= 0) {
            return 0;
        }

        return max(1, (int) ceil($chars / 4));
    }

    /**
     * @return array{input_per_million:float,output_per_million:float}
     */
    private function resolveTextRates(?string $model, ?string $provider): array
    {
        $pricing = (array) config('ai.pricing', []);
        $defaults = (array) ($pricing['default'] ?? []);
        $defaultInput = (float) ($defaults['input_per_million'] ?? 0.50);
        $defaultOutput = (float) ($defaults['output_per_million'] ?? 1.50);
        $models = (array) ($pricing['models'] ?? []);

        $keys = array_values(array_filter([
            $this->normalizeModel($model, $provider),
            $this->normalizeModel($model, null),
        ]));

        foreach ($keys as $key) {
            if (!isset($models[$key]) || !is_array($models[$key])) {
                continue;
            }

            $row = $models[$key];
            return [
                'input_per_million' => (float) ($row['input_per_million'] ?? $defaultInput),
                'output_per_million' => (float) ($row['output_per_million'] ?? $defaultOutput),
            ];
        }

        return [
            'input_per_million' => $defaultInput,
            'output_per_million' => $defaultOutput,
        ];
    }

    private function normalizeModel(?string $model, ?string $provider): string
    {
        $model = strtolower(trim((string) $model));
        if ($model === '') {
            return '';
        }

        $provider = strtolower(trim((string) $provider));
        if ($provider !== '' && !str_contains($model, '/')) {
            return "{$provider}/{$model}";
        }

        return $model;
    }

    private function normalizeAmount(float $value): float
    {
        $precision = max(2, min(6, (int) config('ai.billing_precision', 4)));
        return round(max(0.0, $value), $precision);
    }

    private function intOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return max(0, (int) $value);
    }
}
