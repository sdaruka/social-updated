<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserCommerceSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'store_name',
        'store_url',
        'consumer_key',
        'consumer_secret',
        'currency',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'consumer_key' => 'encrypted',
        'consumer_secret' => 'encrypted',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
