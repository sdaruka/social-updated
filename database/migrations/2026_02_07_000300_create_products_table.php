<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('sku')->nullable()->index();
            $table->string('status', 30)->default('draft');
            $table->unsignedBigInteger('external_id')->nullable()->index();
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        if (Schema::hasTable('product_gst_profiles')) {
            Schema::table('product_gst_profiles', function (Blueprint $table) {
                $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
