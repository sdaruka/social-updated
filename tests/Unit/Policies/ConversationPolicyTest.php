<?php

namespace Tests\Unit\Policies;

use App\Models\Conversation;
use App\Models\SocialAccount;
use App\Models\User;
use App\Policies\ConversationPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ConversationPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_view_update_delete_conversation(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $account = SocialAccount::factory()->create(['user_id' => $owner->id]);
        $conversation = Conversation::create([
            'social_account_id' => $account->id,
            'external_id' => 'conv_1',
            'participant_id' => 'p_1',
            'participant_name' => 'Tester',
            'platform' => $account->provider,
        ]);

        $policy = new ConversationPolicy();
        $this->assertTrue($policy->view($owner, $conversation));
        $this->assertTrue($policy->update($owner, $conversation));
        $this->assertTrue($policy->delete($owner, $conversation));
    }

    public function test_shared_user_can_view_conversation(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $member = User::factory()->create(['role' => 'user']);
        $account = SocialAccount::factory()->create(['user_id' => $owner->id]);
        $conversation = Conversation::create([
            'social_account_id' => $account->id,
            'external_id' => 'conv_2',
            'participant_id' => 'p_2',
            'participant_name' => 'Tester 2',
            'platform' => $account->provider,
        ]);

        DB::table('shared_assets')->insert([
            'user_id' => $member->id,
            'social_account_id' => $account->id,
            'manager_id' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $policy = new ConversationPolicy();
        $this->assertTrue($policy->view($member, $conversation));
    }

    public function test_regular_user_cannot_access_unrelated_conversation(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $other = User::factory()->create(['role' => 'user']);
        $account = SocialAccount::factory()->create(['user_id' => $owner->id]);
        $conversation = Conversation::create([
            'social_account_id' => $account->id,
            'external_id' => 'conv_3',
            'participant_id' => 'p_3',
            'participant_name' => 'Tester 3',
            'platform' => $account->provider,
        ]);

        $policy = new ConversationPolicy();
        $this->assertFalse($policy->view($other, $conversation));
        $this->assertFalse($policy->delete($other, $conversation));
    }
}

