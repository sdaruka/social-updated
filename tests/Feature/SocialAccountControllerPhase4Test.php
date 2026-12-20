<?php

namespace Tests\Feature;

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SocialAccountControllerPhase4Test extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_toggle_and_update_social_account(): void
    {
        $user = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page_1001',
            'name' => 'Old Name',
            'avatar' => 'https://example.com/avatar.jpg',
            'token' => 'token',
            'is_active' => true,
        ]);

        Sanctum::actingAs($user);

        $toggleResponse = $this->postJson("/api/v1/social-accounts/{$account->id}/toggle");
        $toggleResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('is_active', false);

        $this->assertDatabaseHas('social_accounts', [
            'id' => $account->id,
            'is_active' => 0,
        ]);

        $updateResponse = $this->putJson("/api/v1/social-accounts/{$account->id}", [
            'name' => 'Updated Name',
        ]);

        $updateResponse->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('social_accounts', [
            'id' => $account->id,
            'name' => 'Updated Name',
        ]);
    }

    public function test_non_owner_cannot_delete_account(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $account = SocialAccount::create([
            'user_id' => $owner->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page_1002',
            'name' => 'Owner Page',
            'avatar' => 'https://example.com/avatar.jpg',
            'token' => 'token',
            'is_active' => true,
        ]);

        Sanctum::actingAs($otherUser);

        $deleteResponse = $this->deleteJson("/api/v1/social-accounts/{$account->id}");
        $deleteResponse->assertForbidden();
    }
}
