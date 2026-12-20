<?php

namespace App\Http\Controllers\Api\V1\System;

use App\Http\Controllers\Controller;
use App\Models\SocialAccount;
use App\Services\System\SocialTokenRefreshService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TokenOpsController extends Controller
{
    public function __construct(
        private readonly SocialTokenRefreshService $refreshService
    ) {
    }

    public function retryAccount(Request $request, SocialAccount $socialAccount): JsonResponse
    {
        if (!$request->user() || !in_array($request->user()->role, ['admin', 'super admin'])) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $result = $this->refreshService->refreshAccount($socialAccount, false, true);
        $status = ($result['status'] ?? '') === 'failed' ? 422 : 200;

        return response()->json([
            'success' => $status === 200,
            'data' => $result,
        ], $status);
    }

    public function retryBulk(Request $request): JsonResponse
    {
        if (!$request->user() || !in_array($request->user()->role, ['admin', 'super admin'])) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'provider' => 'nullable|string|in:facebook,instagram,youtube,google,tiktok',
            'limit' => 'nullable|integer|min:1|max:500',
        ]);

        $provider = $validated['provider'] ?? null;
        $limit = (int) ($validated['limit'] ?? 100);
        $results = $this->refreshService->retryByProvider($provider, $limit);

        $summary = [
            'processed' => count($results),
            'success' => count(array_filter($results, fn ($r) => ($r['status'] ?? '') === 'success')),
            'failed' => count(array_filter($results, fn ($r) => ($r['status'] ?? '') === 'failed')),
            'skipped' => count(array_filter($results, fn ($r) => in_array(($r['status'] ?? ''), ['skipped', 'dry_run'], true))),
        ];

        return response()->json([
            'success' => true,
            'data' => [
                'summary' => $summary,
                'results' => $results,
            ],
        ]);
    }
}
