<?php

namespace Tests\Unit\Policies;

use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Policies\PostPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PostPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_view_update_delete_and_retry_post(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $post = Post::factory()->create(['user_id' => $owner->id]);
        $policy = new PostPolicy();

        $this->assertTrue($policy->view($owner, $post));
        $this->assertTrue($policy->update($owner, $post));
        $this->assertTrue($policy->delete($owner, $post));
        $this->assertTrue($policy->retry($owner, $post));
    }

    public function test_shared_account_user_can_access_post(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $manager = User::factory()->create(['role' => 'user']);

        $account = SocialAccount::factory()->create(['user_id' => $owner->id]);
        $post = Post::factory()->create([
            'user_id' => $owner->id,
            'platform_accounts' => [$account->id],
        ]);

        DB::table('shared_assets')->insert([
            'user_id' => $manager->id,
            'social_account_id' => $account->id,
            'manager_id' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $policy = new PostPolicy();
        $this->assertTrue($policy->view($manager, $post));
    }

    public function test_regular_user_cannot_access_unrelated_post(): void
    {
        $owner = User::factory()->create(['role' => 'user']);
        $otherUser = User::factory()->create(['role' => 'user']);
        $post = Post::factory()->create(['user_id' => $owner->id]);
        $policy = new PostPolicy();

        $this->assertFalse($policy->view($otherUser, $post));
        $this->assertFalse($policy->retry($otherUser, $post));
    }
}

