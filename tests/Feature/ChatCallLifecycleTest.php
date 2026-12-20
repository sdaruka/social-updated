<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatCallLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_initiate_call_and_get_expected_payload(): void
    {
        $owner = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $owner->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page_call_1',
            'name' => 'Call Page 1',
            'avatar' => 'https://example.com/call-avatar-1.jpg',
            'token' => 'token',
            'is_active' => true,
        ]);

        $conversation = Conversation::create([
            'social_account_id' => $account->id,
            'participant_id' => null,
            'participant_name' => 'Call Contact',
            'platform' => 'facebook',
            'last_message_at' => now(),
        ]);

        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/v1/chat/{$conversation->id}/call/initiate");

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Call initiated')
            ->assertJsonPath('conversation_id', $conversation->id);
    }

    public function test_owner_can_accept_call(): void
    {
        $owner = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $owner->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page_call_2',
            'name' => 'Call Page 2',
            'avatar' => 'https://example.com/call-avatar-2.jpg',
            'token' => 'token',
            'is_active' => true,
        ]);

        $conversation = Conversation::create([
            'social_account_id' => $account->id,
            'participant_id' => 'participant_2',
            'participant_name' => 'Call Contact 2',
            'platform' => 'facebook',
            'last_message_at' => now(),
        ]);

        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/v1/chat/{$conversation->id}/call/accept");

        $response->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_owner_can_send_signal_with_success_payload(): void
    {
        $owner = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $owner->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page_call_3',
            'name' => 'Call Page 3',
            'avatar' => 'https://example.com/call-avatar-3.jpg',
            'token' => 'token',
            'is_active' => true,
        ]);

        $conversation = Conversation::create([
            'social_account_id' => $account->id,
            'participant_id' => 'participant_3',
            'participant_name' => 'Call Contact 3',
            'platform' => 'facebook',
            'last_message_at' => now(),
        ]);

        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/v1/chat/{$conversation->id}/call/signal", [
            'data' => ['type' => 'offer', 'sdp' => 'fake-offer'],
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_owner_can_end_call_and_system_message_is_created(): void
    {
        $owner = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $owner->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page_call_4',
            'name' => 'Call Page 4',
            'avatar' => 'https://example.com/call-avatar-4.jpg',
            'token' => 'token',
            'is_active' => true,
        ]);

        $conversation = Conversation::create([
            'social_account_id' => $account->id,
            'participant_id' => 'participant_4',
            'participant_name' => 'Call Contact 4',
            'platform' => 'facebook',
            'last_message_at' => now(),
        ]);

        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/v1/chat/{$conversation->id}/call/end", [
            'duration' => 120,
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'attachment_type' => 'call_log',
            'content' => json_encode(['duration' => 120]),
            'is_from_me' => 1,
        ]);
    }
}

