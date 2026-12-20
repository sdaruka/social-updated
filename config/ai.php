<?php

return [
    // Decimal precision for AI billing math (usage/wallet/cost comparisons)
    'billing_precision' => (int) env('AI_BILLING_PRECISION', 4),
    // Reference pricing table for provider/model-level cost estimation.
    // Rates are in USD per 1M tokens (input/output) unless noted otherwise.
    'pricing' => [
        'default' => [
            'input_per_million' => (float) env('AI_DEFAULT_INPUT_PER_MILLION', 0.50),
            'output_per_million' => (float) env('AI_DEFAULT_OUTPUT_PER_MILLION', 1.50),
        ],
        'models' => [
            // OpenAI
            'gpt-4.1-mini' => ['input_per_million' => 0.40, 'output_per_million' => 1.60],
            'gpt-4o-mini' => ['input_per_million' => 0.15, 'output_per_million' => 0.60],
            'gpt-4.1' => ['input_per_million' => 2.00, 'output_per_million' => 8.00],
            // Gemini
            'gemini-2.5-flash' => ['input_per_million' => 0.30, 'output_per_million' => 1.20],
            'gemini-2.0-flash-001' => ['input_per_million' => 0.15, 'output_per_million' => 0.60],
            // OpenRouter (provider-prefixed IDs)
            'google/gemini-2.0-flash-001' => ['input_per_million' => 0.15, 'output_per_million' => 0.60],
            'google/gemini-2.5-flash' => ['input_per_million' => 0.30, 'output_per_million' => 1.20],
            'deepseek/deepseek-r1-0528:free' => ['input_per_million' => 0.00, 'output_per_million' => 0.00],
            'qwen/qwen3-next-80b-a3b-instruct:free' => ['input_per_million' => 0.00, 'output_per_million' => 0.00],
        ],
        // Visual generation flat-cost fallback per generated asset.
        'visual' => [
            'image_default' => (float) env('AI_VISUAL_IMAGE_DEFAULT_COST', 0.0400),
            'video_default' => (float) env('AI_VISUAL_VIDEO_DEFAULT_COST', 0.5000),
            'models' => [
                'dall-e-3' => ['image' => 0.0400],
                'black-forest-labs/flux-1.1-pro' => ['image' => 0.0300],
                'google/imagen-3' => ['image' => 0.0350],
                'openai/sora-2' => ['video' => 0.5000],
                'sora' => ['video' => 0.5000],
                'veo' => ['video' => 0.6000],
            ],
        ],
    ],
    'resilience' => [
        'max_attempts_per_provider' => (int) env('AI_MAX_ATTEMPTS_PER_PROVIDER', 2),
        'circuit_breaker_failures' => (int) env('AI_CIRCUIT_BREAKER_FAILURES', 3),
        'circuit_breaker_cooldown_seconds' => (int) env('AI_CIRCUIT_BREAKER_COOLDOWN_SECONDS', 120),
    ],
];
