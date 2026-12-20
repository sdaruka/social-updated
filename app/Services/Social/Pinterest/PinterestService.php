<?php

namespace App\Services\Social\Pinterest;

use App\Models\SocialAccount;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Exception;

class PinterestService
{
    private string $baseUrl = 'https://api.pinterest.com/v5';
    private PinterestTokenService $tokenService;

    public function __construct(?PinterestTokenService $tokenService = null)
    {
        $this->tokenService = $tokenService ?? new PinterestTokenService();
    }

    /**
     * Get the user's profile information.
     */
    public function getProfile(SocialAccount $account): array
    {
        $this->tokenService->ensureValidToken($account);

        $response = Http::withToken($account->token)
            ->get("{$this->baseUrl}/user_account");

        if (!$response->successful()) {
            throw new Exception('Failed to fetch Pinterest profile: ' . $response->body());
        }

        return $response->json();
    }

    /**
     * Get the user's boards.
     */
    public function getBoards(SocialAccount $account): array
    {
        $this->tokenService->ensureValidToken($account);

        $response = Http::withToken($account->token)
            ->get("{$this->baseUrl}/boards");

        if (!$response->successful()) {
            throw new Exception('Failed to fetch Pinterest boards: ' . $response->body());
        }

        return $response->json('items') ?? [];
    }

    /**
     * Publish a new pin.
     */
    public function publishPin(SocialAccount $account, string $boardId, string $title, string $description, string $link, string $mediaUrl): array
    {
        $this->tokenService->ensureValidToken($account);

        $payload = [
            'board_id' => $boardId,
            'title' => substr($title, 0, 100),
            'description' => substr($description, 0, 500),
            'link' => $link,
            'media_source' => [
                'source_type' => 'image_url',
                'url' => $mediaUrl,
            ],
        ];

        $response = Http::withToken($account->token)
            ->post("{$this->baseUrl}/pins", $payload);

        if (!$response->successful()) {
            throw new Exception('Pin creation failed: ' . $response->body());
        }

        return $response->json();
    }

    /**
     * Get analytics for a specific pin.
     */
    public function getPinAnalytics(SocialAccount $account, string $pinId): array
    {
        $this->tokenService->ensureValidToken($account);

        $startDate = now()->subDays(30)->format('Y-m-d');
        $endDate = now()->format('Y-m-d');

        $response = Http::withToken($account->token)
            ->get("{$this->baseUrl}/pins/{$pinId}/analytics", [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'metric_types' => 'IMPRESSIONS,ENGAGEMENT,PIN_CLICKS,OUTBOUND_CLICKS,SAVE',
            ]);

        if (!$response->successful()) {
            throw new Exception('Analytics retrieval failed: ' . $response->body());
        }

        return $response->json();
    }
}
