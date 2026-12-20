<?php

namespace Tests\Feature;

use App\Models\AIConfiguration;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AIMultimediaModelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_multimedia_models_are_loaded_from_active_saved_provider_configs(): void
    {
        Sanctum::actingAs(User::factory()->create());

        AIConfiguration::create([
            'provider' => 'openai',
            'display_name' => 'OpenAI',
            'api_key' => 'sk-active-1234567890',
            'selected_model' => 'gpt-4o',
            'is_active' => true,
            'is_custom' => false,
            'settings' => [
                'cached_models' => ['dall-e-3', 'sora'],
            ],
        ]);

        AIConfiguration::create([
            'provider' => 'openrouter',
            'display_name' => 'OpenRouter',
            'api_key' => 'or-inactive-1234567890',
            'selected_model' => 'openai/sora-2',
            'is_active' => false,
            'is_custom' => false,
            'settings' => [
                'cached_models' => ['black-forest-labs/flux-1.1-pro', 'openai/sora-2'],
            ],
        ]);

        $response = $this->getJson('/api/v1/ai/models');

        $response->assertOk()
            ->assertJsonPath('active_provider', 'openai')
            ->assertJsonPath('providers.0.value', 'openai')
            ->assertJsonPath('video_providers.0.value', 'openai');

        $providers = collect($response->json('providers'));
        $this->assertCount(2, $providers);
        $this->assertTrue($providers->contains(fn (array $provider) => $provider['value'] === 'openai'));
        $this->assertTrue($providers->contains(fn (array $provider) => $provider['value'] === 'openrouter'));

        $imageModels = collect($response->json('image'));
        $videoModels = collect($response->json('video'));

        $this->assertTrue($imageModels->contains(fn (array $model) => $model['value'] === 'dall-e-3' && $model['provider_value'] === 'openai'));
        $this->assertTrue($videoModels->contains(fn (array $model) => $model['value'] === 'sora' && $model['provider_value'] === 'openai'));
        $this->assertTrue($imageModels->contains(fn (array $model) => $model['provider_value'] === 'openrouter'));
        $this->assertFalse($videoModels->contains(fn (array $model) => $model['provider_value'] === 'openrouter'));
    }

    public function test_custom_text_only_provider_is_not_exposed_as_image_or_video_provider(): void
    {
        Sanctum::actingAs(User::factory()->create());

        AIConfiguration::create([
            'provider' => 'groq',
            'display_name' => 'Groq',
            'api_key' => 'grq-active-1234567890',
            'base_url' => 'https://api.groq.com/openai/v1',
            'selected_model' => 'llama-3.3-70b-versatile',
            'is_active' => true,
            'is_custom' => true,
            'settings' => [
                'cached_models' => [
                    'allam-2-7b',
                    'groq/compound',
                    'groq/compound-mini',
                    'llama-3.3-70b-versatile',
                    'openai/gpt-oss-120b',
                    'whisper-large-v3',
                ],
            ],
        ]);

        $response = $this->getJson('/api/v1/ai/models');

        $response->assertOk()
            ->assertJsonPath('active_provider', 'groq');

        $this->assertSame([], $response->json('image'));
        $this->assertSame([], $response->json('video'));
        $this->assertSame([], $response->json('image_providers'));
        $this->assertSame([], $response->json('video_providers'));
        $this->assertSame(['groq'], collect($response->json('providers'))->pluck('value')->all());
    }

    public function test_custom_openai_compatible_provider_with_media_models_is_exposed_for_multimedia(): void
    {
        Sanctum::actingAs(User::factory()->create());

        AIConfiguration::create([
            'provider' => 'scitely',
            'display_name' => 'Scitely',
            'api_key' => 'scitely-active-1234567890',
            'base_url' => 'https://api.scitely.com/v1',
            'selected_model' => 'nanobanana-pro',
            'is_active' => true,
            'is_custom' => true,
            'settings' => [
                'cached_models' => [
                    'nanobanana-pro',
                    'seedream-4.5',
                    'kontext',
                    'midijourney',
                    'rtist',
                    'seedance-lite',
                    'veo-3',
                ],
            ],
        ]);

        $response = $this->getJson('/api/v1/ai/models');

        $response->assertOk()
            ->assertJsonPath('active_provider', 'scitely');

        $imageModels = collect($response->json('image'));
        $videoModels = collect($response->json('video'));

        $this->assertTrue($imageModels->contains(fn (array $model) => $model['provider_value'] === 'scitely' && $model['value'] === 'nanobanana-pro'));
        $this->assertTrue($imageModels->contains(fn (array $model) => $model['provider_value'] === 'scitely' && $model['value'] === 'seedream-4.5'));
        $this->assertTrue($imageModels->contains(fn (array $model) => $model['provider_value'] === 'scitely' && $model['value'] === 'kontext'));
        $this->assertTrue($imageModels->contains(fn (array $model) => $model['provider_value'] === 'scitely' && $model['value'] === 'midijourney'));
        $this->assertTrue($imageModels->contains(fn (array $model) => $model['provider_value'] === 'scitely' && $model['value'] === 'rtist'));
        $this->assertTrue($videoModels->contains(fn (array $model) => $model['provider_value'] === 'scitely' && $model['value'] === 'seedance-lite'));
        $this->assertTrue($videoModels->contains(fn (array $model) => $model['provider_value'] === 'scitely' && $model['value'] === 'veo-3'));
    }

    public function test_generate_visual_rejects_unsupported_image_provider(): void
    {
        $plan = Plan::query()->create([
            'name' => 'Pro',
            'slug' => 'pro',
            'price' => 99.00,
            'is_active' => true,
            'limits' => ['ai_requests_per_day' => 100],
        ]);

        Sanctum::actingAs(User::factory()->create([
            'plan_id' => $plan->id,
        ]));

        AIConfiguration::create([
            'provider' => 'groq',
            'display_name' => 'Groq',
            'api_key' => 'grq-active-1234567890',
            'base_url' => 'https://api.groq.com/openai/v1',
            'selected_model' => 'llama-3.3-70b-versatile',
            'is_active' => true,
            'is_custom' => true,
        ]);

        $this->postJson('/api/v1/ai/generate-visual', [
            'type' => 'image',
            'details' => [
                'provider' => 'groq',
                'model' => 'llama-3.3-70b-versatile',
                'user_context' => 'Create a product hero image.',
            ],
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error', 'Image generation currently requires a configured provider with a saved image-capable model.');
    }

    public function test_refresh_models_updates_cached_models_for_provider(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $config = AIConfiguration::create([
            'provider' => 'openai',
            'display_name' => 'OpenAI',
            'api_key' => 'sk-active-1234567890',
            'selected_model' => 'gpt-4.1-mini',
            'is_active' => true,
            'is_custom' => false,
            'settings' => ['cached_models' => ['gpt-4.1-mini']],
        ]);

        Http::fake([
            'https://api.openai.com/v1/models' => Http::response([
                'data' => [
                    ['id' => 'dall-e-3'],
                    ['id' => 'sora-2'],
                ],
            ], 200),
        ]);

        $this->getJson('/api/v1/ai/models?refresh_provider=openai')
            ->assertOk()
            ->assertJsonPath('refresh.success', true)
            ->assertJsonPath('refresh.provider', 'openai');

        $config->refresh();
        $cached = data_get($config->settings, 'cached_models', []);
        $this->assertNotEmpty(data_get($config->settings, 'models_refreshed_at'));
        sort($cached);
        $this->assertSame(['dall-e-3', 'sora-2'], array_values($cached));
    }
}
