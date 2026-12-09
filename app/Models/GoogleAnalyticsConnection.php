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
        'display_name',
        'timezone',
        'currency',
        'validation_status',
        'validated_at',
        'validation_message',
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
            'validated_at' => 'datetime',
            'last_reported_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(GoogleAnalyticsSnapshot::class);
    }

    public function reportSnapshots(): HasMany
    {
        return $this->hasMany(GoogleAnalyticsReportSnapshot::class);
    }

    /** The label the reporting screens show for this property. */
    public function label(): string
    {
        foreach (['display_name', 'product_name'] as $attribute) {
            if (filled($this->{$attribute})) {
                return (string) $this->{$attribute};
            }
        }

        return 'GA4 Property '.$this->property_id;
    }
}
