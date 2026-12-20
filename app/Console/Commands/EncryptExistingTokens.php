<?php

namespace App\Console\Commands;

use App\Models\SocialAccount;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * One-time command to encrypt existing plaintext social account tokens.
 *
 * After adding 'encrypted' cast to SocialAccount model, existing plaintext
 * tokens need to be re-saved so Laravel can encrypt them at rest.
 *
 * Usage: php artisan tokens:encrypt-existing
 *
 * This command is idempotent — it safely skips already-encrypted tokens.
 */
class EncryptExistingTokens extends Command
{
    protected $signature = 'tokens:encrypt-existing';
    protected $description = 'One-time migration: encrypt existing plaintext social account tokens';

    public function handle()
    {
        $this->info('Encrypting existing social account tokens...');

        // Read tokens directly from DB (bypassing the encrypted cast)
        $accounts = DB::table('social_accounts')
            ->whereNotNull('token')
            ->get(['id', 'token', 'refresh_token']);

        $encrypted = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($accounts as $account) {
            try {
                // Check if already encrypted (Laravel encrypted values start with 'eyJ')
                $isAlreadyEncrypted = str_starts_with($account->token ?? '', 'eyJ')
                    && $this->isValidEncrypted($account->token);

                if ($isAlreadyEncrypted) {
                    $skipped++;
                    continue;
                }

                // Encrypt and update directly in DB
                $updates = [];

                if ($account->token) {
                    $updates['token'] = Crypt::encryptString($account->token);
                }

                if ($account->refresh_token) {
                    $updates['refresh_token'] = Crypt::encryptString($account->refresh_token);
                }

                if (!empty($updates)) {
                    DB::table('social_accounts')
                        ->where('id', $account->id)
                        ->update($updates);
                    $encrypted++;
                }
            } catch (\Exception $e) {
                $failed++;
                $this->error("Failed to encrypt token for account #{$account->id}: {$e->getMessage()}");
                Log::error("Token encryption migration failed for account #{$account->id}", [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Done! Encrypted: {$encrypted}, Skipped (already encrypted): {$skipped}, Failed: {$failed}");

        if ($failed > 0) {
            $this->warn("Some tokens failed to encrypt. Check logs for details.");
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * Check if a string is a valid Laravel encrypted value.
     */
    private function isValidEncrypted(string $value): bool
    {
        try {
            Crypt::decryptString($value);
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }
}
