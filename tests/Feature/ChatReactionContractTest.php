<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageReaction;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatReactionContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_add_reaction_with_success_envelope(): void
    {
        $owner = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $owner->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page_react_1',
            'name' => 'React Page 1',
            'avatar' => 'https://example.com/react-avatar-1.jpg',
            'token' => 'token',
            'is_active' => true,
        ]);

        $conversation = Conversation::create([
            'social_account_id' => $account->id,
            'participant_id' => 'react_contact_1',
            'participant_name' => 'React Contact 1',
            'platform' => 'facebook',
            'last_message_at' => now(),
        ]);

        $message = Message::create([
            'conversation_id' => $conversation->id,
            'external_id' => 'react_m_1',
            'content' => 'Hello',
            'is_from_me' => true,
            'sent_at' => now(),
        ]);

        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/v1/chat/{$conversation->id}/message/{$message->id}/reaction", [
            'emoji' => '👍',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.action', 'added')
            ->assertJsonPath('data.reactions.0.emoji', '👍')
            ->assertJsonPath('data.reactions.0.count', 1);

        $this->assertDatabaseHas('message_reactions', [
            'message_id' => $message->id,
            'user_id' => $owner->id,
            'emoji' => '👍',
        ]);
    }

    public function test_reaction_toggle_removes_existing_reaction(): void
    {
        $owner = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $owner->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page_react_2',
            'name' => 'React Page 2',
            'avatar' => 'https://example.com/react-avatar-2.jpg',
            'token' => 'token',
            'is_active' => true,
        ]);

        $conversation = Conversation::create([
            'social_account_id' => $account->id,
            'participant_id' => 'react_contact_2',
            'participant_name' => 'React Contact 2',
            'platform' => 'facebook',
            'last_message_at' => now(),
        ]);

        $message = Message::create([
            'conversation_id' => $conversation->id,
            'external_id' => 'react_m_2',
            'content' => 'World',
            'is_from_me' => true,
            'sent_at' => now(),
        ]);

        MessageReaction::create([
            'message_id' => $message->id,
            'user_id' => $owner->id,
            'emoji' => '❤️',
        ]);

        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/v1/chat/{$conversation->id}/message/{$message->id}/reaction", [
            'emoji' => '❤️',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.action', 'removed');

        $this->assertDatabaseMissing('message_reactions', [
            'message_id' => $message->id,
            'user_id' => $owner->id,
            'emoji' => '❤️',
        ]);
    }

    public function test_non_owner_cannot_react_to_message(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $account = SocialAccount::create([
            'user_id' => $owner->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page_react_3',
            'name' => 'React Page 3',
            'avatar' => 'https://example.com/react-avatar-3.jpg',
            'token' => 'token',
            'is_active' => true,
        ]);

        $conversation = Conversation::create([
            'social_account_id' => $account->id,
            'participant_id' => 'react_contact_3',
            'participant_name' => 'React Contact 3',
            'platform' => 'facebook',
            'last_message_at' => now(),
        ]);

        $message = Message::create([
            'conversation_id' => $conversation->id,
            'external_id' => 'react_m_3',
            'content' => 'Unauthorized',
            'is_from_me' => true,
            'sent_at' => now(),
        ]);

        Sanctum::actingAs($otherUser);

        $response = $this->postJson("/api/v1/chat/{$conversation->id}/message/{$message->id}/reaction", [
            'emoji' => '🔥',
        ]);

        $response->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error', 'Unauthorized');
    }

    public function test_mismatched_conversation_and_message_returns_403(): void
    {
        $owner = User::factory()->create();

        $account = SocialAccount::create([
            'user_id' => $owner->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page_react_4',
            'name' => 'React Page 4',
            'avatar' => 'https://example.com/react-avatar-4.jpg',
            'token' => 'token',
            'is_active' => true,
        ]);

        $conversationA = Conversation::create([
            'social_account_id' => $account->id,
            'participant_id' => 'react_contact_4a',
            'participant_name' => 'React Contact 4A',
            'platform' => 'facebook',
            'last_message_at' => now(),
        ]);

        $conversationB = Conversation::create([
            'social_account_id' => $account->id,
            'participant_id' => 'react_contact_4b',
            'participant_name' => 'React Contact 4B',
            'platform' => 'facebook',
            'last_message_at' => now(),
        ]);

        $messageInA = Message::create([
            'conversation_id' => $conversationA->id,
            'external_id' => 'react_m_4',
            'content' => 'Mismatch',
            'is_from_me' => true,
            'sent_at' => now(),
        ]);

        Sanctum::actingAs($owner);

        $response = $this->postJson("/api/v1/chat/{$conversationB->id}/message/{$messageInA->id}/reaction", [
            'emoji' => '🙂',
        ]);

        $response->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('error', 'Unauthorized');
    }
}

