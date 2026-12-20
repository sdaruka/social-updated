<?php

namespace Tests\Unit\Services;

use App\Models\Post;
use App\Models\User;
use App\Services\SmartSchedulingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SmartSchedulingServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_returns_default_time_when_data_points_are_low(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-26 10:15:00'));

        $service = new SmartSchedulingService();
        $result = $service->getBestPostingTime([1]);

        $time = Carbon::parse($result['time']);
        $this->assertSame(0, $time->minute);
        $this->assertTrue($time->greaterThan(Carbon::now()));
        $this->assertStringContainsString('Not enough data yet', $result['reason']);
    }

    public function test_picks_highest_scoring_historical_slot(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-02-26 10:15:00')); // Thursday
        $user = User::factory()->create();

        // Six Monday 14:00 posts with strong engagement for account 99
        for ($i = 0; $i < 6; $i++) {
            Post::create([
                'user_id' => $user->id,
                'status' => 'published',
                'title' => "P{$i}",
                'content' => 'x',
                'platforms' => ['facebook'],
                'platform_accounts' => [99],
                'results' => ['like_count' => 10, 'comment_count' => 2, 'share_count' => 1],
                'scheduled_at' => Carbon::parse('2026-02-23 14:00:00'), // Monday
                'created_at' => Carbon::parse('2026-02-23 14:05:00'),
                'updated_at' => Carbon::parse('2026-02-23 14:05:00'),
            ]);
        }

        // One weaker slot should lose
        Post::create([
            'user_id' => $user->id,
            'status' => 'published',
            'title' => 'Weak',
            'content' => 'x',
            'platforms' => ['facebook'],
            'platform_accounts' => [99],
            'results' => ['like_count' => 1],
            'scheduled_at' => Carbon::parse('2026-02-24 09:00:00'), // Tuesday
            'created_at' => Carbon::parse('2026-02-24 09:05:00'),
            'updated_at' => Carbon::parse('2026-02-24 09:05:00'),
        ]);

        $service = new SmartSchedulingService();
        $result = $service->getBestPostingTime([99]);
        $time = Carbon::parse($result['time']);

        $this->assertSame(Carbon::MONDAY, $time->dayOfWeek);
        $this->assertSame(14, $time->hour);
        $this->assertStringContainsString('Mondays at 2 PM', $result['reason']);
    }
}

