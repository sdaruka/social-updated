<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PlanController extends Controller
{
    public function index()
    {
        $plans = Plan::orderBy('price')->get();
        return response()->json(['success' => true, 'data' => $plans]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'price' => 'required|numeric|min:0',
            'duration_in_days' => 'required|integer|min:1',
            'is_active' => 'boolean',
            'description' => 'nullable|string',
            'features' => 'nullable|array',
            'limits' => 'nullable|array',
        ]);

        $validated['slug'] = Str::slug($validated['name']);
        $plan = Plan::create($validated);

        return response()->json(['success' => true, 'message' => 'Plan created successfully.', 'data' => $plan]);
    }

    public function show(Plan $plan)
    {
        return response()->json(['success' => true, 'data' => $plan]);
    }

    public function update(Request $request, Plan $plan)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'price' => 'required|numeric|min:0',
            'duration_in_days' => 'required|integer|min:1',
            'is_active' => 'boolean',
            'description' => 'nullable|string',
            'features' => 'nullable|array',
            'limits' => 'nullable|array',
        ]);

        $validated['slug'] = Str::slug($validated['name']);
        $plan->update($validated);

        return response()->json(['success' => true, 'message' => 'Plan updated successfully.', 'data' => $plan]);
    }

    public function destroy(Plan $plan)
    {
        $plan->delete();
        return response()->json(['success' => true, 'message' => 'Plan deleted successfully.']);
    }
}
