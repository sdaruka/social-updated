<?php

namespace App\Services\Facebook;

use App\Models\SocialAccount;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MediaClient extends BaseFacebookClient
{
    public function getFacebookPageMedia(SocialAccount $account, $limit = 20): array
    {
        $pageId = $account->provider_account_id;
        $endpoint = "{$this->baseUrl}/{$this->apiVersion}/{$pageId}/posts";

        try {
            $response = $this->getWithPagination($endpoint, [
                'access_token' => $account->token,
                'fields' => 'id,message,created_time,full_picture,attachments{media,type,url},permalink_url',
                'limit' => $limit,
            ]);

            if ($response->successful()) {
                $posts = $response->json('data') ?? [];
                $media = [];

                foreach ($posts as $post) {
                    $attachments = $post['attachments']['data'] ?? [];
                    if (empty($attachments)) {
                        continue;
                    }

                    $foundMedia = null;
                    foreach ($attachments as $att) {
                        $type = $att['type'] ?? '';
                        $isPhoto = in_array($type, ['photo', 'new_album', 'profile_media', 'cover_photo', 'added_photos'], true);
                        $isVideo = in_array($type, ['video', 'video_inline', 'video_direct_response', 'video_autoplay', 'reel', 'video_share_target'], true);
                        if ($isVideo || $isPhoto) {
                            $foundMedia = [
                                'isVideo' => $isVideo,
                                'thumb' => $att['media']['image']['src'] ?? '',
                            ];
                            if ($isVideo) {
                                break;
                            }
                        }
                    }

                    if ($foundMedia) {
                        $media[] = [
                            'id' => $post['id'],
                            'caption' => $post['message'] ?? '',
                            'media_type' => $foundMedia['isVideo'] ? 'VIDEO' : 'IMAGE',
                            'media_url' => $foundMedia['thumb'],
                            'thumbnail_url' => $foundMedia['thumb'],
                            'permalink' => $post['permalink_url'] ?? '',
                            'timestamp' => $post['created_time'] ?? '',
                            'media_product_type' => 'FEED',
                        ];
                    }
                }

                return ['success' => true, 'data' => $media];
            }

            return ['success' => false, 'error' => $response->body()];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function getInstagramMedia(SocialAccount $account, $limit = 20): array
    {
        $igUserId = $account->provider_account_id;
        $baseUrl = "{$this->baseUrl}/{$this->apiVersion}";
        $type = $account->metadata['type'] ?? null;

        if ($account->provider === 'instagram' && $type !== 'instagram_business') {
            $baseUrl = 'https://graph.instagram.com';
        }

        $endpoint = "{$baseUrl}/{$igUserId}/media";

        try {
            $response = $this->getWithPagination($endpoint, [
                'access_token' => $account->token,
                'fields' => 'id,caption,media_type,media_url,thumbnail_url,permalink,timestamp,is_audio_muted,children{id,media_type,media_url,thumbnail_url}',
                'limit' => $limit,
            ]);

            if ($response->successful()) {
                return ['success' => true, 'data' => $response->json('data')];
            }

            return ['success' => false, 'error' => $response->body()];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function getMediaDetails(SocialAccount $account, $mediaId): array
    {
        $endpoint = "{$this->baseUrl}/{$this->apiVersion}/{$mediaId}";

        try {
            $fields = ($account->provider === 'instagram')
                ? 'id,media_type,media_url,video_url,thumbnail_url,caption,permalink,timestamp,media_product_type'
                : 'id,message,permalink_url,created_time,attachments{media,type,target}';

            $response = Http::get($endpoint, [
                'access_token' => $account->token,
                'fields' => $fields,
            ]);

            if (!$response->successful()) {
                return ['success' => false, 'error' => $response->body()];
            }

            $data = $response->json();

            if ($account->provider === 'facebook' && !isset($data['media_type']) && isset($data['attachments']['data'][0])) {
                $attachments = $data['attachments']['data'] ?? [];
                $sourceUrl = null;
                $isVideo = false;
                $thumbUrl = '';

                foreach ($attachments as $att) {
                    $fbType = $att['type'] ?? '';
                    $isVideo = str_contains($fbType, 'video') || str_contains($fbType, 'reel');
                    $targetId = $att['target']['id'] ?? null;
                    $sourceUrl = null;

                    if ($isVideo && $targetId) {
                        try {
                            $videoRes = Http::get("{$this->baseUrl}/{$this->apiVersion}/{$targetId}", [
                                'fields' => 'id',
                                'access_token' => $account->token,
                            ]);

                            if ($videoRes->successful()) {
                                $vFormat = [];
                                foreach (['source', 'playable_url', 'file_url', 'format', 'is_playable'] as $field) {
                                    try {
                                        $fieldRes = Http::get("{$this->baseUrl}/{$this->apiVersion}/{$targetId}", [
                                            'fields' => $field,
                                            'access_token' => $account->token,
                                        ]);

                                        if ($fieldRes->successful()) {
                                            $fData = $fieldRes->json();
                                            if (in_array($field, ['playable_url', 'source', 'file_url'], true) && isset($fData[$field]) && !$sourceUrl) {
                                                $sourceUrl = $fData[$field];
                                            }
                                            if ($field === 'format' && isset($fData['format'])) {
                                                $vFormat = $fData['format'];
                                            }
                                        }
                                    } catch (Exception $e) {
                                    }
                                }

                                if (!$sourceUrl && !empty($vFormat)) {
                                    foreach ($vFormat as $fmt) {
                                        if (isset($fmt['filter']) && ($fmt['filter'] === 'native' || $fmt['filter'] === 'original')) {
                                            $sourceUrl = $fmt['uri'] ?? $fmt['picture'] ?? null;
                                        }
                                    }
                                    if (!$sourceUrl && isset($vFormat[0])) {
                                        $sourceUrl = $vFormat[0]['uri'] ?? $vFormat[0]['picture'] ?? null;
                                    }
                                }
                            } else {
                                Log::error("Facebook Video Base API Error for {$targetId}: " . $videoRes->body());
                            }
                        } catch (Exception $e) {
                            Log::warning("Failed to fetch direct video source for {$targetId}: " . $e->getMessage());
                        }
                    }

                    if ($sourceUrl) {
                        $isVideo = true;
                        $thumbUrl = $att['media']['image']['src'] ?? '';
                        break;
                    }
                }

                if (!$sourceUrl && !empty($attachments)) {
                    $sourceUrl = $attachments[0]['media']['image']['src'] ?? '';
                    $thumbUrl = $attachments[0]['media']['image']['src'] ?? '';
                    $isVideo = false;
                    Log::warning("Imported FB item {$data['id']} falling back to image/thumbnail.");
                }

                return [
                    'success' => true,
                    'data' => [
                        'id' => $data['id'],
                        'media_type' => $isVideo ? 'VIDEO' : 'IMAGE',
                        'media_url' => $sourceUrl,
                        'thumbnail_url' => $thumbUrl,
                        'caption' => $data['message'] ?? '',
                        'permalink' => $data['permalink_url'] ?? '',
                        'timestamp' => $data['created_time'] ?? null,
                        'media_product_type' => 'FEED',
                    ],
                ];
            }

            if ($account->provider === 'instagram') {
                $mediaUrl = $data['video_url'] ?? $data['media_url'] ?? null;
                $mediaType = $data['media_type'] ?? 'IMAGE';
                $thumbUrl = $data['thumbnail_url'] ?? $data['media_url'] ?? '';

                if ($mediaType === 'CAROUSEL_ALBUM') {
                    try {
                        $childRes = Http::get("{$this->baseUrl}/{$this->apiVersion}/{$data['id']}/children", [
                            'fields' => 'id,media_type,media_url,thumbnail_url',
                            'access_token' => $account->token,
                        ]);
                        if ($childRes->successful()) {
                            $children = $childRes->json('data') ?? [];
                            foreach ($children as $child) {
                                if (($child['media_type'] ?? null) === 'VIDEO') {
                                    $mediaUrl = $child['media_url'];
                                    $thumbUrl = $child['thumbnail_url'] ?? $child['media_url'];
                                    $mediaType = 'VIDEO';
                                    break;
                                }
                            }

                            if (!$mediaUrl && !empty($children)) {
                                $mediaUrl = $children[0]['media_url'] ?? null;
                                $thumbUrl = $children[0]['media_url'] ?? '';
                                $mediaType = $children[0]['media_type'] ?? 'IMAGE';
                            }
                        }
                    } catch (Exception $e) {
                        Log::warning('Failed to fetch IG carousel children: ' . $e->getMessage());
                    }
                }

                return [
                    'success' => true,
                    'data' => [
                        'id' => $data['id'],
                        'media_type' => $mediaType,
                        'media_url' => $mediaUrl,
                        'thumbnail_url' => $thumbUrl,
                        'is_audio_muted' => $data['is_audio_muted'] ?? false,
                        'caption' => $data['caption'] ?? '',
                        'permalink' => $data['permalink'] ?? '',
                        'timestamp' => $data['timestamp'] ?? null,
                        'media_product_type' => $data['media_product_type'] ?? 'FEED',
                    ],
                ];
            }

            return ['success' => true, 'data' => $data];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}
