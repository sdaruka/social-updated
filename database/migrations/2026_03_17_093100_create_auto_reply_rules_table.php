<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('auto_reply_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->string('name');
            $table->string('platform')->nullable();
            $table->string('match_type')->default('contains'); // contains|regex
            $table->string('pattern');
            $table->unsignedBigInteger('template_id');
            $table->decimal('confidence_min', 5, 2)->default(0.0);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'is_active']);
            $table->index(['tenant_id', 'platform']);
            $table->foreign('template_id')->references('id')->on('reply_templates')->onDelete('cascade');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auto_reply_rules');
    }
};
