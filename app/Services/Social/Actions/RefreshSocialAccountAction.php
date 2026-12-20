<?php

namespace App\Services\Social\Actions;

use App\Exceptions\Domain\ThirdPartyApiException;
use App\Models\SocialAccount;
use App\Services\Facebook\StatsClient as FacebookStatsClient;
use App\Services\Social\TikTokService;
use App\Services\Social\YouTubeService;
use App\Services\Social\LinkedIn\LinkedInService;
use App\Services\Social\Pinterest\PinterestService;
use App\Services\Social\X\XService;
use App\Traits\SanitizesUtf8;

class RefreshSocialAccountAction
{
    use SanitizesUtf8;

    public function __construct(
        private readonly FacebookStatsClient $facebookStatsClient,
        private readonly YouTubeService $youtubeService,
        private readonly TikTokService $tiktokService,
        private readonly LinkedInService $linkedinService,
        private readonly PinterestService $pinterestService,
        private readonly XService $xService
    ) {
    }

    /**
     * @return array{success: bool, message: string, stats?: array, error_code?: string, status?: int}
     */
    public function handle(SocialAccount $socialAccount): array
    {
        try {
            $response = [];
            $metadata = $socialAccount->metadata ?? [];
            $type = $metadata['type'] ?? null;

            if ($socialAccount->provider === 'facebook' || $socialAccount->provider === 'instagram') {
                $response = $type === 'instagram_business'
                    ? $this->facebookStatsClient->getInstagramUserStats($socialAccount)
                    : $this->facebookStatsClient->getPageStats($socialAccount);
            } elseif ($socialAccount->provider === 'youtube' || $socialAccount->provider === 'google') {
                $response = $this->youtubeService->getChannelStats($socialAccount);
            } elseif ($socialAccount->provider === 'tiktok') {
                $response = $this->tiktokService->getUserStats($socialAccount);
            } elseif ($socialAccount->provider === 'linkedin') {
                $profile = $this->linkedinService->getProfile($socialAccount);
                $response = ['success' => true, 'data' => $profile];
            } elseif ($socialAccount->provider === 'pinterest') {
                $profile = $this->pinterestService->getProfile($socialAccount);
                $response = ['success' => true, 'data' => $profile];
            } elseif ($socialAccount->provider === 'twitter') {
                $profile = $this->xService->getProfile($socialAccount);
                $response = ['success' => true, 'data' => $profile];
            }

            if (empty($response) || !($response['success'] ?? false)) {
                $error = (string) ($response['error'] ?? 'Unknown platform error');
                throw ThirdPartyApiException::providerFailure(
                    (string) $socialAccount->provider,
                    $error,
                    'THIRD_PARTY_API_FAILED',
                    502,
                    true,
                    ['account_id' => $socialAccount->id]
                );
            }

            $data = $response['data'] ?? [];
            if (empty($data)) {
                throw ThirdPartyApiException::providerFailure(
                    (string) $socialAccount->provider,
                    "No data received from {$socialAccount->provider}",
                    'THIRD_PARTY_EMPTY_RESPONSE',
                    502,
                    true,
                    ['account_id' => $socialAccount->id]
                );
            }

            $normalized = [
                'updated_at' => now()->toDateTimeString(),
            ];

            if ($socialAccount->provider === 'facebook' || $socialAccount->provider === 'instagram') {
                if ($type === 'instagram_business') {
                    $normalized['follower_count'] = (int) ($data['followers_count'] ?? 0);
                    $normalized['media_count'] = (int) ($data['media_count'] ?? 0);
                } else {
                    $normalized['follower_count'] = (int) ($data['fan_count'] ?? $data['followers_count'] ?? 0);
                }
            } elseif ($socialAccount->provider === 'youtube' || $socialAccount->provider === 'google') {
                $normalized['follower_count'] = (int) ($data['statistics']['subscriberCount'] ?? 0);
                $normalized['view_count'] = (int) ($data['statistics']['viewCount'] ?? 0);
                $normalized['video_count'] = (int) ($data['statistics']['videoCount'] ?? 0);
            } elseif ($socialAccount->provider === 'tiktok') {
                $normalized['follower_count'] = (int) ($data['follower_count'] ?? 0);
                $normalized['following_count'] = (int) ($data['following_count'] ?? 0);
                $normalized['likes_count'] = (int) ($data['likes_count'] ?? 0);
                $normalized['username'] = $data['username'] ?? null;
            } elseif ($socialAccount->provider === 'linkedin') {
                // LinkedIn profile has no direct follower count in basic 'me' response
                $normalized['follower_count'] = (int) ($socialAccount->follower_count ?? 0);
            } elseif ($socialAccount->provider === 'pinterest') {
                $normalized['follower_count'] = (int) ($data['follower_count'] ?? 0);
            } elseif ($socialAccount->provider === 'twitter') {
                $normalized['follower_count'] = (int) ($data['public_metrics']['followers_count'] ?? 0);
                $normalized['following_count'] = (int) ($data['public_metrics']['following_count'] ?? 0);
                $normalized['tweet_count'] = (int) ($data['public_metrics']['tweet_count'] ?? 0);
            }

            $stats = $metadata['stats'] ?? [];
            $oldFollowers = $stats['follower_count'] ?? 0;
            $newFollowers = $normalized['follower_count'] ?? $oldFollowers;
            $normalized['follower_delta'] = $newFollowers - $oldFollowers;
            $metadata['stats'] = array_merge($stats, $normalized);

            $freshAvatar = $data['picture']['data']['url'] ?? $data['avatar'] ?? $data['avatar_url'] ?? $data['snippet']['thumbnails']['default']['url'] ?? null;
            $freshName = $data['name'] ?? $data['display_name'] ?? $data['username'] ?? $data['snippet']['title'] ?? null;

            if ($freshAvatar) {
                $socialAccount->avatar = $freshAvatar;
            }
            if ($freshName) {
                $socialAccount->name = $this->scrubUtf8($freshName);
            }

            $socialAccount->metadata = $this->sanitizeDataUtf8($metadata);
            $socialAccount->save();

            return [
                'success' => true,
                'message' => 'Stats updated',
                'stats' => $socialAccount->metadata['stats'] ?? [],
                'status' => 200,
            ];
        } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {
            $socialAccount->update(['is_active' => false]);
            return [
                'success' => false,
                'message' => 'Session expired (Security Key Change). Please Reconnect.',
                'error_code' => 'DECRYPT_FAIL',
                'status' => 422,
            ];
        } catch (ThirdPartyApiException $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
                'error_code' => $e->errorCode(),
                'provider' => $e->provider(),
                'retryable' => $e->retryable(),
                'status' => $e->status(),
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'message' => 'Failed to refresh stats: ' . $e->getMessage(),
                'status' => 500,
            ];
        }
    }
}

