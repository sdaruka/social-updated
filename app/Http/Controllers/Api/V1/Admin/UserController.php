<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Role;
use App\Models\Plan;
use Illuminate\Http\Request;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use App\Traits\SanitizesUtf8;

class UserController extends Controller
{
    use SanitizesUtf8;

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

        return $this->jsonUtf8([
            'success' => true,
            'data' => $users->items(),
            'meta' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'total' => $users->total(),
            ]
        ]);
    }

    public function show(User $user)
    {
        return $this->jsonUtf8([
            'success' => true,
            'user' => $user->load(['plan', 'socialAccounts'])
        ]);
    }

    public function create()
    {
        return $this->jsonUtf8([
            'success' => true,
            'roles' => Role::all(),
            'plans' => Plan::where('is_active', true)->get(),
            'manager_accounts' => User::where('role', 'admin')->orWhere('role', 'super admin')->get()->map(function($u) {
                return ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'title' => $u->name];
            }),
        ]);
    }

    public function edit(User $user)
    {
        // Load relationships needed for the form
        $user->load(['sharedAccounts', 'manager']);

        return $this->jsonUtf8([
            'success' => true,
            'user' => $user,
            'roles' => Role::all(),
            'plans' => Plan::where('is_active', true)->get(),
            'manager_accounts' => User::where('role', 'admin')->orWhere('role', 'super admin')->get()->map(function($u) {
                return ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'title' => $u->name];
            }),
            'shared_account_ids' => $user->sharedAccounts->pluck('id'),
        ]);
    }

    public function store(StoreUserRequest $request)
    {
        $validated = $request->validated();
        $validated['password'] = Hash::make($validated['password']);
        $validated['can_import_youtube'] = $request->boolean('can_import_youtube');

        // Team limit check logic
        if (!empty($validated['manager_id'])) {
            $manager = User::find($validated['manager_id']);
            if ($manager && $manager->plan && $manager->plan->team_limit !== null) {
                if ($manager->teamMembers()->count() >= $manager->plan->team_limit) {
                    return $this->jsonUtf8([
                        'success' => false,
                        'message' => "Manager's team limit reached."
                    ], 422);
                }
            }
        }

        $user = User::create($validated);

        if ($request->has('shared_accounts')) {
            $user->sharedAccounts()->syncWithPivotValues($request->shared_accounts, [
                'manager_id' => $user->manager_id ?? Auth::id()
            ]);
        }

        return $this->jsonUtf8([
            'success' => true,
            'message' => 'User created successfully.',
            'data' => $user
        ], 201);
    }

    public function update(UpdateUserRequest $request, User $user)
    {
        $validated = $request->validated();
        $validated['can_import_youtube'] = $request->boolean('can_import_youtube');

        if ($request->filled('password')) {
            $validated['password'] = Hash::make($validated['password']);
        } else {
            unset($validated['password']);
        }

        $user->update($validated);

        if ($request->has('shared_accounts')) {
            $user->sharedAccounts()->syncWithPivotValues($request->shared_accounts, [
                'manager_id' => $user->manager_id ?? Auth::id()
            ]);
        }

        return $this->jsonUtf8([
            'success' => true,
            'message' => 'User updated successfully.',
            'data' => $user
        ]);
    }

    public function destroy(User $user)
    {
        if ($user->id === Auth::id()) {
            return $this->jsonUtf8(['success' => false, 'message' => 'You cannot delete yourself.'], 403);
        }

        $user->delete();
        return $this->jsonUtf8(['success' => true, 'message' => 'User deleted successfully.']);
    }

    public function getManagerAssets(User $user)
    {
        return $this->jsonUtf8([
            'success' => true,
            'social_accounts' => $user->socialAccounts()->get(),
        ]);
    }

    private function jsonUtf8(array $payload, int $status = 200)
    {
        return response()->json($this->sanitizeDataUtf8($payload), $status);
    }
}
