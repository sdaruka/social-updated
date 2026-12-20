<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

class DailyAnalytics extends Model
{
    protected $table = 'daily_analytics';

    protected $fillable = [
        'date',
        'metric_type',
        'metric_key',
        'value',
    ];

    protected $casts = [
        'date' => 'date',
        'value' => 'integer',
    ];

    public function scopeForPeriod(Builder $query, string $period): Builder
    {
        $days = match ($period) {
            '7d' => 7,
            '30d' => 30,
            '90d' => 90,
            default => 30,
        };

        return $query->where('date', '>=', now()->subDays($days)->toDateString());
    }

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('metric_type', $type);
    }
}
