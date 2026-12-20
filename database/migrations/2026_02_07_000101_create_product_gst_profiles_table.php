<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('product_gst_profiles')) {
            return;
        }

        Schema::create('product_gst_profiles', function (Blueprint $table) {
            $table->id();
            // products table may be created by a later migration timestamp on fresh installs
            $table->unsignedBigInteger('product_id');
            $table->foreignId('gst_slab_definition_id')->nullable()->constrained()->nullOnDelete();
            $table->string('hsn_sac_code', 20)->nullable();
            $table->decimal('gst_rate', 5, 2)->nullable();
            $table->enum('tax_category', ['cgst_sgst', 'igst', 'none'])->default('none');
            $table->boolean('input_tax_credit')->default(false);
            $table->boolean('gst_enabled')->default(false);
            $table->string('woo_tax_class', 64)->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index('product_id');

            if (Schema::hasTable('products')) {
                $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_gst_profiles');
    }
};
