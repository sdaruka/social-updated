<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class FixSocialAccountTokens extends Command
{
    protected $signature = 'social:fix-tokens {--dry-run : Show what would be done without making changes}';
    protected $description = 'Clear tokens for social accounts that cannot be decrypted (encrypted with old APP_KEY). Users will need to reconnect.';

    public function handle()
    {
        $dryRun = $this->option('dry-run');
        $accounts = DB::table('social_accounts')->whereNull('deleted_at')->get();

        $broken = 0;
        $ok = 0;

        foreach ($accounts as $account) {
            $needsFix = false;

            // Try to decrypt token
            try {
                if ($account->token) {
                    decrypt($account->token);
                }
            } catch (\Exception $e) {
                $needsFix = true;
            }

            // Try to decrypt refresh_token
            try {
                if ($account->refresh_token) {
                    decrypt($account->refresh_token);
                }
            } catch (\Exception $e) {
                $needsFix = true;
            }

            if ($needsFix) {
                $broken++;
                $this->warn("Account ID {$account->id} ({$account->provider} - {$account->name}): BROKEN - cannot decrypt token");

                if (!$dryRun) {
                    try {
                        DB::table('social_accounts')
                            ->where('id', $account->id)
                            ->update([
                                'token' => encrypt('INVALID_RECONNECT_REQUIRED'),
                                'refresh_token' => encrypt('INVALID_RECONNECT_REQUIRED'),
                                'is_active' => false,
                                'updated_at' => now(),
                            ]);
                        $this->line("  → Cleared tokens, marked inactive. User must reconnect.");
                    } catch (\Exception $updateEx) {
                        $this->error("  → Failed to update account {$account->id}: " . $updateEx->getMessage());
                    }
                }
            } else {
                $ok++;
                $this->info("Account ID {$account->id} ({$account->provider} - {$account->name}): OK");
            }
        }

        $this->newLine();
        $this->line("Summary: {$ok} OK, {$broken} broken" . ($dryRun ? ' (dry run - no changes made)' : ' (tokens cleared)'));

        return 0;
    }
}
