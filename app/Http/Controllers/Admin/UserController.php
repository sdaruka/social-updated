<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

use App\Models\Role;
use App\Models\Plan;

use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;

class UserController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = User::with('plan');

        if ($request->has('search')) {
            $search = $request->get('search');
            $query->where(function($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->get('filter') === 'subscribed') {
            $query->whereNotNull('plan_id')->where('plan_expires_at', '>', now());
        }

        $users = $query->orderBy('created_at', 'desc')->paginate($request->get('itemsPerPage', 10));

        if ($request->wantsJson() || $request->is('api/*')) {
            $users->getCollection()->load('plan');
            return response()->json([
                'success' => true,
                'data' => $users->items(),
                'meta' => [
                    'current_page' => $users->currentPage(),
                    'last_page' => $users->lastPage(),
                    'per_page' => $users->perPage(),
                    'total' => $users->total(),
                    'from' => $users->firstItem(),
                    'to' => $users->lastItem(),
                ]
            ]);
        }

        abort(404);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $roles = Role::orderBy('name')->get();
        $plans = Plan::orderBy('price')->get();
        $managerAccounts = User::whereHas('socialAccounts')->orderBy('name')->get();

        if (request()->wantsJson() || request()->is('api/*')) {
            return response()->json([
                'success' => true,
                'roles' => $roles,
                'plans' => $plans,
                'manager_accounts' => $managerAccounts,
            ]);
        }

        abort(404);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(StoreUserRequest $request)
    {
        $validated = $request->validated();
        $validated['can_import_youtube'] = $request->boolean('can_import_youtube');

        // Enforce team limits if a manager is assigned
        if ($validated['manager_id']) {
            $manager = User::find($validated['manager_id']);
            $currentTeamSize = $manager->teamMembers()->count();
            
            // Check manager's plan limit
            $plan = $manager->plan;
            if ($plan && $plan->team_limit !== null) {
                if ($currentTeamSize >= $plan->team_limit) {
                    $errorMsg = "This manager's plan ({$plan->name}) allows only {$plan->team_limit} team members. Limit reached.";
                    if (request()->wantsJson()) {
                        return response()->json([
                            'success' => false, 
                            'error' => [
                                'code' => 'TEAM_LIMIT_REACHED',
                                'message' => $errorMsg
                            ]
                        ], 422);
                    }
                    return back()->withErrors(['manager_id' => $errorMsg])->withInput();
                }
            }
        }

        $validated['password'] = \Hash::make($validated['password']);

        $user = User::create($validated);

        // Handle Granular Asset Sharing
        if ($request->has('shared_accounts')) {
            $user->sharedAccounts()->syncWithPivotValues($request->shared_accounts, [
                'manager_id' => $user->manager_id ?? \Auth::id()
            ]);
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true, 
                'message' => 'User created successfully.',
                'data' => $user->load('plan')
            ], 201);
        }

        return redirect()->route('users.index')->with('success', 'User created successfully.');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(User $user)
    {
        $roles = Role::orderBy('name')->get();
        $plans = Plan::orderBy('price')->get();
        
        $potentialManagers = User::whereHas('socialAccounts')->orderBy('name')->get();
        
        // Fetch accounts of the manager if user has one
        $managerAssets = collect();
        if ($user->manager_id) {
            $managerAssets = $user->manager->socialAccounts;
        }

        $sharedAccountIds = $user->sharedAccounts()->pluck('social_accounts.id')->toArray();

        if (request()->wantsJson() || request()->is('api/*')) {
            return response()->json([
                'success' => true,
                'user' => $user,
                'roles' => $roles,
                'plans' => $plans,
                'manager_accounts' => $potentialManagers, // Potential managers for dropdown
                'manager_assets' => $managerAssets,     // Actual assets for checkboxes
                'shared_account_ids' => $sharedAccountIds,
            ]);
        }

        abort(404);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateUserRequest $request, User $user)
    {
        $validated = $request->validated();
        $validated['can_import_youtube'] = $request->boolean('can_import_youtube');

        // Enforce team limits if a NEW manager is assigned or changed
        if ($validated['manager_id'] && $validated['manager_id'] != $user->manager_id) {
            $manager = User::find($validated['manager_id']);
            $currentTeamSize = $manager->teamMembers()->count();
            
            $plan = $manager->plan;
            if ($plan && $plan->team_limit !== null) {
                if ($currentTeamSize >= $plan->team_limit) {
                    $errorMsg = "This manager's plan ({$plan->name}) allows only {$plan->team_limit} team members. Limit reached.";
                    if (request()->wantsJson()) {
                        return response()->json([
                            'success' => false, 
                            'error' => [
                                'code' => 'TEAM_LIMIT_REACHED',
                                'message' => $errorMsg
                            ]
                        ], 422);
                    }
                    return back()->withErrors(['manager_id' => $errorMsg])->withInput();
                }
            }
        }

        $user->update($validated);

        // Handle Granular Asset Sharing
        if ($request->has('shared_accounts')) {
            $user->sharedAccounts()->syncWithPivotValues($request->shared_accounts, [
                'manager_id' => $user->manager_id ?? \Auth::id()
            ]);
        } else {
            $user->sharedAccounts()->detach();
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true, 
                'message' => 'User updated successfully.',
                'data' => $user->load('plan')
            ]);
        }

        return redirect()->route('users.index')->with('success', 'User updated successfully.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot delete yourself.');
        }

        $user->delete();

        if (request()->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'User deleted successfully.']);
        }

        return redirect()->route('users.index')->with('success', 'User deleted successfully.');
    }

    /**
     * Get social accounts for a manager.
     */
    public function getManagerAssets(User $user)
    {
        return response()->json([
            'success' => true,
            'social_accounts' => $user->socialAccounts()->get(),
        ]);
    }
}
