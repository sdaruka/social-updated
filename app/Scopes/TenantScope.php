<?php

namespace App\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

class TenantScope implements Scope
{
    /**
     * Apply the scope to a given Eloquent query.
     *
     * @param  Builder<Builder>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        $tenantId = $this->resolveTenantId();

        if ($tenantId !== null) {
            $builder->where($builder->getModel()->getTable() . '.tenant_id', $tenantId);
        }
    }

    /**
     * Resolve the current tenant ID from context.
     */
    private function resolveTenantId(): ?int
    {
        // Check if tenant_id is bound in the container (from middleware)
        if (app()->bound('tenant_id')) {
            return (int) app('tenant_id');
        }

        // Fallback to authenticated user's tenant
        if (Auth::check()) {
            $user = Auth::user();
            if (method_exists($user, 'tenantId')) {
                return (int) $user->tenantId();
            }
            if (isset($user->tenant_id)) {
                return (int) $user->tenant_id;
            }
        }

        return null;
    }
}
