<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use Illuminate\Http\Request;

class PermissionController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        return response()->json([
            'success' => true,
            'data' => Permission::orderBy('name')->get()
        ]);
    }

    /**
     * Store new permissions.
     * Can accept a single permission or a resource name to generate CRUD permissions.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'resource_name' => 'nullable|string|min:2', // e.g. "products" -> creates view_products, etc.
            'permission_name' => 'nullable|string|unique:permissions,name', // manual single permission
            'description' => 'nullable|string',
        ]);

        $created = [];

        // 1. Resource Generation Mode
        if (!empty($validated['resource_name'])) {
            $resource = strtolower($validated['resource_name']);
            $crud = [
                'view' => "View {$resource}",
                'create' => "Create new {$resource}",
                'edit' => "Edit existing {$resource}",
                'delete' => "Delete {$resource}",
            ];

            foreach ($crud as $action => $desc) {
                $name = "{$action}_{$resource}";
                // Check if exists to avoid errors on duplicate attempts
                $perm = Permission::firstOrCreate(
                    ['name' => $name],
                    ['description' => $desc]
                );
                $created[] = $perm;
            }
        } 
        // 2. Manual Single Permission Mode
        elseif (!empty($validated['permission_name'])) {
            $created[] = Permission::create([
                'name' => $validated['permission_name'],
                'description' => $validated['description'] ?? 'Custom permission',
            ]);
        } else {
            return response()->json(['success' => false, 'message' => 'Provide a resource_name or permission_name'], 422);
        }

        return response()->json([
            'success' => true, 
            'message' => 'Permissions created successfully.', 
            'data' => $created
        ]);
    }
}
