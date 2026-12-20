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
        Schema::create('live_broadcasts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('social_account_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 50);
            $table->string('mode', 20)->default('webcam');
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('broadcast_id')->nullable()->index();
            $table->string('live_chat_id')->nullable();
            $table->string('server_url')->nullable();
            $table->text('stream_key')->nullable();
            $table->string('share_url')->nullable();
            $table->string('status', 20)->default('live');
            $table->timestamp('started_at')->nullable()->index();
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->boolean('should_loop')->default(false);
            $table->json('media_ids')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['social_account_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('live_broadcasts');
    }
};
