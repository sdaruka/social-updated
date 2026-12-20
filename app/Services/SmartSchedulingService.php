<?php

namespace App\Services;

use App\Models\Post;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class SmartSchedulingService
{
    /**
     * Calculate the best posting time based on historical engagement.
     *
     * @param array $accountIds List of SocialAccount IDs to analyze
     * @return array ['time' => string (ISO8601), 'reason' => string]
     */
    public function getBestPostingTime(array $accountIds): array
    {
        // 1. Fetch relevant posts
        // We look for posts that include AT LEAST one of the target accounts
        // json_contains might be slow on large datasets, but strictly correct.
        // For simplicity/speed on typical project sizes, we filter in PHP or use simple strict query if possible.
        // Given 'platform_accounts' is JSON array of IDs: ["1", "5"]
        
        $posts = Post::where('status', 'published')
            ->whereNotNull('results')
            ->orderBy('created_at', 'desc')
            ->take(100) // Analyze last 100 posts for relevance
            ->get();

        $heatmap = []; // [day_of_week][hour] => [total_score, count]

        // Initialize heatmap
        for ($d = 0; $d < 7; $d++) {
            for ($h = 0; $h < 24; $h++) {
                $heatmap[$d][$h] = ['score' => 0, 'count' => 0];
            }
        }

        $dataPoints = 0;

        foreach ($posts as $post) {
            // Check if post belongs to one of our requested accounts
            $postAccountIds = $post->platform_accounts ?? [];
            if (empty(array_intersect($accountIds, $postAccountIds))) {
                continue;
            }

            $publishedAt = $post->created_at; // Fallback
            // Try to find actual publish time from results if available (omitted for speed, using created_at/scheduled_at usually close enough for "best time" patterns)
            if ($post->scheduled_at) {
                $publishedAt = $post->scheduled_at;
            }

            $day = $publishedAt->dayOfWeek; // 0 (Sunday) - 6 (Saturday)
            $hour = $publishedAt->hour; // 0-23

            $score = $this->calculateEngagementScore($post);
            
            if ($score > 0) {
                $heatmap[$day][$hour]['score'] += $score;
                $heatmap[$day][$hour]['count']++;
                $dataPoints++;
            }
        }

        if ($dataPoints < 5) {
            return [
                'time' => Carbon::now()->addHours(1)->setMinute(0)->setSecond(0)->toIso8601String(),
                'reason' => 'Not enough data yet. Suggested default time.'
            ];
        }

        // Find best slot
        $bestSlot = ['day' => 0, 'hour' => 9, 'avg_score' => -1];

        foreach ($heatmap as $d => $hours) {
            foreach ($hours as $h => $data) {
                if ($data['count'] > 0) {
                    $avg = $data['score'] / $data['count'];
                    if ($avg > $bestSlot['avg_score']) {
                        $bestSlot = [
                            'day' => $d,
                            'hour' => $h,
                            'avg_score' => $avg
                        ];
                    }
                }
            }
        }

        // Calculate next occurrence
        $now = Carbon::now();
        $nextDate = Carbon::now();
        
        // Advance to next occurrence of that day
        while ($nextDate->dayOfWeek !== $bestSlot['day']) {
            $nextDate->addDay();
        }
        
        // Set time
        $nextDate->setHour($bestSlot['hour'])->setMinute(0)->setSecond(0);

        // If today is the day but hour has passed, move to next week
        if ($nextDate->isPast()) {
           $nextDate->addWeek();
        }

        $days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        $dayName = $days[$bestSlot['day']];
        $formattedTime = $nextDate->format('g A');

        return [
            'time' => $nextDate->toIso8601String(),
            'reason' => "Best historical engagement on {$dayName}s at {$formattedTime}."
        ];
    }

    private function calculateEngagementScore(Post $post): float
    {
        $score = 0;
        $results = $post->results ?? [];

        // Recursive iterator to find stats
        array_walk_recursive($results, function ($value, $key) use (&$score) {
            if ($key === 'view_count') $score += ($value * 1); // 1 point per view
            if ($key === 'like_count') $score += ($value * 5); // 5 points per like
            if ($key === 'comment_count') $score += ($value * 10); // 10 points per comment
            if ($key === 'share_count') $score += ($value * 15); // 15 points per share
        });

        return $score;
    }
}
