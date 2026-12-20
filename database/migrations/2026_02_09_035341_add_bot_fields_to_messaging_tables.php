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
        Schema::table('messages', function (Blueprint $table) {
            $table->boolean('is_auto_response')->default(false)->after('is_from_me');
            $table->integer('ai_confidence')->nullable()->after('is_auto_response');
            $table->string('ai_model')->nullable()->after('ai_confidence');
        });

        Schema::table('comments', function (Blueprint $table) {
            $table->boolean('is_auto_response')->default(false)->after('is_reply_by_me');
            $table->integer('ai_confidence')->nullable()->after('is_auto_response');
            $table->string('ai_model')->nullable()->after('ai_confidence');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn(['is_auto_response', 'ai_confidence', 'ai_model']);
        });

        Schema::table('comments', function (Blueprint $table) {
            $table->dropColumn(['is_auto_response', 'ai_confidence', 'ai_model']);
        });
    }
};
