<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('page_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('session_id', 64)->index();
            $table->string('ip_address', 45);
            $table->string('path', 500);
            $table->string('method', 10)->default('GET');
            $table->string('referrer', 500)->nullable();
            $table->string('user_agent', 500)->nullable();

            // Geo data
            $table->string('country', 2)->nullable();
            $table->string('country_name', 100)->nullable();
            $table->string('city', 100)->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();

            // Device info
            $table->string('device_type', 20)->nullable();
            $table->string('browser', 50)->nullable();
            $table->string('os', 50)->nullable();

            $table->timestamp('visited_at')->useCurrent()->index();

            $table->index(['visited_at', 'session_id']);
            $table->index(['visited_at', 'country']);
            $table->index(['visited_at', 'path']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('page_views');
    }
};
