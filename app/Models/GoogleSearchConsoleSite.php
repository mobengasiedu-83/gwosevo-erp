<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoogleSearchConsoleSite extends Model
{
    protected $fillable = [
        'organization_id',
        'is_active',
        'site_url',
        'product_name',
        'refresh_token',
        'connected_at',
        'last_checked_at',
        'last_error',
    ];

    protected $hidden = ['refresh_token'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'refresh_token' => 'encrypted',
            'connected_at' => 'datetime',
            'last_checked_at' => 'datetime',
        ];
    }
}
