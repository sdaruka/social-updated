<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('social_apps', 'previous_client_secret') || !Schema::hasColumn('social_apps', 'secret_rotated_at')) {
            Schema::table('social_apps', function (\Illuminate\Database\Schema\Blueprint $table) {
                if (!Schema::hasColumn('social_apps', 'previous_client_secret')) {
                    $table->text('previous_client_secret')->nullable()->after('client_secret');
                }
                if (!Schema::hasColumn('social_apps', 'secret_rotated_at')) {
                    $table->timestamp('secret_rotated_at')->nullable()->after('previous_client_secret');
                }
            });
        }

        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE social_apps MODIFY client_secret TEXT NULL');
        } elseif ($driver === 'pgsql') {
            DB::statement('ALTER TABLE social_apps ALTER COLUMN client_secret TYPE TEXT');
        }

        DB::table('social_apps')
            ->whereNotNull('client_secret')
            ->orderBy('id')
            ->chunkById(100, function ($apps): void {
                foreach ($apps as $app) {
                    $secret = $app->client_secret;
                    if (!is_string($secret) || $secret === '') {
                        continue;
                    }

                    if ($this->isEncrypted($secret)) {
                        continue;
                    }

                    DB::table('social_apps')
                        ->where('id', $app->id)
                        ->update(['client_secret' => Crypt::encryptString($secret)]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('social_apps', function (\Illuminate\Database\Schema\Blueprint $table) {
            if (Schema::hasColumn('social_apps', 'previous_client_secret')) {
                $table->dropColumn('previous_client_secret');
            }
            if (Schema::hasColumn('social_apps', 'secret_rotated_at')) {
                $table->dropColumn('secret_rotated_at');
            }
        });
    }

    private function isEncrypted(string $value): bool
    {
        try {
            Crypt::decryptString($value);
            return true;
        } catch (\Throwable) {
            return false;
        }
    }
};
