<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Repurpose\StartRepurposeRequest;
use App\Http\Resources\RepurposeJobResource;
use App\Models\Media;
use App\Models\RepurposeJob;
use App\Services\Repurpose\RepurposePipelineService;
use Illuminate\Http\JsonResponse;

class RepurposeController extends Controller
{
    public function index(): JsonResponse
    {
        $user = request()->user();

        $jobs = RepurposeJob::query()
            ->where('tenant_id', $user->tenantId())
            ->latest()
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => RepurposeJobResource::collection($jobs),
        ]);
    }

    public function store(StartRepurposeRequest $request, RepurposePipelineService $pipeline): JsonResponse
    {
        $user = $request->user();
        $media = Media::query()
            ->whereKey($request->integer('media_id'))
            ->where('user_id', $user->id)
            ->firstOrFail();

        $job = $pipeline->start($media, $user, $request->input('platforms', []));

        return response()->json([
            'success' => true,
            'data' => new RepurposeJobResource($job->load(['assets', 'progress', 'media'])),
        ]);
    }

    public function show(RepurposeJob $repurposeJob): JsonResponse
    {
        $user = request()->user();
        if ($repurposeJob->tenant_id !== $user->tenantId()) {
            return response()->json([
                'success' => false,
                'error' => 'Forbidden',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'data' => new RepurposeJobResource($repurposeJob->load(['assets', 'progress', 'media'])),
        ]);
    }
}
