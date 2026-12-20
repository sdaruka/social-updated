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
        Schema::create('changelogs', function (Blueprint $table) {
            $table->id();
            $table->string('version'); // e.g., v2.0.0
            $table->string('title'); // e.g., Complete Platform Refresh
            $table->text('description')->nullable(); // Markdown or HTML content
            $table->date('release_date'); // e.g., 2026-02-14
            $table->string('type')->default('update'); // update, fix, feature, alert
            $table->boolean('is_published')->default(true);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('changelogs');
    }
};
