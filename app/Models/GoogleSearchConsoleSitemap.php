<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One submitted sitemap as Search Console last reported it.
 *
 * The ERP only lists sitemaps; it never submits, deletes or pings one. A row keeps the provider's own
 * last read and last download times plus its warning and error counts, so an operator can see that a
 * sitemap is stale or broken without opening Search Console.
 */
class GoogleSearchConsoleSitemap extends Model
{
    protected $fillable = [
        'organization_id',
        'google_search_console_site_id',
        'path',
        'type',
        'last_submitted',
        'last_downloaded',
        'is_pending',
        'is_sitemap_index',
        'errors',
        'warnings',
        'contents',
        'captured_at',
    ];

    protected function casts(): array
    {
        return [
            'last_submitted' => 'datetime',
            'last_downloaded' => 'datetime',
            'is_pending' => 'boolean',
            'is_sitemap_index' => 'boolean',
            'errors' => 'integer',
            'warnings' => 'integer',
            'contents' => 'array',
            'captured_at' => 'datetime',
        ];
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(GoogleSearchConsoleSite::class, 'google_search_console_site_id');
    }
}
