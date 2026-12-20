<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

use Illuminate\Database\Eloquent\Prunable;

class AIUsageLog extends Model
{
    use Prunable;

    protected $fillable = [
        'user_id',
        'provider',
        'model',
        'tokens_used',
        'cost',
    ];

    protected $casts = [
        'cost' => 'decimal:4',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the prunable model query.
     */
    public function prunable()
    {
        return static::where('created_at', '<=', now()->subDays(30));
    }
}
