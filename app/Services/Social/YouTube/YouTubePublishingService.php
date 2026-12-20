<?php

namespace App\Services\Social\YouTube;

use App\Models\SocialAccount;
use Exception;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class YouTubePublishingService
{
    public function __construct(private readonly YouTubeTokenService $tokenService)
    {
    }

    public function publishVideo(
        SocialAccount $account,
        $videoPath,
        $title,
        $description,
        $visibility = 'public',
        $thumbnailPath = null,
        $madeForKids = false,
        $categoryId = '22'
    ): array {
        try {
            set_time_limit(0);
            $this->tokenService->ensureValidToken($account);
            $token = $account->token;

            if (strlen($title) > 100) {
                $title = substr($title, 0, 97) . '...';
            }
            if (strlen($description) > 5000) {
                $description = substr($description, 0, 4997) . '...';
            }

            $fileSize = filesize($videoPath);

            $response = Http::timeout(3600)
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $token,
                    'X-Upload-Content-Length' => $fileSize,
                    'X-Upload-Content-Type' => 'video/mp4',
                    'Content-Type' => 'application/json; charset=UTF-8',
                ])->post('https://www.googleapis.com/upload/youtube/v3/videos?uploadType=resumable&part=snippet,status', [
                    'snippet' => [
                        'title' => $title,
                        'description' => $description,
                        'categoryId' => $categoryId,
                    ],
                    'status' => [
                        'privacyStatus' => $visibility,
                        'selfDeclaredMadeForKids' => $madeForKids,
                    ],
                ]);

            if (!$response->successful()) {
                Log::error('YouTube Init Failed Body: ' . $response->body());
                throw new Exception('YouTube Init Failed: ' . $response->status() . ' - ' . $response->body());
            }

            $uploadUrl = $response->header('Location');
            if (empty($uploadUrl)) {
                throw new Exception('YouTube Init Failed: No Location header received.');
            }

            $stream = fopen($videoPath, 'r');
            $uploadResponse = Http::timeout(7200)
                ->withHeaders([
                    'Content-Length' => $fileSize,
                    'Content-Type' => 'video/mp4',
                ])->withBody($stream, 'video/mp4')->put($uploadUrl);

            if (is_resource($stream)) {
                fclose($stream);
            }

            if (!$uploadResponse->successful()) {
                throw new Exception('YouTube Binary Upload Failed: ' . $uploadResponse->status());
            }

            $videoId = $uploadResponse->json('id');
            $shareUrl = "https://youtu.be/{$videoId}";
            $watchUrl = "https://www.youtube.com/watch?v={$videoId}";

            if ($thumbnailPath && file_exists($thumbnailPath)) {
                $this->setThumbnail($account, $videoId, $thumbnailPath);
            }

            return [
                'success' => true,
                'data' => [
                    'id' => $videoId,
                    'url' => $watchUrl,
                    'share_url' => $shareUrl,
                    'publish_id' => $videoId,
                    'stats' => [
                        'view_count' => 0,
                        'like_count' => 0,
                        'comment_count' => 0,
                        'share_count' => 0,
                        'updated_at' => now()->toDateTimeString(),
                    ],
                ],
            ];
        } catch (Exception $e) {
            Log::error('YouTube Publish Error: ' . $e->getMessage());
            return ['success' => false, 'error' => 'YouTube Error: ' . $e->getMessage()];
        }
    }

    public function deletePost(SocialAccount $account, $postId): array
    {
        try {
            $this->tokenService->ensureValidToken($account);
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $account->token,
            ])->delete("https://www.googleapis.com/youtube/v3/videos", [
                'id' => $postId,
            ]);

            if ($response->successful()) {
                return ['success' => true];
            }
            if ($response->status() === 404) {
                return ['success' => true, 'message' => 'Post already deleted'];
            }
            return ['success' => false, 'error' => $response->body()];
        } catch (Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    public function setThumbnail(SocialAccount $account, $videoId, $imagePath): void
    {
        try {
            $imageContent = file_get_contents($imagePath);
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $account->token,
                'Content-Type' => 'image/jpeg',
            ])->withBody($imageContent, 'image/jpeg')
                ->post("https://www.googleapis.com/upload/youtube/v3/thumbnails/set?videoId={$videoId}");

            if (!$response->successful()) {
                Log::warning("YouTube Thumbnail Failed for {$videoId}: " . $response->body());
            }
        } catch (Exception $e) {
            Log::warning("YouTube Thumbnail Exception for {$videoId}: " . $e->getMessage());
        }
    }
}

