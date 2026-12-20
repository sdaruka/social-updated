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
        Schema::table('user_commerce_settings', function (Blueprint $table) {
            $table->string('store_name')->after('user_id')->nullable();
        });

        Schema::table('ai_product_generations', function (Blueprint $table) {
            $table->unsignedBigInteger('store_id')->after('user_id')->nullable()->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('user_commerce_settings', function (Blueprint $table) {
            $table->dropColumn('store_name');
        });

        Schema::table('ai_product_generations', function (Blueprint $table) {
            $table->dropColumn('store_id');
        });
    }
};
