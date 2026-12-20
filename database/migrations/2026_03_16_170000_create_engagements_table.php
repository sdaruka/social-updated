<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('engagements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->foreignId('social_account_id')->constrained()->onDelete('cascade');
            $table->string('platform')->index();
            $table->string('type')->index(); // comment, message, mention, reaction
            $table->string('direction')->default('inbound'); // inbound/outbound
            $table->string('external_id')->nullable()->index();
            $table->string('external_post_id')->nullable()->index();

            $table->string('author_id')->nullable();
            $table->string('author_name')->nullable();
            $table->text('author_avatar')->nullable();
            $table->longText('content')->nullable();
            $table->text('attachment_url')->nullable();
            $table->string('attachment_type')->nullable();

            $table->string('status')->default('open'); // open/resolved/archived
            $table->boolean('is_read')->default(false)->index();
            $table->boolean('is_spam')->default(false)->index();
            $table->string('sentiment')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('published_at')->nullable()->index();

            $table->nullableMorphs('source');
            $table->timestamps();
            $table->softDeletes();

            // Unique constraint that includes deleted_at to allow re-ingestion after soft delete
            $table->unique(['source_type', 'source_id', 'deleted_at'], 'unique_source_soft_delete');
            $table->index(['tenant_id', 'platform', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('engagements');
    }
};
