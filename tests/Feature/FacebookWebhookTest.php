<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\AnalyticsSnapshot;
use App\Models\SocialAccount;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FacebookWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_webhook_verification_success()
    {
        $verifyToken = '2111435100'; // Default in controller if not in config
        config(['services.facebook.webhook_token' => $verifyToken]);

        $response = $this->get('/home/central_webhook_callback?' . http_build_query([
            'hub_mode' => 'subscribe',
            'hub_verify_token' => $verifyToken,
            'hub_challenge' => '123456789'
        ]));

        $response->assertStatus(200);
        $response->assertSee('123456789');
    }

    public function test_webhook_verification_failure()
    {
        $response = $this->get('/home/central_webhook_callback?' . http_build_query([
            'hub_mode' => 'subscribe',
            'hub_verify_token' => 'wrong_token',
            'hub_challenge' => '123456789'
        ]));

        $response->assertStatus(403);
    }

    public function test_incoming_message_creates_message_and_deduplicates()
    {
        $user = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page_id_123',
            'name' => 'Test Page',
            'avatar' => 'https://example.com/avatar.jpg',
            'token' => 'fake_token',
            'is_active' => true
        ]);

        $conversation = Conversation::create([
            'social_account_id' => $account->id,
            'participant_id' => 'sender_id_456',
            'participant_name' => 'John Doe',
            'platform' => 'facebook',
            'external_id' => 'sender_id_456'
        ]);

        $payload = [
            'object' => 'page',
            'entry' => [
                [
                    'id' => 'page_id_123',
                    'time' => time(),
                    'messaging' => [
                        [
                            'sender' => ['id' => 'sender_id_456'],
                            'recipient' => ['id' => 'page_id_123'],
                            'timestamp' => time(),
                            'message' => [
                                'mid' => 'mid.12345',
                                'text' => 'Hello World'
                            ]
                        ]
                    ]
                ]
            ]
        ];

        // 1. Initial Message
        $response = $this->postJson('/home/central_webhook_callback', $payload);
        $response->assertStatus(200);
        $this->assertEquals('EVENT_RECEIVED', $response->getContent());

        $this->assertDatabaseHas('messages', [
            'external_id' => 'mid.12345',
            'content' => 'Hello World'
        ]);
        $this->assertEquals(1, Message::count());

        // 2. Duplicate Message (Retry)
        $response = $this->postJson('/home/central_webhook_callback', $payload);
        $response->assertStatus(200);

        // Still should only have 1 message
        $this->assertEquals(1, Message::count());
    }

    public function test_feed_engagement_add_increments_daily_snapshot_metrics(): void
    {
        $user = User::factory()->create();
        SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page_engagement_1',
            'name' => 'Engagement Page',
            'avatar' => 'https://example.com/avatar.jpg',
            'token' => 'fake_token',
            'is_active' => true,
        ]);

        $payload = [
            'object' => 'page',
            'entry' => [
                [
                    'id' => 'page_engagement_1',
                    'time' => time(),
                    'changes' => [
                        [
                            'field' => 'feed',
                            'value' => [
                                'item' => 'like',
                                'verb' => 'add',
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->postJson('/home/central_webhook_callback', $payload)
            ->assertStatus(200)
            ->assertSee('EVENT_RECEIVED');

        $snapshot = AnalyticsSnapshot::whereDate('date', Carbon::today())->first();
        $this->assertNotNull($snapshot);
        $this->assertSame(1, $snapshot->likes);
        $this->assertSame(1, $snapshot->engagement);
    }

    public function test_feed_engagement_remove_does_not_go_below_zero(): void
    {
        $user = User::factory()->create();
        $account = SocialAccount::create([
            'user_id' => $user->id,
            'provider' => 'facebook',
            'provider_account_id' => 'page_engagement_2',
            'name' => 'Engagement Page 2',
            'avatar' => 'https://example.com/avatar.jpg',
            'token' => 'fake_token',
            'is_active' => true,
        ]);

        AnalyticsSnapshot::create([
            'social_account_id' => $account->id,
            'date' => Carbon::today(),
            'followers' => 0,
            'impressions' => 0,
            'reach' => 0,
            'engagement' => 0,
            'likes' => 0,
            'comments' => 0,
            'shares' => 0,
        ]);

        $removePayload = [
            'object' => 'page',
            'entry' => [
                [
                    'id' => 'page_engagement_2',
                    'time' => time(),
                    'changes' => [
                        [
                            'field' => 'feed',
                            'value' => [
                                'item' => 'like',
                                'verb' => 'remove',
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->postJson('/home/central_webhook_callback', $removePayload)->assertStatus(200);
        $this->postJson('/home/central_webhook_callback', $removePayload)->assertStatus(200);

        $snapshot = AnalyticsSnapshot::where('social_account_id', $account->id)
            ->whereDate('date', Carbon::today())
            ->first();

        $this->assertNotNull($snapshot);
        $this->assertSame(0, $snapshot->likes);
        $this->assertSame(0, $snapshot->engagement);
    }
}
