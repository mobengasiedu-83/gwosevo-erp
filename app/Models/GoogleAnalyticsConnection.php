<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GoogleAnalyticsConnection extends Model
{
    protected $fillable = [
        'organization_id',
        'is_active',
        'property_id',
        'product_name',
        'platform',
        'business_owner',
        'technical_owner',
        'sync_frequency',
        'refresh_token',
        'connected_at',
        'last_reported_at',
        'last_synced_at',
        'last_error',
    ];

    protected $hidden = ['refresh_token'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'refresh_token' => 'encrypted',
            'connected_at' => 'datetime',
            'last_reported_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(GoogleAnalyticsSnapshot::class);
    }
}
