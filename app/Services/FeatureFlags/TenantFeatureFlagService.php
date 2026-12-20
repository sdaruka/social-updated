<?php

namespace App\Services\FeatureFlags;

use App\Models\TenantFeatureFlag;
use App\Support\TenantResolver;

class TenantFeatureFlagService
{
    public function isEnabled(string $featureKey, ?int $tenantId = null, ?int $userId = null): bool
    {
        $tenantId = $tenantId ?? TenantResolver::resolveTenantId();

        $defaultEnabled = (bool) config('feature_flags.default_enabled', true);
        $featureDefault = config('feature_flags.defaults.' . $featureKey);
        if ($featureDefault !== null) {
            $defaultEnabled = (bool) $featureDefault;
        }

        if (!$tenantId) {
            return $defaultEnabled;
        }

        $flag = TenantFeatureFlag::query()
            ->where('tenant_id', $tenantId)
            ->where('feature_key', $featureKey)
            ->first();

        if (!$flag) {
            return $defaultEnabled;
        }

        if (!$flag->is_enabled) {
            return false;
        }

        $rollout = (int) $flag->rollout_percentage;
        if ($rollout >= 100) {
            return true;
        }
        if ($rollout <= 0) {
            return false;
        }

        $bucketId = $userId ?? $tenantId;
        return $this->bucket($bucketId, $featureKey) < $rollout;
    }

    private function bucket(int $id, string $featureKey): int
    {
        $buckets = (int) config('feature_flags.rollout_buckets', 100);
        $buckets = $buckets > 0 ? $buckets : 100;

        return abs(crc32($featureKey . ':' . $id)) % $buckets;
    }
}
