<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One sampled URL inspection for a verified Search Console property.
 *
 * The URL Inspection API answers for a single URL at a time and is quota limited, so a row is one
 * request and its answer, never a site-wide index count. A deferred row records that the daily quota
 * was already spent and that nothing was asked of Google.
 */
class GoogleSearchConsoleInspection extends Model
{
    public const STATUSES = ['queued', 'running', 'completed', 'failed', 'deferred'];

    protected $fillable = [
        'organization_id',
        'google_search_console_site_id',
        'url',
        'url_hash',
        'requested_by',
        'status',
        'verdict',
        'coverage_state',
        'indexing_state',
        'robots_txt_state',
        'page_fetch_state',
        'canonical_url',
        'crawled_at',
        'inspected_at',
        'error',
    ];

    protected function casts(): array
    {
        return [
            'crawled_at' => 'datetime',
            'inspected_at' => 'datetime',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(GoogleSearchConsoleSite::class, 'google_search_console_site_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
