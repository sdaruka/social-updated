<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_analytics', function (Blueprint $table) {
            $table->id();
            $table->date('date')->index();
            $table->string('metric_type', 50);
            $table->string('metric_key', 200);
            $table->unsignedBigInteger('value')->default(0);
            $table->timestamps();

            $table->unique(['date', 'metric_type', 'metric_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_analytics');
    }
};
