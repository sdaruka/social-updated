<?php

namespace Tests\Feature;

use App\Jobs\SyncProductToWooCommerce;
use App\Models\User;
use App\Models\UserCommerceSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CommerceSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_settings_masks_store_credentials(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        UserCommerceSetting::create([
            'user_id' => $user->id,
            'store_name' => 'Primary Store',
            'store_url' => 'https://example.com',
            'consumer_key' => 'ck_live_1234567890',
            'consumer_secret' => 'cs_live_1234567890',
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $response = $this->getJson('/api/v1/commerce/settings');
        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('settings.0.has_consumer_key', true)
            ->assertJsonPath('settings.0.has_consumer_secret', true);

        $this->assertNotSame('ck_live_1234567890', (string) $response->json('settings.0.consumer_key'));
        $this->assertNotSame('cs_live_1234567890', (string) $response->json('settings.0.consumer_secret'));
    }

    public function test_user_cannot_access_another_users_store_data(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        Sanctum::actingAs($attacker);

        $store = UserCommerceSetting::create([
            'user_id' => $owner->id,
            'store_name' => 'Owner Store',
            'store_url' => 'https://owner.example.com',
            'consumer_key' => 'ck_owner_123456',
            'consumer_secret' => 'cs_owner_123456',
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $this->getJson('/api/v1/commerce/products?store_id=' . $store->id)
            ->assertNotFound();
    }

    public function test_user_cannot_queue_product_sync_to_another_users_store(): void
    {
        Queue::fake();

        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        Sanctum::actingAs($attacker);

        $store = UserCommerceSetting::create([
            'user_id' => $owner->id,
            'store_name' => 'Owner Store',
            'store_url' => 'https://owner.example.com',
            'consumer_key' => 'ck_owner_123456',
            'consumer_secret' => 'cs_owner_123456',
            'currency' => 'USD',
            'is_active' => true,
        ]);

        $this->postJson('/api/v1/commerce/create', [
            'product' => ['name' => 'Test Product'],
            'target_stores' => [$store->id],
            'status' => 'draft',
        ])->assertNotFound();

        Queue::assertNothingPushed();
    }
}
