<?php

namespace Tests\Feature;

use App\Models\SocialApp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SocialAppRotationTest extends TestCase
{
    use RefreshDatabase;

    public function test_update_without_client_secret_keeps_existing_secret(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin);

        $app = SocialApp::create([
            'name' => 'Meta App',
            'provider' => 'facebook',
            'client_id' => 'meta-client-id',
            'client_secret' => 'old-secret-value',
            'is_active' => true,
        ]);

        $response = $this->putJson("/api/v1/admin/social-apps/{$app->id}", [
            'name' => 'Meta App Updated',
            'provider' => 'facebook',
            'client_id' => 'meta-client-id',
            'is_active' => true,
        ]);

        $response->assertOk()->assertJsonPath('success', true);

        $app->refresh();
        $this->assertSame('old-secret-value', $app->client_secret);
        $this->assertNull($app->previous_client_secret);
        $this->assertNull($app->secret_rotated_at);
    }

    public function test_update_with_new_secret_rotates_secret_and_encrypts_at_rest(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin);

        $app = SocialApp::create([
            'name' => 'Google App',
            'provider' => 'google',
            'client_id' => 'google-client-id',
            'client_secret' => 'old-google-secret',
            'is_active' => true,
        ]);

        $response = $this->putJson("/api/v1/admin/social-apps/{$app->id}", [
            'name' => 'Google App',
            'provider' => 'google',
            'client_id' => 'google-client-id',
            'client_secret' => 'new-google-secret',
            'is_active' => true,
        ]);

        $response->assertOk()->assertJsonPath('success', true);

        $app->refresh();
        $this->assertSame('new-google-secret', $app->client_secret);
        $this->assertSame('old-google-secret', $app->previous_client_secret);
        $this->assertNotNull($app->secret_rotated_at);

        $raw = DB::table('social_apps')->where('id', $app->id)->first();
        $this->assertNotSame('new-google-secret', $raw->client_secret);
        $this->assertNotSame('old-google-secret', $raw->previous_client_secret);
    }

    public function test_update_with_same_secret_fails_validation(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin);

        $app = SocialApp::create([
            'name' => 'TikTok App',
            'provider' => 'tiktok',
            'client_id' => 'tt-client-id',
            'client_secret' => 'same-secret-value',
            'is_active' => true,
        ]);

        $response = $this->putJson("/api/v1/admin/social-apps/{$app->id}", [
            'name' => 'TikTok App',
            'provider' => 'tiktok',
            'client_id' => 'tt-client-id',
            'client_secret' => 'same-secret-value',
            'is_active' => true,
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['client_secret']);
    }
}

