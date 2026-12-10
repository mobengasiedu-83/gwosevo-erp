<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One verified Search Console property mapped to a product, independently of any GA4 property.
 *
 * The stored identifier is exactly what Google reports (a `sc-domain:` domain property or a full
 * URL-prefix property), because Search Console matches properties literally. A row also keeps the
 * search type it reports and the source timezone of its dates, so a stored window is never guessed.
 */
class GoogleSearchConsoleSite extends Model
{
    /** Search types the Search Analytics API accepts. */
    public const SEARCH_TYPES = ['web', 'image', 'video', 'news', 'discover', 'googleNews'];

    protected $fillable = [
        'organization_id',
        'is_active',
        'site_url',
        'search_type',
        'timezone',
        'product_name',
        'refresh_token',
        'connected_at',
        'last_synced_at',
        'sitemaps_checked_at',
        'last_checked_at',
        'last_error',
    ];

    protected $hidden = ['refresh_token'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'refresh_token' => 'encrypted',
            'connected_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'sitemaps_checked_at' => 'datetime',
            'last_checked_at' => 'datetime',
        ];
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(GoogleSearchConsoleSnapshot::class);
    }

    public function facts(): HasMany
    {
        return $this->hasMany(GoogleSearchConsoleFact::class);
    }

    public function sitemaps(): HasMany
    {
        return $this->hasMany(GoogleSearchConsoleSitemap::class);
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(GoogleSearchConsoleInspection::class);
    }

    /**
     * Whether a URL belongs to this property.
     *
     * A domain property covers its host and every subdomain; a URL-prefix property covers exactly the
     * path prefix it was verified for. Anything else is refused before Google is contacted, because
     * inspecting a URL outside the property would only return an error.
     */
    public function coversUrl(string $url): bool
    {
        $url = trim($url);
        if ($url === '') {
            return false;
        }

        $siteUrl = trim((string) $this->site_url);
        if (str_starts_with($siteUrl, 'sc-domain:')) {
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            $domain = strtolower(substr($siteUrl, strlen('sc-domain:')));
            if ($host === '' || $domain === '') {
                return false;
            }

            return $host === $domain || str_ends_with($host, '.'.$domain);
        }

        $target = strtolower($url);
        $prefix = strtolower($siteUrl);

        return $target === $prefix || str_starts_with($target, rtrim($prefix, '/').'/');
    }
}
