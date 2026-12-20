<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class PlanController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $plans = Plan::orderBy('price')->get();

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'data' => $plans]);
        }

        abort(404);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        abort(404);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'price' => 'required|numeric|min:0',
            'duration_in_days' => 'required|integer|min:1',
            'is_active' => 'boolean',
            'description' => 'nullable|string',
            'features' => 'nullable|array',
            'features.*' => 'string',
            'limits' => 'nullable|array',
            'limits.social_accounts' => 'nullable|integer',
            'limits.posts_per_month' => 'nullable|integer',
            'limits.media_storage_mb' => 'nullable|integer',
            'limits.ai_requests_per_day' => 'nullable|integer',
            'limits.analytics_retention_days' => 'nullable|integer',
            'limits.team_members' => 'nullable|integer',
        ]);

        $validated['slug'] = Str::slug($validated['name']);

        $plan = Plan::create($validated);

        return response()->json(['success' => true, 'message' => 'Plan created successfully.', 'data' => $plan]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Plan $plan)
    {
        abort(404);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Plan $plan)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'price' => 'required|numeric|min:0',
            'duration_in_days' => 'required|integer|min:1',
            'is_active' => 'boolean',
            'description' => 'nullable|string',
            'features' => 'nullable|array',
            'features.*' => 'string',
            'limits' => 'nullable|array',
            'limits.social_accounts' => 'nullable|integer',
            'limits.posts_per_month' => 'nullable|integer',
            'limits.media_storage_mb' => 'nullable|integer',
            'limits.ai_requests_per_day' => 'nullable|integer',
            'limits.analytics_retention_days' => 'nullable|integer',
            'limits.team_members' => 'nullable|integer',
            'slug' => 'nullable|string|unique:plans,slug,' . $plan->id, // Allow updating slug but ensure uniqueness
        ]);

        $validated['slug'] = Str::slug($validated['name']);

        $plan->update($validated);

        return response()->json(['success' => true, 'message' => 'Plan updated successfully.', 'data' => $plan]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Plan $plan)
    {
        $plan->delete();

        return response()->json(['success' => true, 'message' => 'Plan deleted successfully.']);
    }
}
