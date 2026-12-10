<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One stored Search Console figure for one dimension grain, property and window.
 *
 * A grain is the dimension plus its value: a date, a query, a page URL, a device class or a country.
 * Both the reported window and the window before it are stored, which is what makes a per-row change
 * possible. CTR is stored as a percentage and position as the provider's average rank.
 */
class GoogleSearchConsoleFact extends Model
{
    public const DIMENSIONS = ['date', 'query', 'page', 'device', 'country'];

    protected $fillable = [
        'organization_id',
        'google_search_console_site_id',
        'dimension',
        'search_type',
        'value_hash',
        'dimension_value',
        'period_start',
        'period_end',
        'clicks',
        'impressions',
        'ctr',
        'position',
        'captured_at',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date:Y-m-d',
            'period_end' => 'date:Y-m-d',
            'captured_at' => 'datetime',
            'clicks' => 'integer',
            'impressions' => 'integer',
            'ctr' => 'float',
            'position' => 'float',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(GoogleSearchConsoleSite::class, 'google_search_console_site_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
