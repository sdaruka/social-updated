<?php

namespace App\Jobs;

use App\Models\Conversation;
use App\Models\SocialAccount;
use App\Services\FacebookService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class RefreshConversationAvatars implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 1;
    public $timeout = 120;

    /**
     * Execute the job.
     * 
     * Finds conversations with expired or missing Facebook/Instagram profile picture URLs
     * and refreshes them using the Facebook Graph API.
     */
    public function handle(FacebookService $facebookService): void
    {
        Log::info('RefreshConversationAvatars: Starting avatar refresh cycle');

        // Get conversations with Facebook/Instagram CDN avatar URLs that may have expired
        $conversations = Conversation::whereNotNull('participant_avatar')
            ->whereNotNull('participant_id')
            ->where(function ($query) {
                $query->where('participant_avatar', 'like', '%fbcdn.net%')
                    ->orWhere('participant_avatar', 'like', '%fbsbx.com%')
                    ->orWhere('participant_avatar', 'like', '%cdninstagram.com%');
            })
            ->whereIn('platform', ['facebook', 'instagram'])
            ->get();

        if ($conversations->isEmpty()) {
            Log::info('RefreshConversationAvatars: No conversations with FB/IG CDN avatars found');
            return;
        }

        $refreshed = 0;
        $failed = 0;
        $skipped = 0;

        /** @var Conversation $conversation */
        foreach ($conversations as $conversation) {
            try {
                // Check if the current URL is still valid (HEAD request to avoid downloading the image)
                $isExpired = $this->isUrlExpired($conversation->participant_avatar);

                if (!$isExpired) {
                    $skipped++;
                    continue;
                }

                // Get the social account to use its page token
                $socialAccount = $conversation->socialAccount;
                if (!$socialAccount || !$socialAccount->token) {
                    Log::warning("RefreshConversationAvatars: No valid social account for conversation #{$conversation->id}");
                    $skipped++;
                    continue;
                }

                // Fetch fresh profile picture from Facebook Graph API
                $profile = $facebookService->getUserProfile(
                    $conversation->participant_id,
                    $socialAccount->token
                );

                if ($profile && isset($profile['profile_pic'])) {
                    $conversation->update([
                        'participant_avatar' => $profile['profile_pic']
                    ]);
                    $refreshed++;
                    Log::info("RefreshConversationAvatars: Refreshed avatar for conversation #{$conversation->id} ({$conversation->participant_name})");
                } else {
                    $failed++;
                    Log::warning("RefreshConversationAvatars: Could not fetch profile for PSID {$conversation->participant_id}");
                }

                // Rate limiting: avoid hitting Facebook API too fast
                usleep(200000); // 200ms delay between requests

            } catch (\Exception $e) {
                $failed++;
                Log::warning("RefreshConversationAvatars: Error refreshing conversation #{$conversation->id}: " . $e->getMessage());
            }
        }

        Log::info("RefreshConversationAvatars: Completed. Refreshed: {$refreshed}, Failed: {$failed}, Skipped (still valid): {$skipped}");
    }

    /**
     * Check if a URL has expired by making a lightweight HEAD request.
     */
    private function isUrlExpired(string $url): bool
    {
        try {
            // Check for expiration timestamp in URL (Facebook uses 'ext' parameter)
            if (preg_match('/[&?]ext=(\d+)/', $url, $matches)) {
                $expiresAt = (int) $matches[1];
                // If the URL expires within the next hour, consider it expired
                if ($expiresAt < (time() + 3600)) {
                    return true;
                }
                return false;
            }

            // Fallback: HEAD request to check if URL is still accessible
            $response = Http::timeout(5)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (compatible; PublioBot/1.0)',
                ])
                ->head($url);

            return $response->failed();
        } catch (\Exception $e) {
            // If we can't check, assume expired
            return true;
        }
    }
}
