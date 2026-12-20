<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Plan;

class PlanSeeder extends Seeder
{
    public function run()
    {
        $plans = [
            [
                'name' => 'Free Trial',
                'slug' => 'trial',
                'price' => 0.00,
                'duration_in_days' => 14,
                'description' => 'Try all features for 14 days, no credit card required.',
                'features' => [
                    '1 Social Account',
                    '10 Scheduled Posts',
                    'AI Assistant Basic',
                    'Free AI Credit ($1.00)',
                    '14 Days Access'
                ],
                'limits' => [
                    'social_accounts' => 1,
                    'posts_per_month' => 10,
                    'media_storage_mb' => 100,
                    'ai_requests_per_day' => 50,
                    'team_members' => 1,
                ]
            ],
            [
                'name' => 'Starter',
                'slug' => 'starter',
                'price' => 29.00,
                'duration_in_days' => 30,
                'description' => 'Perfect for individuals and small businesses.',
                'features' => [
                    '5 Social Accounts',
                    '100 Scheduled Posts',
                    'AI Assistant & Vision Analysis',
                    'AI Usage Quota ($11.60/mo)',
                    'Basic Analytics',
                    '1 User'
                ],
                'limits' => [
                    'social_accounts' => 5,
                    'posts_per_month' => 100,
                    'media_storage_mb' => 1024,
                    'ai_requests_per_day' => 500,
                    'team_members' => 1,
                ]
            ],
            [
                'name' => 'Pro',
                'slug' => 'pro',
                'price' => 79.00,
                'duration_in_days' => 30,
                'description' => 'Best for growing businesses and agencies.',
                'features' => [
                    '15 Social Accounts',
                    'Unlimited Posts',
                    'Deep Product Vision Analysis',
                    'UGC Image Generation',
                    'AI Usage Quota ($31.60/mo)',
                    'Advanced Analytics',
                    '3 Users',
                    'n8n Workflows'
                ],
                'limits' => [
                    'social_accounts' => 15,
                    'posts_per_month' => -1,
                    'media_storage_mb' => 5120,
                    'ai_requests_per_day' => 2000,
                    'team_members' => 3,
                ]
            ],
            [
                'name' => 'Business',
                'slug' => 'business',
                'price' => 199.00,
                'duration_in_days' => 30,
                'description' => 'For large teams and enterprises.',
                'features' => [
                    '50 Social Accounts',
                    'Unlimited Posts',
                    'AI Multimedia Suite (Video/Image)',
                    'Iterative AI Refinement Flow',
                    'AI Usage Quota ($79.60/mo)',
                    'Custom Reports',
                    '10 Users',
                    'Priority Support'
                ],
                'limits' => [
                    'social_accounts' => 50,
                    'posts_per_month' => -1,
                    'media_storage_mb' => -1,
                    'ai_requests_per_day' => 5000,
                    'team_members' => 10,
                ]
            ],
            [
                'name' => 'SocialBhumis Standard License',
                'slug' => 'license-standard',
                'is_license_plan' => true,
                'price' => 59.00,
                'duration_in_days' => 3650, // 10 years (Lifetime equivalent)
                'description' => 'Official Software License for 1 Domain.',
                'features' => [
                    'Lifetime Core Updates',
                    'Standard Support',
                    'Single Domain Binding',
                    'Remove Trial Blocker'
                ],
                'limits' => [
                    'social_accounts' => 10,
                    'posts_per_month' => -1,
                    'media_storage_mb' => 5120,
                    'ai_requests_per_day' => 1000,
                    'team_members' => 2,
                ]
            ],
            [
                'name' => 'SocialBhumis Extended License',
                'slug' => 'license-extended',
                'is_license_plan' => true,
                'price' => 199.00,
                'duration_in_days' => 3650,
                'description' => 'Full License with SaaS Billing Features enabled.',
                'features' => [
                    'SaaS Billing Module Unlocked',
                    'Extended Support',
                    'Single Domain Binding',
                    'Remove Trial Blocker'
                ],
                'limits' => [
                    'social_accounts' => 100,
                    'posts_per_month' => -1,
                    'media_storage_mb' => -1,
                    'ai_requests_per_day' => 10000,
                    'team_members' => 20,
                ]
            ]
        ];

        foreach ($plans as $plan) {
            Plan::updateOrCreate(['slug' => $plan['slug']], $plan);
        }
    }
}
