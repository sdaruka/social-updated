<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Plan;
use App\Models\Role;
use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            PlanSeeder::class,
            PermissionsSeeder::class,
            PaymentGatewaySeeder::class,
        ]);

        $this->seedRolesAndPermissions();
        $this->seedDemoUsers();
    }

    private function seedRolesAndPermissions(): void
    {
        $roles = [
            ['name' => 'super admin', 'description' => 'Full platform access'],
            ['name' => 'admin', 'description' => 'Administrative access'],
            ['name' => 'user', 'description' => 'Standard user access'],
        ];

        foreach ($roles as $roleData) {
            Role::updateOrCreate(
                ['name' => $roleData['name']],
                ['description' => $roleData['description']]
            );
        }

        $allPermissionIds = Permission::query()->pluck('id')->all();
        if (!empty($allPermissionIds)) {
            Role::whereIn('name', ['super admin', 'admin'])->each(function (Role $role) use ($allPermissionIds) {
                $role->permissions()->sync($allPermissionIds);
            });
        }
    }

    private function seedDemoUsers(): void
    {
        $proPlanId = Plan::query()->where('slug', 'pro')->value('id');
        $businessPlanId = Plan::query()->where('slug', 'business')->value('id');

        $users = [
            [
                'name' => 'Super Admin',
                'email' => 'superadmin@app.bhumis.com',
                'password' => 'Admin@Ainnovators',
                'role' => 'super admin',
                'plan_id' => $businessPlanId ?? $proPlanId,
            ],
            [
                'name' => 'Admin User',
                'email' => 'admin@app.bhumis.com',
                'password' => 'Admin@Ainnovators',
                'role' => 'admin',
                'plan_id' => $proPlanId,
            ],
            [
                'name' => 'Demo User',
                'email' => 'demo@app.bhumis.com',
                'password' => 'Demo@bhumis#',
                'role' => 'user',
                'plan_id' => $proPlanId,
            ],
        ];

        foreach ($users as $userData) {
            User::updateOrCreate(
                ['email' => $userData['email']],
                [
                    'name' => $userData['name'],
                    'password' => Hash::make($userData['password']),
                    'role' => $userData['role'],
                    'plan_id' => $userData['plan_id'],
                    'avatar' => null,
                    'email_verified_at' => now(),
                ]
            );
        }
    }
}
