<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoogleAnalyticsConnection extends Model
{
    protected $fillable = [
        'organization_id',
        'property_id',
        'refresh_token',
        'connected_at',
        'last_reported_at',
    ];

    protected $hidden = ['refresh_token'];

    protected function casts(): array
    {
        return [
            'refresh_token' => 'encrypted',
            'connected_at' => 'datetime',
            'last_reported_at' => 'datetime',
        ];
    }
}
