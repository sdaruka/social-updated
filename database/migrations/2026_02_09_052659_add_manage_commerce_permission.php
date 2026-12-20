<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $permissionId = \Illuminate\Support\Facades\DB::table('permissions')->insertGetId([
            'name' => 'manage_commerce',
            'description' => 'Allow users to use the product upload and commerce module',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $roles = \Illuminate\Support\Facades\DB::table('roles')
            ->whereIn('name', ['admin', 'super admin'])
            ->get();

        foreach ($roles as $role) {
            \Illuminate\Support\Facades\DB::table('permission_role')->insert([
                'role_id' => $role->id,
                'permission_id' => $permissionId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        $permission = \Illuminate\Support\Facades\DB::table('permissions')
            ->where('name', 'manage_commerce')
            ->first();

        if ($permission) {
            \Illuminate\Support\Facades\DB::table('permission_role')
                ->where('permission_id', $permission->id)
                ->delete();

            \Illuminate\Support\Facades\DB::table('permissions')
                ->where('id', $permission->id)
                ->delete();
        }
    }
};
