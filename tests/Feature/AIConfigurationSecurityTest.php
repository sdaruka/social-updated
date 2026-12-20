<?php

namespace Tests\Feature;

use App\Models\AIConfiguration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AIConfigurationSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_masks_api_keys_and_does_not_expose_raw_value(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        AIConfiguration::create([
            'provider' => 'openai',
            'display_name' => 'OpenAI',
            'api_key' => 'sk-test-1234567890abcdef',
            'selected_model' => 'gpt-4o',
            'is_active' => true,
            'is_custom' => false,
        ]);

        Http::fake([
            'https://api.openai.com/v1/models' => Http::response(['data' => [['id' => 'gpt-4o']]], 200),
        ]);

        $response = $this->getJson('/api/v1/admin/ai-settings');
        $response->assertOk()->assertJsonPath('success', true);

        $config = $response->json('configurations.openai');
        $this->assertIsArray($config);
        $this->assertArrayHasKey('api_key', $config);
        $this->assertStringContainsString('****', (string) $config['api_key']);
        $this->assertNotSame('sk-test-1234567890abcdef', (string) $config['api_key']);
        $this->assertSame(true, (bool) ($config['has_api_key'] ?? false));
    }

    public function test_update_preserves_active_provider_state_when_save_payload_omits_toggle(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        AIConfiguration::create([
            'provider' => 'openai',
            'display_name' => 'OpenAI',
            'api_key' => 'sk-test-1234567890abcdef',
            'selected_model' => 'gpt-4o',
            'is_active' => true,
            'is_custom' => false,
        ]);

        $this->postJson('/api/v1/admin/ai-settings', [
            'provider' => 'openai',
            'selected_model' => 'gpt-4.1-mini',
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertDatabaseHas('ai_configurations', [
            'provider' => 'openai',
            'selected_model' => 'gpt-4.1-mini',
            'is_active' => true,
        ]);
    }

    public function test_test_connection_returns_standardized_error_envelope(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        AIConfiguration::create([
            'provider' => 'gemini',
            'display_name' => 'Gemini',
            'api_key' => 'bad-key',
            'selected_model' => 'gemini-1.5-flash',
            'is_active' => true,
            'is_custom' => false,
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response(['error' => 'invalid key'], 401),
        ]);

        $this->postJson('/api/v1/admin/ai-settings/test', [
            'provider' => 'gemini',
            'api_key' => 'bad-key',
        ])->assertOk()
            ->assertJsonPath('success', false)
            ->assertJsonPath('provider', 'gemini')
            ->assertJsonPath('error', 'invalid key')
            ->assertJsonStructure([
                'success',
                'error',
                'error_code',
                'provider',
                'retryable',
            ]);
    }

    public function test_test_connection_does_not_register_circuit_breaker_failure(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        AIConfiguration::create([
            'provider' => 'openai',
            'display_name' => 'OpenAI',
            'api_key' => 'sk-test',
            'selected_model' => 'gpt-4o',
            'is_active' => true,
            'is_custom' => false,
        ]);

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'error' => [
                    'message' => 'Database error',
                    'type' => 'internal_error',
                    'code' => 'DATABASE_ERROR',
                ],
            ], 500),
        ]);

        $this->postJson('/api/v1/admin/ai-settings/test', [
            'provider' => 'openai',
            'api_key' => 'sk-test',
        ])->assertOk()->assertJsonPath('success', false);

        $this->assertNull(Cache::get('ai:circuit:openai'));
    }

    public function test_openai_compatible_internal_database_error_is_normalized_for_test_connection(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        AIConfiguration::create([
            'provider' => 'scitely',
            'display_name' => 'Scitely',
            'api_key' => 'sc-test',
            'base_url' => 'https://api.scitely.com/v1',
            'selected_model' => 'scitely-chat',
            'is_active' => true,
            'is_custom' => true,
        ]);

        Http::fake([
            'https://api.scitely.com/v1/chat/completions' => Http::response([
                'error' => [
                    'message' => 'Database error',
                    'type' => 'internal_error',
                    'code' => 'DATABASE_ERROR',
                ],
            ], 500),
        ]);

        $this->postJson('/api/v1/admin/ai-settings/test', [
            'provider' => 'scitely',
            'api_key' => 'sc-test',
            'base_url' => 'https://api.scitely.com/v1',
        ])->assertOk()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error', 'Provider temporary internal error. Please retry in a moment.')
            ->assertJsonPath('error_code', 'PROVIDER_INTERNAL_ERROR')
            ->assertJsonPath('retryable', true);
    }

    public function test_openrouter_test_connection_falls_back_when_selected_model_has_no_endpoint(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        AIConfiguration::create([
            'provider' => 'openrouter',
            'display_name' => 'OpenRouter',
            'api_key' => 'or-test',
            'selected_model' => 'deepseek/deepseek-r1-0528:free',
            'is_active' => true,
            'is_custom' => false,
        ]);

        Http::fakeSequence()
            ->push([
                'error' => [
                    'message' => 'No endpoints found for deepseek/deepseek-r1-0528:free.',
                    'code' => 404,
                ],
            ], 404)
            ->push([
                'choices' => [
                    ['message' => ['content' => 'OK']],
                ],
            ], 200);

        $this->postJson('/api/v1/admin/ai-settings/test', [
            'provider' => 'openrouter',
            'api_key' => 'or-test',
        ])->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_test_connection_uses_models_fallback_for_provider_internal_error(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        AIConfiguration::create([
            'provider' => 'scitely',
            'display_name' => 'Scitely',
            'api_key' => 'sc-test',
            'base_url' => 'https://api.scitely.com/v1',
            'selected_model' => 'scitely-chat',
            'is_active' => true,
            'is_custom' => true,
        ]);

        Http::fake([
            'https://api.scitely.com/v1/chat/completions' => Http::response([
                'error' => [
                    'message' => 'Database error',
                    'type' => 'internal_error',
                    'code' => 'DATABASE_ERROR',
                ],
            ], 500),
            'https://api.scitely.com/v1/models' => Http::response([
                'data' => [
                    ['id' => 'scitely-chat'],
                ],
            ], 200),
        ]);

        $this->postJson('/api/v1/admin/ai-settings/test', [
            'provider' => 'scitely',
            'api_key' => 'sc-test',
            'base_url' => 'https://api.scitely.com/v1',
        ])->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.provider', 'scitely');
    }
}
