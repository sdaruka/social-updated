<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\System\SocialTokenAlertService;
use App\Services\System\SocialTokenHealthService;
use App\Services\System\SocialTokenRefreshService;

class SocialAccountsRefreshCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'social-accounts:refresh
                            {--dry-run : Show eligible accounts without refreshing tokens}
                            {--provider=* : Restrict refresh to one or more providers}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Automatically refresh social media access tokens for active accounts';

    public function __construct(
        private readonly SocialTokenRefreshService $refreshService,
        private readonly SocialTokenHealthService $healthService,
        private readonly SocialTokenAlertService $alertService
    ) {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $dryRun = (bool) $this->option('dry-run');
        $providers = array_values(array_filter(array_map('strtolower', (array) $this->option('provider'))));

        $this->info('Starting social account token refresh process...');

        $accounts = $this->refreshService->eligibleAccounts($providers);

        if ($accounts->isEmpty()) {
            $this->info('No accounts found requiring refresh.');
            return 0;
        }

        $this->info("Found {$accounts->count()} accounts requiring refresh.");

        foreach ($accounts as $account) {
            $result = $this->refreshService->refreshAccount($account, $dryRun, true);
            $status = (string) ($result['status'] ?? 'skipped');

            if ($status === 'dry_run') {
                $this->line(sprintf(
                    '[dry-run] account=%d provider=%s expires_at=%s',
                    $account->id,
                    $account->provider,
                    $result['expires_at'] ?? 'null'
                ));
            } elseif ($status === 'success') {
                $this->info("Successfully refreshed token for {$account->provider} account: {$account->id}");
            } elseif ($status === 'failed') {
                $this->error("Failed to refresh token for account {$account->id}: " . ($result['error'] ?? 'unknown'));
                if (($result['auto_disabled'] ?? false) === true) {
                    $this->warn("Auto-disabled account {$account->id} after repeated credential failures.");
                }
            } else {
                $this->warn("Skipped account {$account->id}: " . ($result['message'] ?? 'Not eligible'));
            }
        }

        if (!$dryRun) {
            $metrics = $this->healthService->widgetMetrics();
            $alertResult = $this->alertService->evaluateAndDispatch($metrics);
            if (($alertResult['sent'] ?? 0) > 0) {
                $this->warn('Dispatched token-ops alerts: ' . implode(', ', $alertResult['alerts']));
            }
        }

        $this->info('Token refresh process completed.');
        return 0;
    }
}
