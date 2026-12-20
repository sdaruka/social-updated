<?php

namespace App\Console\Commands;

use App\Models\SocialAccount;
use App\Models\SocialApp;
use Illuminate\Console\Command;

class BackfillSocialAccountAppBindings extends Command
{
    protected $signature = 'social-apps:backfill-account-bindings {--provider=} {--dry-run}';

    protected $description = 'Backfill social_accounts.social_app_id for legacy accounts using active app configs';

    public function handle(): int
    {
        $providers = $this->resolveProviders();
        $dryRun = (bool) $this->option('dry-run');

        foreach ($providers as $provider) {
            $socialApp = $this->resolveSocialApp($provider);
            if (!$socialApp) {
                $this->warn("No active social app found for provider {$provider}. Skipping.");
                continue;
            }

            $query = SocialAccount::query()
                ->where('provider', $provider)
                ->whereNull('social_app_id');

            $count = (clone $query)->count();
            if ($count === 0) {
                $this->line("No legacy accounts to backfill for {$provider}.");
                continue;
            }

            if ($dryRun) {
                $this->info("[dry-run] {$provider}: would bind {$count} account(s) to social_app_id={$socialApp->id} ({$socialApp->name}).");
                continue;
            }

            $updated = $query->update(['social_app_id' => $socialApp->id]);
            $this->info("{$provider}: bound {$updated} account(s) to social_app_id={$socialApp->id} ({$socialApp->name}).");
        }

        return self::SUCCESS;
    }

    /**
     * @return array<int, string>
     */
    private function resolveProviders(): array
    {
        $requested = $this->option('provider');
        if (is_string($requested) && $requested !== '') {
            return [strtolower($requested)];
        }

        return ['facebook', 'instagram', 'google', 'youtube', 'tiktok', 'linkedin', 'twitter'];
    }

    private function resolveSocialApp(string $provider): ?SocialApp
    {
        $candidates = match ($provider) {
            'instagram' => ['facebook', 'instagram'],
            'youtube' => ['google', 'youtube'],
            default => [$provider],
        };

        return SocialApp::query()
            ->where('is_active', true)
            ->whereIn('provider', $candidates)
            ->orderByDesc('id')
            ->first();
    }
}

