<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConnectedDevice extends Model
{
    protected $fillable = [
        'device_id',
        'user_id',
        'session_id',
        'ip_address',
        'user_agent',
        'device_type',
        'os',
        'browser',
        'last_url',
        'force_logout',
        'is_banned',
        'banned_at',
        'ban_reason',
        'last_seen_at',
    ];

    protected $casts = [
        'last_seen_at' => 'datetime',
        'banned_at' => 'datetime',
        'force_logout' => 'boolean',
        'is_banned' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
