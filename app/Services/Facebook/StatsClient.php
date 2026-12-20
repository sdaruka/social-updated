<?php

namespace App\Services\Facebook;

use App\Exceptions\Domain\ThirdPartyApiException;
use App\Models\SocialAccount;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class StatsClient extends BaseFacebookClient
{
    public function getPageStats(SocialAccount $account): array
    {
        try {
            $response = Http::timeout(60)->get("{$this->baseUrl}/{$this->apiVersion}/{$account->provider_account_id}", [
                'access_token' => $account->token,
                'fields' => 'fan_count,followers_count,name,picture',
            ]);

            if ($response->successful()) {
                return ['success' => true, 'data' => $response->json()];
            }

            throw ThirdPartyApiException::providerFailure(
                'facebook',
                $response->body(),
                'PAGE_STATS_FAILED',
                $response->status(),
                $response->status() >= 500
            );
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function getInstagramUserStats(SocialAccount $account): array
    {
        $metadata = $account->metadata ?? [];
        $type = $metadata['type'] ?? null;

        if ($account->provider === 'instagram' && $type !== 'instagram_business') {
            try {
                $response = Http::timeout(60)->get('https://graph.instagram.com/me', [
                    'access_token' => $account->token,
                    'fields' => 'account_type,media_count,username',
                ]);

                if ($response->successful()) {
                    $data = $response->json();
                    return [
                        'success' => true,
                        'data' => [
                            'username' => $data['username'],
                            'media_count' => $data['media_count'] ?? 0,
                            'followers_count' => 0,
                            'profile_picture_url' => null,
                        ],
                    ];
                }

                throw ThirdPartyApiException::providerFailure(
                    'instagram',
                    $response->body(),
                    'IG_BASIC_STATS_FAILED',
                    $response->status(),
                    $response->status() >= 500
                );
            } catch (Exception $e) {
                return ['success' => false, 'error' => $e->getMessage()];
            }
        }

        try {
            $response = Http::timeout(60)->get("{$this->baseUrl}/{$this->apiVersion}/{$account->provider_account_id}", [
                'access_token' => $account->token,
                'fields' => 'followers_count,media_count,username,profile_picture_url,biography,website',
            ]);

            if ($response->successful()) {
                $data = $response->json();
                return [
                    'success' => true,
                    'data' => [
                        'username' => $data['username'] ?? null,
                        'followers_count' => $data['followers_count'] ?? 0,
                        'media_count' => $data['media_count'] ?? 0,
                        'avatar' => $data['profile_picture_url'] ?? null,
                        'biography' => $data['biography'] ?? null,
                        'website' => $data['website'] ?? null,
                    ],
                ];
            }

            throw ThirdPartyApiException::providerFailure(
                'instagram',
                $response->body(),
                'IG_BUSINESS_STATS_FAILED',
                $response->status(),
                $response->status() >= 500
            );
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function getPostStats(SocialAccount $account, $postId): array
    {
        $response = Http::timeout(60)->get("{$this->baseUrl}/{$this->apiVersion}/{$postId}", [
            'access_token' => $account->token,
            'fields' => 'likes.summary(true),comments.summary(true)',
        ]);

        if ($response->successful()) {
            $data = $response->json();
            $viewCount = 0;
            $shareCount = 0;
            $permalinkUrl = null;

            $riskyFields = [
                'views',
                'video_view_count',
                'play_count',
                'shares',
                'object_id',
                'post_impressions_unique',
                'post_video_view_time',
                'permalink_url',
                'link',
            ];

            foreach ($riskyFields as $field) {
                try {
                    $fieldRes = Http::get("{$this->baseUrl}/{$this->apiVersion}/{$postId}", [
                        'access_token' => $account->token,
                        'fields' => $field,
                    ]);

                    if ($fieldRes->successful()) {
                        $fData = $fieldRes->json();
                        if ($field === 'shares') {
                            $shareCount = $fData['shares']['count'] ?? 0;
                        }
                        if ($field === 'permalink_url' || $field === 'link') {
                            $permalinkUrl = $fData[$field] ?? $permalinkUrl;
                        }
                        if (in_array($field, ['views', 'video_view_count', 'play_count', 'post_impressions_unique'], true)) {
                            $viewCount = max($viewCount, (int) ($fData[$field] ?? 0));
                        }
                    }
                } catch (Exception $e) {
                }
            }

            try {
                $insightsRes = Http::get("{$this->baseUrl}/{$this->apiVersion}/{$postId}/video_insights", [
                    'access_token' => $account->token,
                    'metric' => 'total_video_plays,total_video_replays',
                ]);
                if ($insightsRes->successful()) {
                    $iData = $insightsRes->json('data') ?? [];
                    foreach ($iData as $metric) {
                        if (($metric['name'] ?? null) === 'total_video_plays') {
                            $viewCount = max($viewCount, array_sum(array_column($metric['values'] ?? [], 'value')));
                        }
                    }
                }
            } catch (Exception $e) {
            }

            $url = $permalinkUrl;
            if ($url && !str_starts_with($url, 'http')) {
                $url = 'https://www.facebook.com' . (str_starts_with($url, '/') ? '' : '/') . $url;
            }

            return [
                'success' => true,
                'data' => [
                    'view_count' => $viewCount,
                    'like_count' => $data['likes']['summary']['total_count'] ?? 0,
                    'comment_count' => $data['comments']['summary']['total_count'] ?? 0,
                    'share_count' => $shareCount,
                    'permalink' => $url ?? '',
                    'updated_at' => now()->toDateTimeString(),
                ],
            ];
        }

        $error = $response->json('error');
        $msg = $error['message'] ?? 'Unknown error';
        $code = $error['code'] ?? 0;

        if ($code == 100 || $code == 10 || str_contains($msg, 'Object with ID') || str_contains($msg, 'does not exist')) {
            Log::warning("Facebook Stats: Object {$postId} not found or inaccessible for account {$account->id}. Message: {$msg}");
            return ['success' => false, 'error' => 'object_not_found', 'message' => $msg];
        }

        Log::error("Facebook Stats Failed for {$postId}: " . $response->body());
        return ['success' => false, 'error' => $response->body()];
    }

    public function getInstagramStats(SocialAccount $account, $mediaId): array
    {
        $token = $account->token;
        $endpoint = "{$this->baseUrl}/{$this->apiVersion}/{$mediaId}";

        try {
            $likes = 0;
            $comments = 0;
            $mediaType = 'IMAGE';

            foreach (['like_count', 'comments_count', 'media_product_type'] as $field) {
                try {
                    $fieldRes = Http::get($endpoint, [
                        'access_token' => $token,
                        'fields' => $field,
                    ]);
                    if ($fieldRes->successful()) {
                        $fData = $fieldRes->json();
                        if ($field === 'like_count') {
                            $likes = $fData['like_count'] ?? 0;
                        }
                        if ($field === 'comments_count') {
                            $comments = $fData['comments_count'] ?? 0;
                        }
                        if ($field === 'media_product_type') {
                            $mediaType = $fData['media_product_type'] ?? 'IMAGE';
                        }
                    }
                } catch (Exception $e) {
                }
            }

            $viewCount = 0;
            $replays = 0;
            $metricsList = ['reach', 'plays', 'clips_replays_count', 'impressions', 'total_interactions', 'video_views', 'saved', 'shares'];

            foreach (['lifetime', 'day', 'days_28'] as $period) {
                foreach ($metricsList as $metric) {
                    try {
                        $insightsRes = Http::timeout(20)->get("{$endpoint}/insights", [
                            'access_token' => $token,
                            'metric' => $metric,
                            'period' => $period,
                        ]);

                        if ($insightsRes->successful()) {
                            $iData = $insightsRes->json('data.0.values.0.value') ?? 0;
                            if (is_array($iData)) {
                                $iData = array_sum($iData);
                            }

                            $val = (int) $iData;
                            if ($val > 0) {
                                if ($metric === 'clips_replays_count') {
                                    $replays = $val;
                                }
                                if (in_array($metric, ['reach', 'plays', 'video_views', 'impressions'], true)) {
                                    $viewCount = max($viewCount, $val);
                                }
                            }
                        }
                    } catch (Exception $e) {
                    }
                }

                if ($viewCount > 0 && $period === 'lifetime') {
                    break;
                }
            }

            return [
                'success' => true,
                'data' => [
                    'view_count' => $viewCount,
                    'like_count' => $likes,
                    'comment_count' => $comments,
                    'share_count' => 0,
                    'media_product_type' => $mediaType,
                    'extra_metrics' => ['replays' => $replays],
                ],
            ];
        } catch (Exception $e) {
            Log::error("Instagram Stats Exception for {$mediaId}: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function getDemographics(SocialAccount $account): array
    {
        $token = $account->token;
        $id = $account->provider_account_id;

        try {
            if ($account->provider === 'facebook') {
                $response = Http::timeout(60)->get("{$this->baseUrl}/{$this->apiVersion}/{$id}/insights", [
                    'metric' => 'page_fans_gender_age,page_fans_country',
                    'access_token' => $token,
                    'period' => 'lifetime',
                ]);
            } else {
                $response = Http::timeout(60)->get("{$this->baseUrl}/{$this->apiVersion}/{$id}/insights", [
                    'metric' => 'audience_gender_age,audience_country',
                    'access_token' => $token,
                    'period' => 'lifetime',
                ]);
            }

            if ($response->successful()) {
                $data = $response->json('data') ?? [];
                $formatted = [];

                foreach ($data as $metric) {
                    $name = $metric['name'] ?? '';
                    $values = $metric['values'][0]['value'] ?? [];
                    if (str_contains($name, 'gender_age')) {
                        $formatted['gender_age'] = $values;
                    } elseif (str_contains($name, 'country')) {
                        $formatted['country'] = $values;
                    }
                }

                return ['success' => true, 'data' => $formatted];
            }

            return ['success' => false, 'error' => $response->body()];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}
