<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('repurpose_jobs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_id')->constrained('media')->cascadeOnDelete();
            $table->enum('status', ['pending', 'processing', 'completed', 'failed', 'cancelled'])->default('pending');
            $table->json('platforms');
            $table->json('metadata')->nullable();
            $table->integer('progress_percentage')->default(0);
            $table->decimal('total_cost', 10, 4)->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'created_at']);
        });

        Schema::create('repurpose_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repurpose_job_id')->constrained()->cascadeOnDelete();
            $table->string('platform');
            $table->enum('type', ['video', 'subtitle', 'caption', 'thumbnail']);
            $table->string('path')->nullable();
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['repurpose_job_id', 'type']);
        });

        Schema::create('repurpose_job_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('repurpose_job_id')->constrained()->cascadeOnDelete();
            $table->string('step_name');
            $table->enum('status', ['pending', 'running', 'completed', 'failed'])->default('pending');
            $table->text('message')->nullable();
            $table->timestamps();

            $table->index(['repurpose_job_id', 'step_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('repurpose_job_progress');
        Schema::dropIfExists('repurpose_assets');
        Schema::dropIfExists('repurpose_jobs');
    }
};
