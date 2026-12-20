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
        Schema::table('comments', function (Blueprint $table) {
            $table->string('external_post_id')->nullable()->after('external_id')->index();
            $table->foreignId('post_id')->nullable()->after('external_post_id')->constrained()->nullOnDelete();
            $table->boolean('is_spam')->default(false)->after('is_reply_by_me');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('comments', function (Blueprint $table) {
            $table->dropForeign(['post_id']);
            $table->dropColumn(['external_post_id', 'post_id', 'is_spam']);
        });
    }
};
