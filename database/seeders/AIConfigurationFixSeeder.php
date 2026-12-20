<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\AIConfiguration;

class AIConfigurationFixSeeder extends Seeder
{
    public function run()
    {
        $geminiKey = env('GEMINI_API_KEY');

        if ($geminiKey) {
            AIConfiguration::updateOrCreate(
                ['provider' => 'gemini'],
                [
                    'display_name' => 'Google Gemini',
                    'api_key' => $geminiKey,
                    'is_active' => true,
                    'settings' => ['temperature' => 0.7],
                    'selected_model' => 'gemini-1.5-flash'
                ]
            );
            $this->command->info('Gemini Configuration seeded from .env');
        } else {
            $this->command->warn('No GEMINI_API_KEY found in .env');
        }
    }
}
