<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('media', 'status')) {
            return;
        }

        Schema::table('media', function (Blueprint $table) {
            $table->string('status', 30)->default('pending')->after('type');
            $table->string('optimized_path')->nullable()->after('thumbnail_path');
            $table->json('metadata')->nullable()->after('optimized_path');
            $table->text('error_message')->nullable()->after('metadata');
        });
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->dropColumn(['status', 'optimized_path', 'metadata', 'error_message']);
        });
    }
};
