<?php

namespace App\Services\Analytics\Actions;

use App\Models\Post;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DetermineBestPostTimeAction
{
    /**
     * Determine the best posting times for a user based on historical engagement.
     * 
     * @param User $user
     * @param string|null $platform Filter by platform
     * @return array
     */
    public function execute(User $user, ?string $platform = null): array
    {
        // 1. Fetch published posts with engagement data
        $posts = $user->posts()
            ->where('status', 'published')
            ->whereNotNull('scheduled_at')
            ->when($platform, function ($query) use ($platform) {
                $query->whereJsonContains('platforms', $platform);
            })
            ->get();

        if ($posts->isEmpty()) {
            return $this->getDefaultSuggestions();
        }

        $engagementMap = [];

        foreach ($posts as $post) {
            $time = $post->scheduled_at;
            $dayOfWeek = $time->dayOfWeek; // 0 (Sunday) to 6 (Saturday)
            $hour = $time->hour;

            // Simple engagement metric: weighted sum of likes, comments, shares
            $stats = $post->results['stats'] ?? [];
            $score = ($stats['like_count'] ?? 0) * 1 +
                ($stats['comment_count'] ?? 0) * 2 +
                ($stats['share_count'] ?? 0) * 3 +
                ($stats['view_count'] ?? 0) * 0.1;

            $key = "{$dayOfWeek}_{$hour}";
            $engagementMap[$key] = ($engagementMap[$key] ?? 0) + $score;
        }

        // 2. Sort by engagement score
        arsort($engagementMap);

        // 3. Take top 3 slots
        $suggestions = [];
        $count = 0;
        foreach ($engagementMap as $key => $score) {
            if ($count >= 3)
                break;

            [$day, $hour] = explode('_', $key);
            $suggestions[] = [
                'day' => (int) $day,
                'hour' => (int) $hour,
                'score' => $score,
                'label' => $this->formatLabel($day, $hour)
            ];
            $count++;
        }

        // 4. Fill with defaults if not enough data
        if (count($suggestions) < 3) {
            $suggestions = array_merge($suggestions, $this->getDefaultSuggestions(3 - count($suggestions)));
        }

        return [
            'success' => true,
            'suggestions' => $suggestions
        ];
    }

    protected function formatLabel($day, $hour): string
    {
        $days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        $time = Carbon::createFromTime($hour, 0)->format('g A');
        return "{$days[$day]} at {$time}";
    }

    protected function getDefaultSuggestions(int $count = 3): array
    {
        $defaults = [
            ['day' => 1, 'hour' => 9, 'label' => 'Monday at 9 AM'],
            ['day' => 3, 'hour' => 12, 'label' => 'Wednesday at 12 PM'],
            ['day' => 5, 'hour' => 17, 'label' => 'Friday at 5 PM'],
        ];

        return array_slice($defaults, 0, $count);
    }
}
