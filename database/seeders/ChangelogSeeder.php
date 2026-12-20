<?php

namespace Database\Seeders;

use App\Models\Changelog;
use Illuminate\Database\Seeder;

class ChangelogSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Changelog::updateOrCreate(
            ['version' => 'v2.0.0'],
            [
                'title' => 'Complete Platform Refresh',
                'description' => 'Migrated to a full SPA architecture for faster performance and better mobile experience.',
                'release_date' => '2026-02-01', // February 2026
                'type' => 'feature',
                'is_published' => true,
            ]
        );

        Changelog::updateOrCreate(
            ['version' => 'v1.0.0'],
            [
                'title' => 'Initial Release',
                'description' => 'First version of SocialBhumis platform.',
                'release_date' => '2025-01-01',
                'type' => 'release',
                'is_published' => true,
            ]
        );
    }
}
