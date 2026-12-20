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
        Schema::table('analytics_snapshots', function (Blueprint $table) {
            if (!Schema::hasColumn('analytics_snapshots', 'likes')) {
                $table->integer('likes')->default(0)->after('engagement');
            }
            if (!Schema::hasColumn('analytics_snapshots', 'comments')) {
                $table->integer('comments')->default(0)->after('likes');
            }
            if (!Schema::hasColumn('analytics_snapshots', 'shares')) {
                $table->integer('shares')->default(0)->after('comments');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('analytics_snapshots', function (Blueprint $table) {
            $toDrop = [];

            if (Schema::hasColumn('analytics_snapshots', 'likes')) {
                $toDrop[] = 'likes';
            }
            if (Schema::hasColumn('analytics_snapshots', 'comments')) {
                $toDrop[] = 'comments';
            }
            if (Schema::hasColumn('analytics_snapshots', 'shares')) {
                $toDrop[] = 'shares';
            }

            if (!empty($toDrop)) {
                $table->dropColumn($toDrop);
            }
        });
    }
};
