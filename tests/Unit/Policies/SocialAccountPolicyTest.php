<?php

namespace Tests\Unit\Policies;

use App\Models\SocialAccount;
use App\Models\User;
use App\Policies\SocialAccountPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SocialAccountPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_view_and_update_social_account(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $account = SocialAccount::factory()->create(['user_id' => $owner->id]);
        $policy = new SocialAccountPolicy();

        $this->assertTrue($policy->view($owner, $account));
        $this->assertTrue($policy->update($owner, $account));
        $this->assertTrue($policy->delete($owner, $account));
    }

    public function test_admin_can_access_any_social_account(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $admin = User::factory()->create(['role' => 'admin']);
        $account = SocialAccount::factory()->create(['user_id' => $owner->id]);
        $policy = new SocialAccountPolicy();

        $this->assertTrue($policy->view($admin, $account));
        $this->assertTrue($policy->toggle($admin, $account));
    }

    public function test_regular_user_cannot_access_other_users_account(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $otherUser = User::factory()->create(['role' => 'user']);
        $account = SocialAccount::factory()->create(['user_id' => $owner->id]);
        $policy = new SocialAccountPolicy();

        $this->assertFalse($policy->view($otherUser, $account));
        $this->assertFalse($policy->refresh($otherUser, $account));
    }
}

