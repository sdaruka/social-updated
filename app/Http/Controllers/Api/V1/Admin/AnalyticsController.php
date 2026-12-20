<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Services\Analytics\VisitorAnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnalyticsController extends Controller
{
    public function __construct(
        private readonly VisitorAnalyticsService $analyticsService
    ) {}

    /**
     * Full dashboard overview: today stats + period aggregates.
     */
    public function overview(Request $request): JsonResponse
    {
        $period = $this->resolvePeriod($request);

        return response()->json([
            'success' => true,
            'data' => $this->analyticsService->dashboard($period),
        ]);
    }

    /**
     * Visitor trend (daily chart data).
     */
    public function visitors(Request $request): JsonResponse
    {
        $period = $this->resolvePeriod($request);

        return response()->json([
            'success' => true,
            'data' => $this->analyticsService->visitorTrend($period),
        ]);
    }

    /**
     * Top countries.
     */
    public function countries(Request $request): JsonResponse
    {
        $period = $this->resolvePeriod($request);

        return response()->json([
            'success' => true,
            'data' => $this->analyticsService->topCountries($period),
        ]);
    }

    /**
     * Top pages.
     */
    public function pages(Request $request): JsonResponse
    {
        $period = $this->resolvePeriod($request);

        return response()->json([
            'success' => true,
            'data' => $this->analyticsService->topPages($period),
        ]);
    }

    /**
     * Device/Browser breakdown.
     */
    public function devices(Request $request): JsonResponse
    {
        $period = $this->resolvePeriod($request);

        return response()->json([
            'success' => true,
            'data' => [
                'devices' => $this->analyticsService->deviceBreakdown($period),
                'browsers' => $this->analyticsService->browserBreakdown($period),
            ],
        ]);
    }

    /**
     * Live active visitors count.
     */
    public function live(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'active_visitors' => $this->analyticsService->liveVisitors(),
            ],
        ]);
    }

    private function resolvePeriod(Request $request): string
    {
        $period = $request->query('period', '30d');

        return in_array($period, ['7d', '30d', '90d'], true) ? $period : '30d';
    }
}
