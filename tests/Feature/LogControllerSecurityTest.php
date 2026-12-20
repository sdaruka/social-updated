<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LogControllerSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_log_listing_rejects_path_traversal_requests(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        File::ensureDirectoryExists(storage_path('logs'));
        File::put(storage_path('logs/laravel.log'), "[2026-03-13 10:00:00] local.INFO: test\n");

        $this->getJson('/api/v1/admin/logs?log_file=..\\..\\app.log')
            ->assertNotFound();
    }

    public function test_admin_log_clear_rejects_unknown_or_invalid_file_names(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        File::ensureDirectoryExists(storage_path('logs'));
        File::put(storage_path('logs/laravel.log'), "[2026-03-13 10:00:00] local.INFO: test\n");

        $this->deleteJson('/api/v1/admin/logs', ['log_file' => '../laravel.log'])
            ->assertNotFound();
    }
}
