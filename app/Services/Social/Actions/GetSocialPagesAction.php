<?php

namespace App\Services\Social\Actions;

use App\Traits\SanitizesUtf8;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class GetSocialPagesAction
{
    use SanitizesUtf8;

    /**
     * @return array{payload: array, status: int}
     */
    public function handle(string $key, int $userId): array
    {
        try {
            $data = Cache::get("social_temp_{$key}");
        } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {
            Log::warning('getPages: Cache decryption failed, session likely expired', ['key' => $key]);
            return [
                'payload' => ['error' => 'Session expired. Please reconnect your account.'],
                'status' => 400,
            ];
        }

        if (!$data || $data['user_id'] != $userId) {
            return [
                'payload' => ['error' => 'Session expired or invalid'],
                'status' => 400,
            ];
        }

        $formatted = [];
        if ($data['provider'] === 'facebook') {
            foreach ($data['pages'] as $page) {
                $formatted[] = [
                    'id' => $page['id'],
                    'name' => $page['name'],
                    'avatar' => $page['picture']['data']['url'] ?? null,
                    'type' => 'facebook_page',
                    'provider' => 'facebook',
                ];

                if (isset($page['instagram_business_account'])) {
                    $ig = $page['instagram_business_account'];
                    $formatted[] = [
                        'id' => $ig['id'],
                        'name' => $ig['username'],
                        'avatar' => $ig['profile_picture_url'] ?? null,
                        'type' => 'instagram_business',
                        'provider' => 'instagram',
                    ];
                }
            }
        } elseif (in_array($data['provider'], ['google', 'youtube'])) {
            foreach ($data['pages'] as $page) {
                $formatted[] = [
                    'id' => $page['id'],
                    'name' => $page['snippet']['title'],
                    'avatar' => $page['snippet']['thumbnails']['default']['url'] ?? null,
                    'type' => 'youtube_channel',
                    'provider' => 'youtube',
                ];
            }
        }

        return [
            'payload' => $this->sanitizeDataUtf8([
                'pages' => $formatted,
                'provider' => $data['provider'],
            ]),
            'status' => 200,
        ];
    }
}
