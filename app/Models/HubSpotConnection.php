<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HubSpotConnection extends Model
{
    protected $table = 'hubspot_connections';

    protected $fillable = [
        'organization_id',
        'is_active',
        'portal_id',
        'refresh_token',
        'next_after',
        'import_complete',
        'last_imported_at',
        'connected_at',
    ];

    protected $hidden = ['refresh_token'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'refresh_token' => 'encrypted',
            'import_complete' => 'boolean',
            'last_imported_at' => 'datetime',
            'connected_at' => 'datetime',
        ];
    }
}
