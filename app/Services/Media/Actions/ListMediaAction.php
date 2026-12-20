<?php

namespace App\Services\Media\Actions;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ListMediaAction
{
    public function handle(User $user, ?string $type = null, int $limit = 24): LengthAwarePaginator
    {
        $query = $user->media()->latest();

        if ($type) {
            $query->where('type', $type);
        }

        return $query->paginate($limit);
    }
}
