<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CalendarSyncConnection extends Model
{
    protected $fillable = [
        'organization_id',
        'user_id',
        'provider',
        'provider_account_id',
        'account_email',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'sync_cursor',
        'sync_window_start',
        'sync_window_end',
        'connected_at',
        'last_synced_at',
    ];

    protected $hidden = ['access_token', 'refresh_token', 'sync_cursor'];

    protected function casts(): array
    {
        return [
            'account_email' => 'encrypted',
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'sync_cursor' => 'encrypted',
            'token_expires_at' => 'datetime',
            'sync_window_start' => 'datetime',
            'sync_window_end' => 'datetime',
            'connected_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }
}
