<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One stored day of one report block.
 *
 * Unique users are never added across days to obtain a period figure — Google's exact-period answer is
 * what the screens show. These rows exist so the module can prove which days it actually holds, page
 * back through history, and re-fetch a single day when Google revises it.
 */
class GoogleAnalyticsDailyFact extends Model
{
    protected $fillable = [
        'organization_id',
        'google_analytics_connection_id',
        'report',
        'block',
        'dimension_hash',
        'dimension_value',
        'fact_date',
        'metrics',
        'fetched_at',
    ];

    protected function casts(): array
    {
        return [
            'fact_date' => 'date:Y-m-d',
            'metrics' => 'array',
            'fetched_at' => 'datetime',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(GoogleAnalyticsConnection::class, 'google_analytics_connection_id');
    }
}
