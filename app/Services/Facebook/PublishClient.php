<?php

namespace App\Services\Facebook;

use App\Exceptions\Domain\ThirdPartyApiException;
use App\Models\SocialAccount;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class PublishClient extends BaseFacebookClient
{
    public function createLiveVideo(SocialAccount $account, $title, $description = ''): array
    {
        try {
            $response = Http::post("{$this->baseUrl}/{$this->apiVersion}/{$account->provider_account_id}/live_videos", [
                'access_token' => $account->token,
                'status' => 'LIVE_NOW',
                'title' => $title,
                'description' => $description,
                'stop_on_delete_stream' => true,
            ]);

            if ($response->successful()) {
                return ['success' => true, 'data' => $response->json()];
            }

            throw ThirdPartyApiException::providerFailure(
                'facebook',
                $response->body(),
                'LIVE_VIDEO_INIT_FAILED',
                $response->status(),
                $response->status() >= 500
            );
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function publishToFacebookPage(SocialAccount $account, $message, $mediaFiles = [], $link = null): array
    {
        $pageId = $account->provider_account_id;
        $token = $account->token;
        $endpoint = "{$this->baseUrl}/{$this->apiVersion}/{$pageId}/feed";
        $data = ['access_token' => $token, 'message' => $message];

        try {
            if (empty($mediaFiles)) {
                if ($link) {
                    $data['link'] = $link;
                }
                $response = Http::post($endpoint, $data);
            } elseif (count($mediaFiles) === 1 && $mediaFiles[0]['type'] === 'image') {
                $endpoint = "{$this->baseUrl}/{$this->apiVersion}/{$pageId}/photos";
                $response = Http::attach(
                    'source',
                    file_get_contents($mediaFiles[0]['path']),
                    basename($mediaFiles[0]['path'])
                )->post($endpoint, $data);
            } elseif (count($mediaFiles) === 1 && $mediaFiles[0]['type'] === 'video') {
                $endpoint = "{$this->baseUrl}/{$this->apiVersion}/{$pageId}/videos";
                $videoData = [
                    'access_token' => $token,
                    'description' => $message,
                    'title' => Str::limit($message, 100),
                ];

                $response = Http::timeout(600)->attach(
                    'source',
                    fopen($mediaFiles[0]['path'], 'r'),
                    basename($mediaFiles[0]['path'])
                )->post($endpoint, $videoData);
            } else {
                return $this->publishToFacebookPage($account, $message, [$mediaFiles[0]], $link);
            }

            if ($response->successful()) {
                $json = $response->json();
                $id = $json['id'] ?? $json['post_id'] ?? null;
                $url = "https://www.facebook.com/{$id}";

                if ($id && strpos($id, '_') !== false) {
                    $parts = explode('_', $id);
                    if (count($parts) === 2) {
                        $url = "https://www.facebook.com/{$parts[0]}/posts/{$parts[1]}";
                    }
                }

                try {
                    $permalinkRes = Http::get("{$this->baseUrl}/{$this->apiVersion}/{$id}", [
                        'fields' => 'permalink_url',
                        'access_token' => $token,
                    ]);

                    if ($permalinkRes->successful()) {
                        $fetchedUrl = $permalinkRes->json('permalink_url');
                        if ($fetchedUrl) {
                            $url = $fetchedUrl;
                        }
                    } else {
                        $linkRes = Http::get("{$this->baseUrl}/{$this->apiVersion}/{$id}", [
                            'fields' => 'link',
                            'access_token' => $token,
                        ]);
                        if ($linkRes->successful()) {
                            $fetchedUrl = $linkRes->json('link');
                            if ($fetchedUrl) {
                                $url = $fetchedUrl;
                            }
                        }
                    }
                } catch (Exception $e) {
                    Log::warning("Could not fetch permalink for FB Post {$id}: " . $e->getMessage());
                }

                if (!str_starts_with($url, 'http')) {
                    $url = 'https://www.facebook.com' . (str_starts_with($url, '/') ? '' : '/') . $url;
                }

                return [
                    'success' => true,
                    'data' => [
                        'id' => $id,
                        'url' => $url,
                        'stats' => ['view_count' => 0, 'like_count' => 0, 'comment_count' => 0, 'share_count' => 0],
                    ],
                ];
            }

            throw ThirdPartyApiException::providerFailure(
                'facebook',
                $response->body(),
                'FEED_PUBLISH_FAILED',
                $response->status(),
                $response->status() >= 500
            );
        } catch (Exception $e) {
            Log::error('Facebook Page Publish Error: ' . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function publishReelToFacebookPage(SocialAccount $account, $message, $videoPath): array
    {
        $pageId = $account->provider_account_id;
        $token = $account->token;

        try {
            $initRes = Http::timeout(3600)->post("{$this->baseUrl}/{$this->apiVersion}/{$pageId}/video_reels", [
                'access_token' => $token,
                'upload_phase' => 'start',
            ]);

            if (!$initRes->successful()) {
                return ['success' => false, 'error' => 'Reel Init Failed: ' . $initRes->body()];
            }

            $videoId = $initRes->json('video_id');
            $uploadUrl = $initRes->json('upload_url') ?? "{$this->baseUrl}/{$this->apiVersion}/{$videoId}";
            Log::info("Facebook Reel Upload URL: {$uploadUrl}");

            $videoContent = file_get_contents($videoPath);
            $fileSize = strlen($videoContent);
            $uploadRes = Http::timeout(7200)
                ->withHeaders([
                    'Authorization' => 'OAuth ' . $token,
                    'offset' => '0',
                    'file_size' => (string) $fileSize,
                    'Content-Type' => 'application/octet-stream',
                    'Content-Length' => (string) $fileSize,
                ])
                ->withBody($videoContent, 'application/octet-stream')
                ->post($uploadUrl);

            if (!$uploadRes->successful()) {
                return ['success' => false, 'error' => 'Reel Upload Failed: ' . $uploadRes->body()];
            }

            $publishRes = Http::timeout(3600)->post("{$this->baseUrl}/{$this->apiVersion}/{$pageId}/video_reels", [
                'access_token' => $token,
                'upload_phase' => 'finish',
                'video_id' => $videoId,
                'description' => $message,
                'video_state' => 'PUBLISHED',
            ]);

            if ($publishRes->successful()) {
                return [
                    'success' => true,
                    'data' => [
                        'id' => $videoId,
                        'url' => "https://www.facebook.com/reel/{$videoId}",
                        'stats' => ['view_count' => 0, 'like_count' => 0, 'comment_count' => 0, 'share_count' => 0],
                    ],
                ];
            }

            return ['success' => false, 'error' => 'Reel Publish Failed: ' . $publishRes->body()];
        } catch (Exception $e) {
            Log::error('Facebook Reel Publish Error: ' . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function publishToInstagram(SocialAccount $account, $caption, $mediaFiles = []): array
    {
        $igUserId = $account->provider_account_id;
        $token = $account->token;

        if (empty($mediaFiles)) {
            return ['success' => false, 'error' => 'Instagram requires at least one image or video.'];
        }

        try {
            $media = $mediaFiles[0];
            $containerParams = ['access_token' => $token, 'caption' => $caption];
            if ($media['type'] === 'video') {
                $containerParams['media_type'] = 'REELS';
                $containerParams['video_url'] = $media['url'];
            } else {
                $containerParams['image_url'] = $media['url'];
            }

            $response = Http::timeout(3600)->post("{$this->baseUrl}/{$this->apiVersion}/{$igUserId}/media", $containerParams);
            if (!$response->successful()) {
                Log::error('Instagram Service: Container Init Failed', ['body' => $response->body()]);
                return ['success' => false, 'error' => 'Container Init Failed: ' . $response->body()];
            }

            $containerId = $response->json('id');
            if ($media['type'] === 'video') {
                $attempts = 0;
                $maxAttempts = 15;
                $isReady = false;

                while ($attempts < $maxAttempts) {
                    sleep(6);
                    $attempts++;
                    $statusRes = Http::timeout(300)->get("{$this->baseUrl}/{$this->apiVersion}/{$containerId}", [
                        'fields' => 'status_code,status',
                        'access_token' => $token,
                    ]);

                    $status = $statusRes->json('status_code');
                    if ($status === 'FINISHED') {
                        $isReady = true;
                        break;
                    }
                    if ($status === 'ERROR') {
                        $reason = $statusRes->json('status') ?? 'Unknown Error';
                        return ['success' => false, 'error' => "Instagram Processing Failed: {$reason}"];
                    }
                }

                if (!$isReady) {
                    return ['success' => false, 'error' => 'Video processing timed out after 90 seconds.'];
                }
            }

            $publishResponse = Http::timeout(3600)->post("{$this->baseUrl}/{$this->apiVersion}/{$igUserId}/media_publish", [
                'access_token' => $token,
                'creation_id' => $containerId,
            ]);

            if ($publishResponse->successful()) {
                $publishedId = $publishResponse->json('id');
                $finalUrl = 'https://instagram.com';

                try {
                    sleep(2);
                    $mediaRes = Http::get("{$this->baseUrl}/{$this->apiVersion}/{$publishedId}", [
                        'fields' => 'permalink,shortcode',
                        'access_token' => $token,
                    ]);
                    if ($mediaRes->successful()) {
                        $data = $mediaRes->json();
                        if (!empty($data['permalink'])) {
                            $finalUrl = $data['permalink'];
                        } elseif (!empty($data['shortcode'])) {
                            $typePath = ($media['type'] === 'video') ? 'reel' : 'p';
                            $finalUrl = "https://www.instagram.com/{$typePath}/{$data['shortcode']}/";
                        }
                    }
                } catch (Exception $e) {
                }

                return [
                    'success' => true,
                    'data' => [
                        'id' => $publishedId,
                        'url' => $finalUrl,
                        'stats' => [
                            'view_count' => 0,
                            'like_count' => 0,
                            'comment_count' => 0,
                            'share_count' => 0,
                            'updated_at' => now()->toDateTimeString(),
                        ],
                    ],
                ];
            }

            return ['success' => false, 'error' => 'Instagram Publish Failed: ' . ($publishResponse->body() ?? 'Unknown response')];
        } catch (Exception $e) {
            Log::error('Instagram Service: Exception: ' . $e->getMessage());
            return ['success' => false, 'error' => 'Instagram Exception: ' . $e->getMessage()];
        }
    }

    public function deletePost(SocialAccount $account, $postId): array
    {
        $endpoint = "{$this->baseUrl}/{$this->apiVersion}/{$postId}?access_token={$account->token}";
        $response = Http::delete($endpoint);

        if ($response->successful()) {
            return ['success' => true];
        }

        if ($response->status() === 404 || ($response->json('error.code') ?? 0) == 100) {
            return ['success' => true, 'message' => 'Post already deleted'];
        }

        return ['success' => false, 'error' => $response->body()];
    }
}
