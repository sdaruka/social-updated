<?php

namespace App\Services\Social\Actions;

use App\Models\User;
use App\Services\Social\FacebookService;
use App\Traits\SanitizesUtf8;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Two\User as SocialiteUser;

class StoreSocialPagesAction
{
    use SanitizesUtf8;

    public function __construct(
        private readonly ConnectSocialAccountAction $connectSocialAccountAction,
        private readonly FacebookService $facebookService
    ) {
    }

    /**
     * @param array<int, string> $selectedIds
     * @return array{payload: array, status: int}
     */
    public function handle(string $key, array $selectedIds, User $user): array
    {
        try {
            $data = Cache::get("social_temp_{$key}");
        } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {
            Log::warning('storePages: Cache decryption failed, session likely expired', ['key' => $key]);
            return [
                'payload' => ['error' => 'Session expired. Please reconnect your account.'],
                'status' => 400,
            ];
        }

        if (!$data || $data['user_id'] != $user->id) {
            return [
                'payload' => ['error' => 'Session expired'],
                'status' => 400,
            ];
        }

        $provider = $data['provider'];
        $socialAppId = isset($data['social_app_id']) ? (int) $data['social_app_id'] : null;
        $availableItems = $this->buildAvailableItems($data);

        $count = 0;
        $errors = [];
        $subscribedPages = [];

        foreach ($selectedIds as $selectedId) {
            if (!isset($availableItems[$selectedId])) {
                continue;
            }

            $item = $availableItems[$selectedId];
            $socialUser = new SocialiteUser();
            $socialUser->id = $item['id'];
            $socialUser->name = $item['name'];
            $socialUser->avatar = $item['avatar'];

            $metadata = $item['metadata'] ?? [];
            $metadata['type'] = $item['type'];

            $refreshToken = in_array($provider, ['google', 'youtube']) ? ($data['refresh_token'] ?? null) : null;
            $expiresIn = in_array($provider, ['google', 'youtube']) ? ($data['expires_in'] ?? null) : null;

            try {
                $this->connectSocialAccountAction->handle(
                    $user,
                    $item['provider'],
                    $socialUser,
                    $item['token'],
                    $refreshToken,
                    $expiresIn,
                    $metadata,
                    $socialAppId
                );

                // Ensure Meta page webhook subscription for page/IG entries.
                if ($provider === 'facebook') {
                    $pageId = null;
                    if (($item['type'] ?? null) === 'facebook_page') {
                        $pageId = (string) $item['id'];
                    } elseif (($item['type'] ?? null) === 'instagram_business' && !empty($item['metadata']['page_id'])) {
                        $pageId = (string) $item['metadata']['page_id'];
                    }

                    if ($pageId && !isset($subscribedPages[$pageId])) {
                        $subscribeResult = $this->facebookService->subscribePageToWebhooks($pageId, (string) $item['token']);
                        if (!($subscribeResult['success'] ?? false)) {
                            Log::warning("storePages: Failed to subscribe page {$pageId} to webhooks", [
                                'user_id' => $user->id,
                                'page_id' => $pageId,
                                'error' => $subscribeResult['error'] ?? 'unknown',
                            ]);
                        }
                        $subscribedPages[$pageId] = true;
                    }
                }

                $count++;
            } catch (\Throwable $e) {
                Log::error("storePages: Failed to connect {$item['type']} {$item['id']}: " . $e->getMessage());
                $errors[] = $item['name'] . ': ' . $e->getMessage();
            }
        }

        Cache::forget("social_temp_{$key}");

        if ($count === 0 && !empty($errors)) {
            return [
                'payload' => [
                    'success' => false,
                    'message' => 'Failed to connect accounts: ' . implode('; ', $errors),
                ],
                'status' => 422,
            ];
        }

        $message = "{$count} account(s) connected successfully.";
        if (!empty($errors)) {
            $message .= ' Some failed: ' . implode('; ', $errors);
        }

        return [
            'payload' => $this->sanitizeDataUtf8([
                'success' => true,
                'message' => $message,
            ]),
            'status' => 200,
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function buildAvailableItems(array $data): array
    {
        $provider = $data['provider'];
        $rawPages = $data['pages'];
        $availableItems = [];

        if ($provider === 'facebook') {
            foreach ($rawPages as $page) {
                $availableItems[$page['id']] = [
                    'id' => $page['id'],
                    'name' => $page['name'],
                    'avatar' => $page['picture']['data']['url'] ?? null,
                    'token' => $page['access_token'],
                    'type' => 'facebook_page',
                    'provider' => 'facebook',
                ];

                if (isset($page['instagram_business_account'])) {
                    $ig = $page['instagram_business_account'];
                    $availableItems[$ig['id']] = [
                        'id' => $ig['id'],
                        'name' => $ig['username'],
                        'avatar' => $ig['profile_picture_url'] ?? null,
                        'token' => $page['access_token'],
                        'type' => 'instagram_business',
                        'provider' => 'instagram',
                        'metadata' => ['page_id' => $page['id']],
                    ];
                }
            }
        } elseif (in_array($provider, ['google', 'youtube'])) {
            foreach ($rawPages as $page) {
                $availableItems[$page['id']] = [
                    'id' => $page['id'],
                    'name' => $page['snippet']['title'],
                    'avatar' => $page['snippet']['thumbnails']['default']['url'] ?? null,
                    'token' => $data['token'],
                    'type' => 'youtube_channel',
                    'provider' => 'youtube',
                ];
            }
        }

        return $availableItems;
    }
}
