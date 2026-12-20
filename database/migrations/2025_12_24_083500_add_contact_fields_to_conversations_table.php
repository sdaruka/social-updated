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
        Schema::table('conversations', function (Blueprint $table) {
            $table->string('participant_email')->nullable()->after('participant_id');
            $table->string('participant_phone')->nullable()->after('participant_email');
            $table->string('participant_location')->nullable()->after('participant_phone');
            $table->text('notes')->nullable()->after('participant_location');
            $table->json('tags')->nullable()->after('notes');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropColumn(['participant_email', 'participant_phone', 'participant_location', 'notes', 'tags']);
        });
    }
};
