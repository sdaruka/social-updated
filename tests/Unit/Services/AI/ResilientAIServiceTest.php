<?php

namespace Tests\Unit\Services\AI;

use App\Models\AIConfiguration;
use App\Services\AI\ResilientAIService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class ResilientAIServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_generate_content_returns_no_active_provider_when_none_configured(): void
    {
        $service = new ResilientAIService();

        $result = $service->generateContent('hello');

        $this->assertFalse($result['success']);
        $this->assertSame('NO_ACTIVE_PROVIDER', $result['error_code']);
        $this->assertNull($result['provider']);
    }

    public function test_generate_content_skips_provider_when_circuit_is_open(): void
    {
        AIConfiguration::create([
            'provider' => 'gemini',
            'api_key' => 'test-key',
            'selected_model' => 'gemini-2.5-flash',
            'is_active' => true,
            'is_custom' => false,
        ]);

        Cache::put('ai:circuit:gemini', [
            'failures' => 3,
            'open_until' => now()->addMinutes(5)->timestamp,
        ], now()->addMinutes(10));

        $service = new ResilientAIService();
        $result = $service->generateContent('hello');

        $this->assertFalse($result['success']);
        $this->assertSame('AI_UNKNOWN', $result['error_code']);
        $this->assertNull($result['provider']);
    }
}

