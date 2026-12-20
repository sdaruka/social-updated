<?php

namespace Tests\Unit\Models;

use App\Models\AIUsageLog;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserFeatureLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_ai_feature_limit_falls_back_to_plan_defaults_when_missing_from_limits(): void
    {
        $plan = Plan::create([
            'name' => 'Business',
            'slug' => 'business',
            'price' => 199,
            'is_active' => true,
            'limits' => [
                'social_accounts' => 50,
                'posts_per_month' => -1,
                'media_storage_mb' => -1,
                'team_members' => 10,
            ],
        ]);

        $user = User::factory()->create([
            'plan_id' => $plan->id,
            'role' => 'user',
        ]);

        $this->assertSame(5000, $user->getFeatureLimit('ai_requests_per_day'));
        $this->assertTrue($user->canUseFeature('ai_requests_per_day'));
    }

    public function test_ai_feature_limit_enforcement_uses_fallback_value(): void
    {
        $plan = Plan::create([
            'name' => 'Free Trial',
            'slug' => 'trial',
            'price' => 0,
            'is_active' => true,
            'limits' => [],
        ]);

        $user = User::factory()->create([
            'plan_id' => $plan->id,
            'role' => 'user',
        ]);

        $this->assertSame(50, $user->getFeatureLimit('ai_requests_per_day'));

        for ($i = 0; $i < 50; $i++) {
            AIUsageLog::create([
                'user_id' => $user->id,
                'provider' => 'gemini',
                'model' => 'gemini-2.5-flash',
                'tokens_used' => 10,
                'cost' => 0.0001,
            ]);
        }

        $this->assertFalse($user->canUseFeature('ai_requests_per_day'));
    }
}

