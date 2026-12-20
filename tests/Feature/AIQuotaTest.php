<?php

namespace Tests\Feature;

use App\Models\AIUsageLog;
use App\Models\Plan;
use App\Models\User;
use App\Services\AI\QuotaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AIQuotaTest extends TestCase
{
    use RefreshDatabase;

    public function test_quota_endpoint_exposes_wallet_and_total_remaining(): void
    {
        $plan = Plan::query()->create([
            'name' => 'Pro',
            'slug' => 'pro',
            'price' => 100.00,
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'plan_id' => $plan->id,
            'ai_balance' => 5.0000,
        ]);

        AIUsageLog::query()->create([
            'user_id' => $user->id,
            'provider' => 'openai',
            'model' => 'gpt-4o-mini',
            'tokens_used' => 1200,
            'cost' => 42.0000,
        ]);

        Sanctum::actingAs($user);
        $response = $this->getJson('/api/v1/ai/quota');
        $response->assertOk()->assertJsonPath('success', true);

        $quota = $response->json('quota');
        $this->assertEqualsWithDelta(40.0000, (float) $quota['limit'], 0.0001);
        $this->assertEqualsWithDelta(5.0000, (float) $quota['wallet_balance'], 0.0001);
        $this->assertEqualsWithDelta(45.0000, (float) $quota['total_available'], 0.0001);
        $this->assertEqualsWithDelta(42.0000, (float) $quota['used'], 0.0001);
        $this->assertEqualsWithDelta(3.0000, (float) $quota['remaining'], 0.0001);
    }

    public function test_record_usage_debits_wallet_only_for_overflow_beyond_plan_limit(): void
    {
        $plan = Plan::query()->create([
            'name' => 'Starter',
            'slug' => 'starter',
            'price' => 10.00,
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'plan_id' => $plan->id,
            'ai_balance' => 2.0000,
        ]);

        AIUsageLog::query()->create([
            'user_id' => $user->id,
            'provider' => 'openai',
            'model' => 'gpt-4o-mini',
            'tokens_used' => 800,
            'cost' => 3.5000,
        ]);

        /** @var QuotaService $quota */
        $quota = app(QuotaService::class);
        $quota->recordUsage($user, 'openai', 'gpt-4o-mini', 300, 1.0000);

        $user->refresh();
        $this->assertEqualsWithDelta(1.5000, (float) $user->ai_balance, 0.0001);
    }

    public function test_can_use_respects_total_available_precisely(): void
    {
        $plan = Plan::query()->create([
            'name' => 'Micro',
            'slug' => 'micro',
            'price' => 10.00,
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'plan_id' => $plan->id,
            'ai_balance' => 0.2000,
        ]);

        AIUsageLog::query()->create([
            'user_id' => $user->id,
            'provider' => 'openai',
            'model' => 'gpt-4o-mini',
            'tokens_used' => 1100,
            'cost' => 4.1000,
        ]);

        /** @var QuotaService $quota */
        $quota = app(QuotaService::class);
        $this->assertFalse($quota->canUse($user, 0.2000));
        $this->assertTrue($quota->canUse($user, 0.1000));
    }
}
