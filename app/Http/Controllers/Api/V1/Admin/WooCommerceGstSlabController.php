<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\GstSlabDefinition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WooCommerceGstSlabController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => GstSlabDefinition::query()->orderBy('rate')->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $slab = GstSlabDefinition::create($validated);

        return response()->json([
            'success' => true,
            'data' => $slab,
        ], 201);
    }

    public function update(Request $request, GstSlabDefinition $slab): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $slab->update($validated);

        return response()->json([
            'success' => true,
            'data' => $slab->fresh(),
        ]);
    }

    public function destroy(GstSlabDefinition $slab): JsonResponse
    {
        $slab->delete();

        return response()->json([
            'success' => true,
        ]);
    }
}
