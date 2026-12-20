<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\System\HealthReportService;
use App\Support\Observability\ObservabilityContext;

class HealthController extends Controller
{
    public function basic()
    {
        return response()->json([
            'status' => 'healthy',
            'version' => config('app.version'),
            'timestamp' => now()->toIso8601String(),
            'trace_id' => ObservabilityContext::resolveTraceId(),
        ]);
    }

    public function detailed(HealthReportService $healthReportService)
    {
        return response()->json($healthReportService->reportDetailed());
    }

    public function component(HealthReportService $healthReportService, string $component)
    {
        $report = $healthReportService->reportComponent($component);
        if ($report === null) {
            return response()->json([
                'success' => false,
                'message' => 'Unknown health component',
            ], 404);
        }

        return response()->json($report, $report['status'] === 'unhealthy' ? 503 : 200);
    }
}
