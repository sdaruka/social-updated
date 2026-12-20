<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatControllerPhase4Test extends TestCase
{
    use RefreshDatabase;

    public function test_index_returns_only_user_accessible_conversations(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $ownerAccount = SocialAccount::create([
            'user_id' => $owner->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page_owner',
            'name' => 'Owner Page',
            'avatar' => 'https://example.com/avatar-owner.jpg',
            'token' => 'token',
            'is_active' => true,
        ]);

        $otherAccount = SocialAccount::create([
            'user_id' => $otherUser->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page_other',
            'name' => 'Other Page',
            'avatar' => 'https://example.com/avatar-other.jpg',
            'token' => 'token',
            'is_active' => true,
        ]);

        Conversation::create([
            'social_account_id' => $ownerAccount->id,
            'participant_id' => 'user_1',
            'participant_name' => 'Owner Contact',
            'platform' => 'facebook',
            'last_message_at' => now(),
        ]);

        Conversation::create([
            'social_account_id' => $otherAccount->id,
            'participant_id' => 'user_2',
            'participant_name' => 'Other Contact',
            'platform' => 'facebook',
            'last_message_at' => now(),
        ]);

        Sanctum::actingAs($owner);

        $response = $this->getJson('/api/v1/chat');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.participant_name', 'Owner Contact');
    }

    public function test_mark_as_read_updates_unread_messages_and_counter(): void
    {
        $owner = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $owner->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page_owner_2',
            'name' => 'Owner Page 2',
            'avatar' => 'https://example.com/avatar-owner-2.jpg',
            'token' => 'token',
            'is_active' => true,
        ]);

        $conversation = Conversation::create([
            'social_account_id' => $account->id,
            'participant_id' => 'contact_a',
            'participant_name' => 'Contact A',
            'platform' => 'facebook',
            'last_message_at' => now(),
            'unread_count' => 2,
        ]);

        Message::create([
            'conversation_id' => $conversation->id,
            'external_id' => 'm1',
            'content' => 'Hello',
            'is_from_me' => false,
            'sent_at' => now()->subMinute(),
        ]);

        Message::create([
            'conversation_id' => $conversation->id,
            'external_id' => 'm2',
            'content' => 'World',
            'is_from_me' => false,
            'sent_at' => now(),
        ]);

        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/v1/chat/{$conversation->id}/read");

        $response->assertOk()->assertJsonPath('success', true);

        $this->assertDatabaseHas('conversations', [
            'id' => $conversation->id,
            'unread_count' => 0,
        ]);

        $this->assertEquals(2, Message::where('conversation_id', $conversation->id)->whereNotNull('read_at')->count());
    }

    public function test_non_owner_cannot_archive_or_delete_conversation(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $account = SocialAccount::create([
            'user_id' => $owner->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page_owner_3',
            'name' => 'Owner Page 3',
            'avatar' => 'https://example.com/avatar-owner-3.jpg',
            'token' => 'token',
            'is_active' => true,
        ]);

        $conversation = Conversation::create([
            'social_account_id' => $account->id,
            'participant_id' => 'contact_b',
            'participant_name' => 'Contact B',
            'platform' => 'facebook',
            'last_message_at' => now(),
        ]);

        Sanctum::actingAs($otherUser);

        $archiveResponse = $this->postJson("/api/v1/chat/{$conversation->id}/archive");
        $archiveResponse->assertForbidden()
            ->assertJsonPath('success', false);

        $deleteResponse = $this->deleteJson("/api/v1/chat/{$conversation->id}");
        $deleteResponse->assertForbidden()
            ->assertJsonPath('success', false);
    }

    public function test_owner_can_update_conversation_contact_fields(): void
    {
        $owner = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $owner->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page_owner_4',
            'name' => 'Owner Page 4',
            'avatar' => 'https://example.com/avatar-owner-4.jpg',
            'token' => 'token',
            'is_active' => true,
        ]);

        $conversation = Conversation::create([
            'social_account_id' => $account->id,
            'participant_id' => 'contact_c',
            'participant_name' => 'Contact C',
            'platform' => 'facebook',
            'last_message_at' => now(),
        ]);

        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/v1/chat/{$conversation->id}/contact", [
            'notes' => 'VIP lead',
            'participant_email' => 'lead@example.com',
            'participant_phone' => '+1234567890',
            'participant_location' => 'New York',
            'tags' => ['vip', 'facebook'],
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.notes', 'VIP lead')
            ->assertJsonPath('data.participant_email', 'lead@example.com');

        $this->assertDatabaseHas('conversations', [
            'id' => $conversation->id,
            'notes' => 'VIP lead',
            'participant_email' => 'lead@example.com',
            'participant_phone' => '+1234567890',
            'participant_location' => 'New York',
        ]);
    }

    public function test_send_returns_422_when_message_and_attachment_are_missing(): void
    {
        $owner = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $owner->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page_owner_5',
            'name' => 'Owner Page 5',
            'avatar' => 'https://example.com/avatar-owner-5.jpg',
            'token' => 'token',
            'is_active' => true,
        ]);

        $conversation = Conversation::create([
            'social_account_id' => $account->id,
            'participant_id' => 'contact_d',
            'participant_name' => 'Contact D',
            'platform' => 'facebook',
            'last_message_at' => now(),
        ]);

        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/v1/chat/{$conversation->id}/send", []);

        $response->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error', 'Message required');
    }

    public function test_smart_replies_returns_403_for_unauthorized_user(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $account = SocialAccount::create([
            'user_id' => $owner->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page_owner_6',
            'name' => 'Owner Page 6',
            'avatar' => 'https://example.com/avatar-owner-6.jpg',
            'token' => 'token',
            'is_active' => true,
        ]);

        $conversation = Conversation::create([
            'social_account_id' => $account->id,
            'participant_id' => 'contact_e',
            'participant_name' => 'Contact E',
            'platform' => 'facebook',
            'last_message_at' => now(),
        ]);

        Sanctum::actingAs($otherUser);

        $response = $this->getJson("/api/v1/chat/{$conversation->id}/replies/smart");

        $response->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error', 'Unauthorized');
    }

    public function test_unsend_returns_403_for_incoming_message(): void
    {
        $owner = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $owner->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page_owner_7',
            'name' => 'Owner Page 7',
            'avatar' => 'https://example.com/avatar-owner-7.jpg',
            'token' => 'token',
            'is_active' => true,
        ]);

        $conversation = Conversation::create([
            'social_account_id' => $account->id,
            'participant_id' => 'contact_f',
            'participant_name' => 'Contact F',
            'platform' => 'facebook',
            'last_message_at' => now(),
        ]);

        $message = Message::create([
            'conversation_id' => $conversation->id,
            'external_id' => 'incoming_1',
            'content' => 'Incoming message',
            'is_from_me' => false,
            'sent_at' => now(),
        ]);

        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/v1/chat/{$conversation->id}/message/{$message->id}/unsend");

        $response->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error', 'Unauthorized or Forbidden');
    }

    public function test_call_end_creates_call_log_message_for_owner(): void
    {
        $owner = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $owner->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page_owner_8',
            'name' => 'Owner Page 8',
            'avatar' => 'https://example.com/avatar-owner-8.jpg',
            'token' => 'token',
            'is_active' => true,
        ]);

        $conversation = Conversation::create([
            'social_account_id' => $account->id,
            'participant_id' => 'contact_g',
            'participant_name' => 'Contact G',
            'platform' => 'facebook',
            'last_message_at' => now(),
        ]);

        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/v1/chat/{$conversation->id}/call/end", [
            'duration' => 33,
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('messages', [
            'conversation_id' => $conversation->id,
            'attachment_type' => 'call_log',
            'content' => json_encode(['duration' => 33]),
            'is_from_me' => 1,
        ]);
    }

    public function test_call_end_and_signal_return_403_for_unauthorized_user(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $account = SocialAccount::create([
            'user_id' => $owner->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page_owner_9',
            'name' => 'Owner Page 9',
            'avatar' => 'https://example.com/avatar-owner-9.jpg',
            'token' => 'token',
            'is_active' => true,
        ]);

        $conversation = Conversation::create([
            'social_account_id' => $account->id,
            'participant_id' => 'contact_h',
            'participant_name' => 'Contact H',
            'platform' => 'facebook',
            'last_message_at' => now(),
        ]);

        Sanctum::actingAs($otherUser);

        $endResponse = $this->postJson("/api/v1/chat/{$conversation->id}/call/end", [
            'duration' => 15,
        ]);
        $endResponse->assertForbidden()
            ->assertJsonPath('success', false);

        $signalResponse = $this->postJson("/api/v1/chat/{$conversation->id}/call/signal", [
            'data' => ['type' => 'offer', 'sdp' => 'test'],
        ]);
        $signalResponse->assertForbidden()
            ->assertJsonPath('success', false);
    }

    public function test_send_returns_standardized_third_party_error_payload_for_meta_policy_block(): void
    {
        $owner = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $owner->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page_owner_10',
            'name' => 'Owner Page 10',
            'avatar' => 'https://example.com/avatar-owner-10.jpg',
            'token' => 'token',
            'is_active' => true,
        ]);

        $conversation = Conversation::create([
            'social_account_id' => $account->id,
            'participant_id' => 'contact_i',
            'participant_name' => 'Contact I',
            'platform' => 'facebook',
            'last_message_at' => now(),
        ]);

        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/v1/chat/{$conversation->id}/send", [
            'content' => 'Hello from agent',
        ]);

        $response->assertStatus(502)
            ->assertJsonPath('success', false)
            ->assertJsonPath('provider', 'meta')
            ->assertJsonPath('error_code', 'THIRD_PARTY_POLICY_BLOCKED')
            ->assertJsonPath('retryable', false);
    }
}
