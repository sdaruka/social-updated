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
        Schema::table('posts', function (Blueprint $table) {
            if (!Schema::hasColumn('posts', 'hashtags')) {
                $table->text('hashtags')->nullable()->after('content');
            }

            // On SQLite, we just change to string to allow any status including 'processing'
            // On MySQL/MariaDB, change() will handle the ENUM update if dbal is present
            $table->string('status')->default('draft')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropColumn('hashtags');
            // Reverting status to enum is complex across drivers, leaving as string is safer
        });
    }
};
