<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;

class PageView extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'session_id',
        'ip_address',
        'path',
        'method',
        'referrer',
        'user_agent',
        'country',
        'country_name',
        'city',
        'latitude',
        'longitude',
        'device_type',
        'browser',
        'os',
        'visited_at',
    ];

    protected $casts = [
        'visited_at' => 'datetime',
        'latitude' => 'decimal:7',
        'longitude' => 'decimal:7',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeToday(Builder $query): Builder
    {
        return $query->whereDate('visited_at', today());
    }

    public function scopeThisWeek(Builder $query): Builder
    {
        return $query->where('visited_at', '>=', now()->startOfWeek());
    }

    public function scopeThisMonth(Builder $query): Builder
    {
        return $query->where('visited_at', '>=', now()->startOfMonth());
    }

    public function scopeSince(Builder $query, string $period): Builder
    {
        $days = match ($period) {
            '7d' => 7,
            '30d' => 30,
            '90d' => 90,
            default => 30,
        };

        return $query->where('visited_at', '>=', now()->subDays($days));
    }

    public function scopeActive(Builder $query, int $minutes = 5): Builder
    {
        return $query->where('visited_at', '>=', now()->subMinutes($minutes));
    }
}
