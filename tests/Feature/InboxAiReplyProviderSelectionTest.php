<?php

namespace Tests\Feature;

use App\Models\AIConfiguration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InboxAiReplyProviderSelectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_ai_reply_uses_active_custom_provider_instead_of_gemini_default(): void
    {
        $user = User::factory()->create();

        AIConfiguration::create([
            'provider' => 'scitely',
            'display_name' => 'Scitely',
            'api_key' => 'scitely-key',
            'base_url' => 'https://api.scitely.com/v1',
            'selected_model' => 'qwen3-max',
            'is_active' => true,
            'is_custom' => true,
        ]);

        Http::fake([
            'https://api.scitely.com/v1/chat/completions' => Http::response([
                'choices' => [
                    [
                        'message' => [
                            'content' => 'Thanks for your feedback. We appreciate it!',
                        ],
                    ],
                ],
            ], 200),
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'error' => ['message' => 'should not be called'],
            ], 500),
        ]);

        $response = $this->actingAs($user)->postJson('/api/v1/inbox/ai-reply', [
            'content' => 'Nice post!',
            'platform' => 'facebook',
        ]);

        $response->assertOk()
            ->assertJsonPath('reply', 'Thanks for your feedback. We appreciate it!');

        Http::assertSent(function (\Illuminate\Http\Client\Request $request) {
            return str_contains($request->url(), 'api.scitely.com/v1/chat/completions');
        });
    }
}

