<?php

namespace App\Http\Controllers\Api\V1\System;

use App\Http\Controllers\Controller;
use App\Services\System\HorizonMetricService;
use App\Services\System\SocialTokenHealthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MetricsController extends Controller
{
    public function __construct(
        private readonly HorizonMetricService $metricService,
        private readonly SocialTokenHealthService $tokenHealthService
    )
    {
    }

    /**
     * Get real-time queue metrics for SLO monitoring.
     */
    public function index(Request $request): JsonResponse
    {
        // This should be restricted to admins
        if (!$request->user() || !in_array($request->user()->role, ['admin', 'super admin'])) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $metrics = $this->metricService->getMetrics();
        $metrics['token_ops'] = $this->tokenHealthService->widgetMetrics();
        return response()->json($metrics);
    }

    /**
     * Get account-level OAuth token health details.
     */
    public function tokenHealth(Request $request): JsonResponse
    {
        if (!$request->user() || !in_array($request->user()->role, ['admin', 'super admin'])) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $perPage = (int) $request->integer('per_page', 25);
        $filters = $request->only(['provider', 'is_active']);
        $rows = $this->tokenHealthService->list($perPage, $filters);

        return response()->json([
            'success' => true,
            'data' => $rows->items(),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
            'summary' => $this->tokenHealthService->widgetMetrics(),
            'stale_credential_summary' => $this->tokenHealthService->staleCredentialSummary(),
        ]);
    }
}
