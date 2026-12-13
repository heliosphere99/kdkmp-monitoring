<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserSession extends Model
{
    protected $fillable = [
        'session_id',
        'user_id',
        'current_url',
        'current_page_title',
        'ip_address',
        'isp_name',
        'connection_type',
        'device_type',
        'os_name',
        'browser_name',
        'network_type',
        'last_heartbeat_at',
        'force_logout',
    ];

    protected function casts(): array
    {
        return [
            'last_heartbeat_at' => 'datetime',
            'force_logout' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
