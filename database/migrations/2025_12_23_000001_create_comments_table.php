<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('social_account_id')->constrained()->onDelete('cascade');
            $table->string('external_id')->index(); // ID on the remote platform
            $table->foreignId('parent_id')->nullable()->constrained('comments')->onDelete('cascade');
            
            $table->string('author_name')->nullable();
            $table->text('author_avatar')->nullable();
            $table->text('content')->nullable();
            $table->string('platform'); // youtube, tiktok, etc.
            
            $table->boolean('is_reply_by_me')->default(false);
            $table->timestamp('published_at')->nullable();
            
            $table->timestamps();

            // Compound index for uniqueness (provider + ID)
            $table->unique(['social_account_id', 'external_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('comments');
    }
};
