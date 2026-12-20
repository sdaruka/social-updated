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
            $table->string('external_post_title')->nullable()->after('post_id');
            $table->text('external_post_content')->nullable()->after('external_post_title');
            $table->text('external_post_thumbnail')->nullable()->after('external_post_content');
            $table->string('external_post_url')->nullable()->after('external_post_thumbnail');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('comments', function (Blueprint $table) {
            $table->dropColumn([
                'external_post_title',
                'external_post_content',
                'external_post_thumbnail',
                'external_post_url'
            ]);
        });
    }
};
