<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One stored reporting block for a mapped GA4 property.
 *
 * A block is the normalised answer to one provider query (the exact-period totals, one channel
 * breakdown, one geography table, ...). Keeping the normalised rows means the dashboard can render a
 * readable, labelled report long after the access token has expired, and can say how old the figures
 * are instead of guessing.
 */
class GoogleAnalyticsReportSnapshot extends Model
{
    protected $fillable = [
        'organization_id',
        'google_analytics_connection_id',
        'report',
        'block',
        'filter_key',
        'period_start',
        'period_end',
        'status',
        'captured_at',
        'dimensions',
        'metrics',
        'rows',
        'totals',
        'previous_totals',
        'trend',
        'warnings',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'captured_at' => 'datetime',
            'dimensions' => 'array',
            'metrics' => 'array',
            'rows' => 'array',
            'totals' => 'array',
            'previous_totals' => 'array',
            'trend' => 'array',
            'warnings' => 'array',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(GoogleAnalyticsConnection::class, 'google_analytics_connection_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
