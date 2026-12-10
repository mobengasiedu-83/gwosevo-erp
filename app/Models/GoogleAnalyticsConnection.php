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
        'token_state',
        'token_checked_at',
        'sync_paused_at',
        'last_health_status',
        'last_health_check_at',
        'last_successful_sync_at',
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
            'token_checked_at' => 'datetime',
            'sync_paused_at' => 'datetime',
            'last_health_check_at' => 'datetime',
            'last_successful_sync_at' => 'datetime',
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

    public function syncRuns(): HasMany
    {
        return $this->hasMany(GoogleAnalyticsSyncRun::class);
    }

    /**
     * Whether this property may be read now.
     *
     * A disabled property, one without a connected Google account, or one whose authorisation Google
     * rejected is skipped instead of being asked again: pausing stops new reads and never deletes the
     * figures already stored.
     */
    public function syncAllowed(): bool
    {
        // A row created in this request has not read its database default yet, so a missing value
        // means enabled. A disabled property or a rejected authorisation is skipped instead of asked.
        return ($this->is_active ?? true)
            && filled($this->refresh_token)
            && (string) ($this->token_state ?? 'ok') !== 'reconnect_required';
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
