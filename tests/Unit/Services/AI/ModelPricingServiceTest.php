<?php

namespace Tests\Unit\Services\AI;

use App\Services\AI\ModelPricingService;
use Tests\TestCase;

class ModelPricingServiceTest extends TestCase
{
    public function test_estimate_text_cost_uses_model_rates_with_usage_tokens(): void
    {
        $service = new ModelPricingService();

        $result = $service->estimateTextCost('gpt-4o-mini', 'openai', [
            'prompt_tokens' => 1000,
            'completion_tokens' => 500,
            'total_tokens' => 1500,
        ]);

        $this->assertSame(1000, $result['prompt_tokens']);
        $this->assertSame(500, $result['completion_tokens']);
        $this->assertSame(1500, $result['total_tokens']);
        $this->assertSame(0.0005, $result['cost']);
    }

    public function test_estimate_text_cost_falls_back_to_text_estimation_when_usage_missing(): void
    {
        $service = new ModelPricingService();

        $result = $service->estimateTextCost(
            'unknown-model',
            'openai',
            [],
            str_repeat('a', 400),
            str_repeat('b', 200),
        );

        $this->assertGreaterThan(0, $result['prompt_tokens']);
        $this->assertGreaterThan(0, $result['completion_tokens']);
        $this->assertGreaterThan(0.0, $result['cost']);
    }

    public function test_estimate_visual_cost_uses_model_override_then_defaults(): void
    {
        $service = new ModelPricingService();

        $this->assertSame(0.04, $service->estimateVisualCost('image', 'dall-e-3', 'openai'));
        $this->assertSame(0.5, $service->estimateVisualCost('video', 'unknown-video-model', 'openai'));
    }
}
