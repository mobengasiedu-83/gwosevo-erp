<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One advertising account that reports campaign-level figures into the ERP.
 *
 * The credentials stay on the connector connection it points at, so an account is never asked for the
 * same token twice and rotating a credential keeps its stored figures. The profile adds what only
 * reporting needs: the product it belongs to, the attribution window its conversions are read with,
 * and the account currency and timezone the provider reports, which are never guessed from the ERP
 * locale.
 */
class AdAccount extends Model
{
    /** Providers whose daily facts this phase stores. */
    public const PROVIDERS = ['google_ads', 'meta_ads'];

    /** The grains a figure is stored at. They are separate rows and are never added together. */
    public const LEVELS = ['campaign', 'ad_group', 'ad'];

    protected $fillable = [
        'organization_id',
        'marketing_platform_connection_id',
        'provider',
        'product_name',
        'attribution_window',
        'currency',
        'timezone',
        'is_active',
        'last_synced_at',
        'last_error',
        'last_summary',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_synced_at' => 'datetime',
            'last_summary' => 'array',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(MarketingPlatformConnection::class, 'marketing_platform_connection_id');
    }

    public function facts(): HasMany
    {
        return $this->hasMany(AdDailyFact::class);
    }

    public function entities(): HasMany
    {
        return $this->hasMany(AdEntity::class);
    }

    /**
     * The attribution windows a Meta account may be read with.
     *
     * Google Ads reports conversions under its own conversion actions, so its window is the provider
     * default and is labelled as such instead of pretending to be a choice.
     *
     * @return array<string, string>
     */
    public static function attributionOptions(string $provider): array
    {
        if ($provider === 'meta_ads') {
            return [
                '7d_click+1d_view' => '7-day click and 1-day view',
                '1d_click+1d_view' => '1-day click and 1-day view',
                '7d_click' => '7-day click',
                '1d_view' => '1-day view',
            ];
        }

        return ['provider_default' => 'Provider default (Google conversion actions)'];
    }

    /** A short name for the account in a table or a notice. */
    public function displayName(): string
    {
        $label = trim((string) ($this->connection?->label ?? ''));
        if ($label !== '') {
            return $label;
        }

        $identifier = trim((string) ($this->connection?->account_identifier ?? ''));

        return $identifier !== '' ? $identifier : 'Advertising account #'.$this->id;
    }
}
