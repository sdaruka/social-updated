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
        Schema::table('social_accounts', function (Blueprint $table) {
            // Drop the old unique index
            $table->dropUnique(['provider', 'provider_account_id']);
            
            // Add the new composite unique index including user_id
            $table->unique(['user_id', 'provider', 'provider_account_id'], 'social_accounts_user_provider_account_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('social_accounts', function (Blueprint $table) {
            $table->dropUnique('social_accounts_user_provider_account_unique');
            $table->unique(['provider', 'provider_account_id']);
        });
    }
};
