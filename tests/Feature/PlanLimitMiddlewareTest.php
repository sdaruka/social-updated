<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PlanLimitMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    public function test_posts_endpoint_blocks_when_plan_limit_is_reached(): void
    {
        $plan = Plan::create([
            'name' => 'Limited',
            'slug' => 'limited',
            'price' => 1.00,
            'features' => ['posts_per_month' => 0],
            'limits' => ['posts_per_month' => 0],
        ]);

        $user = User::factory()->create([
            'plan_id' => $plan->id,
            'role' => 'user',
        ]);

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/v1/posts', []);

        $response->assertStatus(402)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'PLAN_LIMIT_EXCEEDED');
    }
}
