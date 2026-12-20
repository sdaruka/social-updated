<?php

namespace App\Console\Commands;

use App\Models\SocialAccount;
use App\Services\Social\FacebookService;
use Illuminate\Console\Command;

class MetaResubscribePagesCommand extends Command
{
    protected $signature = 'social:meta-resubscribe-pages
        {--account= : Specific social_accounts.id}
        {--user= : Filter by user_id}
        {--dry-run : Show targets without subscribing}';

    protected $description = 'Resubscribe connected Facebook Pages to app webhooks (feed/messages).';

    public function handle(FacebookService $facebookService): int
    {
        $query = SocialAccount::query()
            ->where('provider', 'facebook')
            ->whereNull('deleted_at')
            ->where('is_active', true);

        if ($this->option('account')) {
            $query->where('id', (int) $this->option('account'));
        }

        if ($this->option('user')) {
            $query->where('user_id', (int) $this->option('user'));
        }

        $accounts = $query->get();
        if ($accounts->isEmpty()) {
            $this->warn('No matching active Facebook accounts found.');
            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $ok = 0;
        $fail = 0;

        foreach ($accounts as $account) {
            $this->line("Page {$account->id} | user {$account->user_id} | {$account->name} ({$account->provider_account_id})");

            if ($dryRun) {
                continue;
            }

            $result = $facebookService->subscribePageToWebhooks(
                (string) $account->provider_account_id,
                (string) $account->token
            );

            if ($result['success'] ?? false) {
                $ok++;
                $this->info('  -> subscribed');
            } else {
                $fail++;
                $this->error('  -> failed: ' . ($result['error'] ?? 'unknown error'));
            }
        }

        if (!$dryRun) {
            $this->newLine();
            $this->line("Done. success={$ok}, failed={$fail}");
        }

        return self::SUCCESS;
    }
}

