<?php

namespace App\Http\Controllers\Api\V1\System;

use App\Http\Controllers\Controller;
use App\Services\System\HealthCheckService;
use App\Services\System\HealthReportService;
use Illuminate\Http\JsonResponse;

class HealthController extends Controller
{
    public function __construct(
        private readonly HealthCheckService $healthCheckService,
        private readonly HealthReportService $healthReportService
    ) {
    }

    /**
     * Basic "Up" check for load balancers.
     */
    public function basic(): JsonResponse
    {
        return response()->json([
            'status' => 'healthy',
            'timestamp' => now()->toIso8601String()
        ]);
    }

    /**
     * Detailed subsystem check.
     */
    public function detailed(): JsonResponse
    {
        $report = $this->healthReportService->reportDetailed();
        return response()->json($report, $report['status'] === 'unhealthy' ? 503 : 200);
    }
}
