<?php

namespace App\Services\AI;

use App\Models\User;
use App\Models\AIUsageLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class QuotaService
{
    /**
     * Get the AI cost limit for a user (40% of their plan price OR $1 for trials)
     */
    public function getLimit(User $user): float
    {
        $plan = $user->plan;

        // Handle trial users (e.g. users on a plan with price 0 or specifically marked)
        if (!$plan || (float) $plan->price <= 0) {
            return 1.0000; // $1.00 free credit for trials
        }

        return $this->fromUnits((int) round(((float) $plan->price * 0.40) * $this->multiplier()));
    }

    /**
     * Get the current month's total AI cost for a user
     */
    public function getCurrentUsage(User $user): float
    {
        $sum = AIUsageLog::where('user_id', $user->id)
            ->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year)
            ->sum('cost');

        return $this->toAmount($sum);
    }

    public function getWalletBalance(User $user): float
    {
        return $this->toAmount($user->ai_balance ?? 0);
    }

    public function getTotalAvailable(User $user): float
    {
        return $this->fromUnits($this->toUnits($this->getLimit($user)) + $this->toUnits($this->getWalletBalance($user)));
    }

    public function getRemaining(User $user): float
    {
        $remaining = $this->toUnits($this->getTotalAvailable($user)) - $this->toUnits($this->getCurrentUsage($user));
        return $this->fromUnits(max(0, $remaining));
    }

    /**
     * Check if the user is within their AI quota (Plan Limit + Purchased Balance)
     */
    public function canUse(User $user, float $estimatedCost = 0): bool
    {
        // Admins bypass quota
        $role = strtolower(trim($user->role));
        if ($role === 'admin' || $role === 'super admin') {
            return true;
        }

        $estimatedUnits = max(0, $this->toUnits($estimatedCost));
        $availableUnits = $this->toUnits($this->getTotalAvailable($user));
        $currentUnits = $this->toUnits($this->getCurrentUsage($user));

        return ($currentUnits + $estimatedUnits) <= $availableUnits;
    }

    /**
     * Get the usage percentage
     */
    public function getUsagePercentage(User $user): float
    {
        $totalLimit = $this->getTotalAvailable($user);
        if ($totalLimit <= 0) {
            return 0.0;
        }

        $currentUsage = $this->getCurrentUsage($user);
        return round(($currentUsage / $totalLimit) * 100, 2);
    }

    /**
     * Check if a notification should be sent (80% reached)
     */
    public function shouldNotify(User $user): bool
    {
        $percentage = $this->getUsagePercentage($user);
        return $percentage >= 80 && $percentage < 100;
    }

    /**
     * Persist AI usage and debit wallet only for overflow beyond plan limit.
     */
    public function recordUsage(User $user, string $provider, string $model, ?int $tokensUsed, float $cost): AIUsageLog
    {
        $costUnits = max(0, $this->toUnits($cost));

        return DB::transaction(function () use ($user, $provider, $model, $tokensUsed, $costUnits): AIUsageLog {
            $lockedUser = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            $beforeUnits = $this->toUnits($this->getCurrentUsage($lockedUser));
            $planLimitUnits = $this->toUnits($this->getLimit($lockedUser));
            $afterUnits = $beforeUnits + $costUnits;

            $overflowBefore = max(0, $beforeUnits - $planLimitUnits);
            $overflowAfter = max(0, $afterUnits - $planLimitUnits);
            $walletDebitUnits = max(0, $overflowAfter - $overflowBefore);

            if ($walletDebitUnits > 0) {
                $walletUnits = $this->toUnits($lockedUser->ai_balance ?? 0);
                $safeDebit = min($walletUnits, $walletDebitUnits);

                if ($safeDebit < $walletDebitUnits) {
                    Log::warning('AI wallet debit clipped due to insufficient balance', [
                        'user_id' => $lockedUser->id,
                        'requested_debit' => $this->fromUnits($walletDebitUnits),
                        'applied_debit' => $this->fromUnits($safeDebit),
                        'wallet_before' => $this->fromUnits($walletUnits),
                    ]);
                }

                $lockedUser->ai_balance = $this->fromUnits(max(0, $walletUnits - $safeDebit));
                $lockedUser->save();
            }

            return AIUsageLog::create([
                'user_id' => $lockedUser->id,
                'provider' => $provider,
                'model' => $model,
                'tokens_used' => $tokensUsed,
                'cost' => $this->fromUnits($costUnits),
            ]);
        });
    }

    private function toAmount(mixed $value): float
    {
        return $this->fromUnits($this->toUnits($value));
    }

    private function toUnits(mixed $value): int
    {
        return (int) round(((float) $value) * $this->multiplier());
    }

    private function fromUnits(int $units): float
    {
        return round($units / $this->multiplier(), $this->precision());
    }

    private function multiplier(): int
    {
        return 10 ** $this->precision();
    }

    private function precision(): int
    {
        return max(2, min(6, (int) config('ai.billing_precision', 4)));
    }
}
