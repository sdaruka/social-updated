<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Permission;

class PermissionsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $resources = [
            'users' => ['view', 'create', 'edit', 'delete'],
            'roles' => ['view', 'create', 'edit', 'delete', 'manage'],
            'plans' => ['view', 'create', 'edit', 'delete', 'manage'],
            'orders' => ['view'],
            'posts' => ['view', 'create', 'edit', 'delete', 'manage'],
            'media' => ['view', 'create', 'edit', 'delete', 'manage'],
            'settings' => ['view', 'edit', 'manage'],
            'dashboard' => ['view'],
            'logs' => ['view', 'create', 'edit', 'delete'],
            'commerce' => ['manage'],
            'search' => ['view'],
        ];

        foreach ($resources as $resource => $actions) {
            foreach ($actions as $action) {
                $name = "{$action}_{$resource}";
                // Readable description
                $desc = ucfirst($action) . " " . ucfirst($resource);

                Permission::firstOrCreate(
                    ['name' => $name],
                    ['description' => $desc]
                );
            }
        }
    }
}
