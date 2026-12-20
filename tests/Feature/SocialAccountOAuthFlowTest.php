<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SocialAccountOAuthFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_init_auth_rejects_unsupported_provider(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->getJson('/api/v1/social-accounts/auth/init?provider=unsupported');
        $response->assertStatus(422);
    }

    public function test_get_pages_returns_400_for_expired_session_key(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->getJson('/api/v1/social-accounts/auth/pages?key=missing-key');
        $response->assertStatus(400)
            ->assertJsonPath('error', 'Session expired or invalid');
    }

    public function test_store_pages_returns_400_for_expired_session_key(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->postJson('/api/v1/social-accounts/auth/pages', [
            'key' => 'missing-key',
            'pages' => ['abc123'],
        ]);

        $response->assertStatus(400)
            ->assertJsonPath('error', 'Session expired');
    }
}
