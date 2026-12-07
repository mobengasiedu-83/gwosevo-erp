<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CalendarEventSyncMapping extends Model
{
    protected $fillable = [
        'connection_id',
        'local_event_id',
        'source_type',
        'source_id',
        'remote_event_id',
        'remote_event_key',
        'local_hash',
        'remote_hash',
        'remote_updated_at',
        'last_synced_at',
    ];

    protected function casts(): array
    {
        return [
            'remote_updated_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }
}
