<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use App\Models\Plan;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $plans = Plan::all();
        
        foreach ($plans as $plan) {
            $limits = $plan->limits;
            
            // Ensure limits is an array (handle string JSON if cast failed/raw query)
            if (is_string($limits)) {
                $limits = json_decode($limits, true);
            }
            
            if (!is_array($limits)) {
                $limits = [];
            }

            if (!isset($limits['ai_requests_per_day'])) {
                $limits['ai_requests_per_day'] = 100; // Default limit
                
                $plan->limits = $limits;
                $plan->save();
                Log::info("Migration: Added ai_requests_per_day to plan {$plan->name}");
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No need to reverse really, as removing the limit is destructive
    }
};
