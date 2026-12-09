<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One stored read-only figure snapshot for a marketing platform connection.
 *
 * The reporter keeps human-readable strings ("1,234", "12.3 %"), so the figures column is stored as
 * JSON and parsed by MarketingPlatformFigures when a report is rendered. Nothing here can identify a
 * person: the provider checks only return account level totals.
 */
class ConnectorSnapshot extends Model
{
    protected $fillable = [
        'organization_id',
        'provider',
        'marketing_platform_connection_id',
        'source',
        'captured_at',
        'summary',
        'figures',
    ];

    protected function casts(): array
    {
        return [
            'captured_at' => 'datetime',
            'figures' => 'array',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(MarketingPlatformConnection::class, 'marketing_platform_connection_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
