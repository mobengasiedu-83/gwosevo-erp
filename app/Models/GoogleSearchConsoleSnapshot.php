<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One settled Search Console reporting window for a verified property.
 *
 * A snapshot holds the account totals plus the daily series, the top queries and the top pages that
 * the provider returned for the same window, so the search performance screen never contacts Google
 * while someone is reading it.
 */
class GoogleSearchConsoleSnapshot extends Model
{
    protected $fillable = [
        'organization_id',
        'google_search_console_site_id',
        'period_start',
        'period_end',
        'search_type',
        'captured_at',
        'totals',
        'previous_totals',
        'daily',
        'queries',
        'pages',
        'coverage',
        'incomplete',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date:Y-m-d',
            'period_end' => 'date:Y-m-d',
            'captured_at' => 'datetime',
            'totals' => 'array',
            'previous_totals' => 'array',
            'daily' => 'array',
            'queries' => 'array',
            'pages' => 'array',
            'coverage' => 'array',
            'incomplete' => 'array',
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
