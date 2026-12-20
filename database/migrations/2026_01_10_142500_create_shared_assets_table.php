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
        Schema::create('shared_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade'); // The staff member
            $table->foreignId('social_account_id')->constrained()->onDelete('cascade'); // The shared account
            $table->foreignId('manager_id')->constrained('users')->onDelete('cascade'); // The owner who shared it
            $table->timestamps();

            $table->unique(['user_id', 'social_account_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('shared_assets');
    }
};
