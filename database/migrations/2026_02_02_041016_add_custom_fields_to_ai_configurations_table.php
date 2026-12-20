<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('ai_configurations', function (Blueprint $table) {
            $table->string('display_name')->nullable()->after('provider');
            $table->string('base_url')->nullable()->after('api_key'); // Custom API Endpoint
            $table->boolean('is_custom')->default(false)->after('is_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ai_configurations', function (Blueprint $table) {
            $table->dropColumn(['display_name', 'base_url', 'is_custom']);
        });
    }
};
