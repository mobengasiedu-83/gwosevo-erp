<?php

namespace App\Domain\Integrations;

use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleSearchConsoleSite;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Read-only Google Search Console access for one configured property.
 *
 * The connector proves that the authorised Google account can read the exact property identifier,
 * reads settled Search performance for the grains the module reports (date, query, page, device and
 * country), lists the property's submitted sitemaps and inspects one URL on demand. Sitemaps are never
 * submitted or removed and indexing is never requested, so only the read-only `webmasters.readonly`
 * scope is asked for.
 *
 * The access token is cached per property until shortly before Google expires it, because refreshing
 * on every request would spend a token request per block and two workers refreshing at once would
 * invalidate each other's answer.
 */
class GoogleSearchConsoleReporter
{
    private const API_BASE = 'https://www.googleapis.com/webmasters/v3';

    private const INSPECTION_BASE = 'https://searchconsole.googleapis.com/v1';

    private const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';

    private const CACHE_PREFIX = 'gsc:access-token:';

    /** Google pages the Search Analytics API by startRow; a page is capped well below the maximum. */
    private const PAGE_SIZE = 250;

    /**
     * Confirm provider access for one site and read a small settled Search performance window.
     *
     * Search Console reporting lags by roughly two days, so the verification window ends three days
     * ago. Low-volume searches may be omitted by the provider; the verification only proves access,
     * not complete coverage.
     *
     * @return array{site_url: string, permission_level: string, period: string, rows: int, clicks: int, impressions: int}
     */
    public function verifySite(GoogleAnalyticsAppSettings $appSettings, GoogleSearchConsoleSite $site): array
    {
        $accessToken = $this->accessToken($appSettings, $site);
        $entry = $this->matchingEntry($this->listSites($accessToken), (string) $site->site_url);
        if ($entry === null) {
            throw new ProviderRequestException('Google Search Console', 'site access verification', 403);
        }

        $endDate = now()->subDays(3)->toDateString();
        $startDate = now()->subDays(9)->toDateString();
        $rows = $this->query($accessToken, $site, $startDate, $endDate, [], 5);
        $totals = $rows === [] ? ['clicks' => 0, 'impressions' => 0] : $this->metric($rows[0]);

        return [
            'site_url' => (string) $site->site_url,
            'permission_level' => (string) ($entry['permissionLevel'] ?? 'unknown'),
            'period' => $startDate.' to '.$endDate,
            'rows' => count($rows),
            'clicks' => (int) ($totals['clicks'] ?? 0),
            'impressions' => (int) ($totals['impressions'] ?? 0),
        ];
    }

    /**
     * The properties the connected Google account can already read, for discovery.
     *
     * @return list<array{site_url: string, permission_level: string}>
     */
    public function listVerifiedSites(GoogleAnalyticsAppSettings $appSettings, GoogleSearchConsoleSite $site): array
    {
        $accessToken = $this->accessToken($appSettings, $site);

        return array_values(array_map(
            fn (array $entry) => [
                'site_url' => (string) ($entry['siteUrl'] ?? ''),
                'permission_level' => (string) ($entry['permissionLevel'] ?? 'unknown'),
            ],
            array_filter($this->listSites($accessToken), fn (array $entry) => filled($entry['siteUrl'] ?? null))
        ));
    }

    /**
     * Read one settled Search performance window for a verified property.
     *
     * Search performance lags by roughly two days, so the window ends three days ago. The provider
     * only returns figures it is willing to disclose (low-volume searches are withheld), which is why
     * the totals come from their own aggregate query instead of being summed from the daily rows.
     *
     * Each dimension is read for the reported window and for the window before it, so a report can
     * show a real per-row change. `complete` says whether the row cap was reached, which is what the
     * screens use to warn that a table is limited rather than exhaustive.
     *
     * @return array<string, mixed>
     */
    public function report(GoogleAnalyticsAppSettings $appSettings, GoogleSearchConsoleSite $site, int $days = 28, ?string $searchType = null): array
    {
        $days = max(2, min(180, $days));
        $searchType = $this->searchType($searchType ?? $site->search_type);
        $accessToken = $this->accessToken($appSettings, $site);
        $entry = $this->matchingEntry($this->listSites($accessToken), (string) $site->site_url);
        if ($entry === null) {
            throw new ProviderRequestException('Google Search Console', 'site access verification', 403);
        }

        $lagDays = max(1, (int) config('erp.search_console.lag_days', 3));
        $end = now()->subDays($lagDays)->startOfDay();
        $start = $end->copy()->subDays($days - 1);
        $previousEnd = $start->copy()->subDay();
        $previousStart = $previousEnd->copy()->subDays($days - 1);

        $startDate = $start->toDateString();
        $endDate = $end->toDateString();
        $previousStartDate = $previousStart->toDateString();
        $previousEndDate = $previousEnd->toDateString();

        $queryLimit = max(25, (int) config('erp.search_console.query_row_limit', 500));
        $countryLimit = max(25, (int) config('erp.search_console.country_row_limit', 200));

        $grains = [];
        $complete = [];
        foreach (['query' => $queryLimit, 'page' => $queryLimit, 'device' => 10, 'country' => $countryLimit] as $dimension => $limit) {
            [$rows, $isComplete] = $this->pagedDimensionRows($accessToken, $site, $startDate, $endDate, $dimension, $searchType, $limit);
            [$before] = $this->pagedDimensionRows($accessToken, $site, $previousStartDate, $previousEndDate, $dimension, $searchType, $limit);
            $grains[$dimension] = ['current' => $rows, 'previous' => $before, 'complete' => $isComplete];
            $complete[$dimension] = $isComplete;
        }

        $daily = $this->dimensionRows($accessToken, $site, $startDate, $endDate, 'date', (int) min(400, $days + 5), true, $searchType);
        $grains['date'] = ['current' => $daily, 'previous' => [], 'complete' => true];

        return [
            'period' => [
                'start' => $startDate,
                'end' => $endDate,
                'previous_start' => $previousStartDate,
                'previous_end' => $previousEndDate,
                'days' => $days,
            ],
            'search_type' => $searchType,
            'permission_level' => (string) ($entry['permissionLevel'] ?? 'unknown'),
            'totals' => $this->totals($accessToken, $site, $startDate, $endDate, $searchType),
            'previous_totals' => $this->totals($accessToken, $site, $previousStartDate, $previousEndDate, $searchType),
            'daily' => $daily,
            'queries' => array_slice($grains['query']['current'], 0, 10),
            'pages' => array_slice($grains['page']['current'], 0, 10),
            'grains' => $grains,
            'coverage' => [
                'from' => $startDate,
                'to' => $endDate,
                'search_type' => $searchType,
                'timezone' => filled($site->timezone) ? (string) $site->timezone : null,
                'lag_days' => $lagDays,
            ],
            'incomplete' => [
                'queries' => ! $complete['query'],
                'pages' => ! $complete['page'],
                'countries' => ! $complete['country'],
            ],
        ];
    }

    /**
     * List the property's submitted sitemaps. Read-only: nothing is submitted, pinged or removed.
     *
     * @return list<array{path: string, type: string|null, last_submitted: string|null, last_downloaded: string|null, is_pending: bool, is_sitemap_index: bool, errors: int, warnings: int, contents: list<array{type: string|null, submitted: int, indexed: int}>}>
     */
    public function sitemaps(GoogleAnalyticsAppSettings $appSettings, GoogleSearchConsoleSite $site): array
    {
        $accessToken = $this->accessToken($appSettings, $site);
        $response = Http::acceptJson()
            ->withToken($accessToken)
            ->connectTimeout(5)
            ->timeout(20)
            ->withOptions(['allow_redirects' => false])
            ->get(self::API_BASE.'/sites/'.rawurlencode((string) $site->site_url).'/sitemaps');

        if (! $response->successful()) {
            throw new ProviderRequestException('Google Search Console', 'sitemap listing', $response->status());
        }

        $entries = $response->json('sitemap') ?? [];
        // A property with no submitted sitemaps answers `{}` instead of an empty list.
        if (! is_array($entries)) {
            throw new ProviderRequestException('Google Search Console', 'sitemap listing');
        }

        $rows = [];
        foreach ($entries as $entry) {
            if (! is_array($entry) || blank($entry['path'] ?? null)) {
                continue;
            }
            $contents = [];
            foreach ((array) ($entry['contents'] ?? []) as $content) {
                if (! is_array($content)) {
                    continue;
                }
                $contents[] = [
                    'type' => filled($content['type'] ?? null) ? (string) $content['type'] : null,
                    'submitted' => (int) ($content['submitted'] ?? 0),
                    'indexed' => (int) ($content['indexed'] ?? 0),
                ];
            }
            $rows[] = [
                'path' => mb_substr((string) $entry['path'], 0, 255),
                'type' => filled($entry['type'] ?? null) ? (string) $entry['type'] : null,
                'last_submitted' => $this->timestamp($entry['lastSubmitted'] ?? null),
                'last_downloaded' => $this->timestamp($entry['lastDownloaded'] ?? null),
                'is_pending' => (bool) ($entry['isPending'] ?? false),
                'is_sitemap_index' => (bool) ($entry['isSitemapsIndex'] ?? false),
                'errors' => (int) ($entry['errors'] ?? 0),
                'warnings' => (int) ($entry['warnings'] ?? 0),
                'contents' => $contents,
            ];
        }

        return $rows;
    }

    /**
     * Inspect one URL of a verified property (URL Inspection API).
     *
     * The caller has already checked that the URL belongs to the property and that the daily quota is
     * free; this method only asks Google and normalises the answer. The verdict is a sample for one
     * URL, never a site-wide index count.
     *
     * @return array{verdict: string|null, coverage_state: string|null, indexing_state: string|null, robots_txt_state: string|null, page_fetch_state: string|null, canonical_url: string|null, crawled_at: string|null}
     */
    public function inspect(GoogleAnalyticsAppSettings $appSettings, GoogleSearchConsoleSite $site, string $url): array
    {
        $accessToken = $this->accessToken($appSettings, $site);
        $response = Http::acceptJson()
            ->withToken($accessToken)
            ->connectTimeout(5)
            ->timeout(20)
            ->withOptions(['allow_redirects' => false])
            ->post(self::INSPECTION_BASE.'/urlInspection/index:inspect', [
                'inspectionUrl' => $url,
                'siteUrl' => (string) $site->site_url,
                'languageCode' => 'en-US',
            ]);

        if (! $response->successful()) {
            throw new ProviderRequestException('Google Search Console', 'URL inspection', $response->status());
        }

        $status = $response->json('inspectionResult.indexStatusResult');
        if (! is_array($status)) {
            throw new ProviderRequestException('Google Search Console', 'URL inspection');
        }

        return [
            'verdict' => filled($status['verdict'] ?? null) ? (string) $status['verdict'] : null,
            'coverage_state' => filled($status['coverageState'] ?? null) ? mb_substr((string) $status['coverageState'], 0, 80) : null,
            'indexing_state' => filled($status['indexingState'] ?? null) ? mb_substr((string) $status['indexingState'], 0, 80) : null,
            'robots_txt_state' => filled($status['robotsTxtState'] ?? null) ? mb_substr((string) $status['robotsTxtState'], 0, 80) : null,
            'page_fetch_state' => filled($status['pageFetchState'] ?? null) ? mb_substr((string) $status['pageFetchState'], 0, 80) : null,
            'canonical_url' => filled($status['googleCanonical'] ?? null)
                ? mb_substr((string) $status['googleCanonical'], 0, 500)
                : (filled($status['userCanonical'] ?? null) ? mb_substr((string) $status['userCanonical'], 0, 500) : null),
            'crawled_at' => $this->timestamp($status['lastCrawlTime'] ?? null),
        ];
    }

    /** Drop the cached access token, so the next read refreshes instead of reusing a stale one. */
    public function forgetAccessToken(int $siteId): void
    {
        Cache::forget(self::CACHE_PREFIX.$siteId);
    }

    /**
     * Query Search performance for one window.
     *
     * The request carries only a date window, optional dimensions, a row window and a search type: the
     * property is a stored, validated identifier, so nothing else from the operator reaches the
     * provider URL.
     *
     * An empty window is a valid answer, not a failure. Search Console omits the `rows` key entirely
     * when nothing qualified (a property with no impressions answers `{"responseAggregationType":
     * "byPage"}`), and it answers a zero row when the window has no impressions at all. Both come back
     * as an empty list here so the caller stores zero figures instead of reporting a broken connection.
     *
     * @param  list<string>  $dimensions
     * @return list<array<string, mixed>>
     */
    private function query(
        string $accessToken,
        GoogleSearchConsoleSite $site,
        string $startDate,
        string $endDate,
        array $dimensions,
        int $rowLimit,
        string $searchType = 'web',
        int $startRow = 0
    ): array {
        $payload = [
            'startDate' => $startDate,
            'endDate' => $endDate,
            'type' => $searchType,
            'rowLimit' => max(1, $rowLimit),
        ];
        if ($dimensions !== []) {
            $payload['dimensions'] = $dimensions;
        }
        if ($startRow > 0) {
            $payload['startRow'] = $startRow;
        }

        $response = Http::acceptJson()
            ->withToken($accessToken)
            ->connectTimeout(5)
            ->timeout(20)
            ->withOptions(['allow_redirects' => false])
            ->post(self::API_BASE.'/sites/'.rawurlencode((string) $site->site_url).'/searchAnalytics/query', $payload);

        if (! $response->successful()) {
            throw new ProviderRequestException('Google Search Console', 'search performance read', $response->status(), null, null, $this->providerMessage($response->json('error.message')));
        }

        $payload = $response->json();
        if (! is_array($payload)) {
            throw new ProviderRequestException('Google Search Console', 'search performance read');
        }
        // A success code carrying an error document is still a failed read.
        if (is_array($payload['error'] ?? null)) {
            throw new ProviderRequestException('Google Search Console', 'search performance read', $response->status(), null, null, $this->providerMessage($payload['error']['message'] ?? null));
        }

        // A missing `rows` key is how the provider says "nothing qualified for this window".
        $rows = $payload['rows'] ?? [];
        if (! is_array($rows)) {
            throw new ProviderRequestException('Google Search Console', 'search performance read');
        }

        return array_values(array_filter($rows, fn ($row) => is_array($row)));
    }

    /** Google's own explanation for a rejected request, trimmed to a safe length for a screen. */
    private function providerMessage(mixed $message): ?string
    {
        if (! is_string($message) || trim($message) === '') {
            return null;
        }

        return mb_substr(trim(preg_replace('/\s+/', ' ', $message)), 0, 120);
    }

    /** @return array{clicks: int, impressions: int, ctr: float, position: float} */
    private function totals(string $accessToken, GoogleSearchConsoleSite $site, string $startDate, string $endDate, string $searchType): array
    {
        $rows = $this->query($accessToken, $site, $startDate, $endDate, [], 1, $searchType);

        return $rows === [] ? ['clicks' => 0, 'impressions' => 0, 'ctr' => 0.0, 'position' => 0.0] : $this->metric($rows[0]);
    }

    /**
     * Page through one dimension until the row cap or the last page is reached.
     *
     * A short page is the last page, so `complete` is true; a full page means another page may exist,
     * which the screens surface as "limited to the first N rows" instead of silently looking exact.
     *
     * @return array{0: list<array{key: string, clicks: int, impressions: int, ctr: float, position: float}>, 1: bool}
     */
    private function pagedDimensionRows(
        string $accessToken,
        GoogleSearchConsoleSite $site,
        string $startDate,
        string $endDate,
        string $dimension,
        string $searchType,
        int $limit
    ): array {
        $limit = max(1, $limit);
        $rows = [];
        $startRow = 0;
        $complete = false;

        while (count($rows) < $limit) {
            $pageSize = min(self::PAGE_SIZE, $limit - count($rows));
            $page = $this->query($accessToken, $site, $startDate, $endDate, [$dimension], $pageSize, $searchType, $startRow);
            foreach ($page as $row) {
                $keys = is_array($row['keys'] ?? null) ? $row['keys'] : [];
                $key = trim((string) ($keys[0] ?? ''));
                if ($key === '') {
                    continue;
                }
                $rows[] = ['key' => mb_substr($key, 0, 255)] + $this->metric($row);
            }

            if (count($page) < $pageSize) {
                $complete = true;
                break;
            }

            $startRow += $pageSize;
        }

        return [$rows, $complete];
    }

    /**
     * Rows for one dimension in one request, keyed by the dimension value.
     *
     * @return list<array{key: string, clicks: int, impressions: int, ctr: float, position: float}>
     */
    private function dimensionRows(
        string $accessToken,
        GoogleSearchConsoleSite $site,
        string $startDate,
        string $endDate,
        string $dimension,
        int $rowLimit,
        bool $chronological = false,
        string $searchType = 'web'
    ): array {
        $rows = [];
        foreach ($this->query($accessToken, $site, $startDate, $endDate, [$dimension], $rowLimit, $searchType) as $row) {
            $keys = is_array($row['keys'] ?? null) ? $row['keys'] : [];
            $key = trim((string) ($keys[0] ?? ''));
            if ($key === '') {
                continue;
            }
            $rows[] = ['key' => mb_substr($key, 0, 300)] + $this->metric($row);
        }

        if ($chronological) {
            usort($rows, fn (array $a, array $b) => strcmp($a['key'], $b['key']));
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{clicks: int, impressions: int, ctr: float, position: float}
     */
    private function metric(array $row): array
    {
        return [
            'clicks' => (int) round((float) ($row['clicks'] ?? 0)),
            'impressions' => (int) round((float) ($row['impressions'] ?? 0)),
            // The provider returns CTR as a ratio; the reporting screens show a percentage.
            'ctr' => round((float) ($row['ctr'] ?? 0) * 100, 2),
            'position' => round((float) ($row['position'] ?? 0), 1),
        ];
    }

    private function accessToken(GoogleAnalyticsAppSettings $appSettings, GoogleSearchConsoleSite $site): string
    {
        $cacheKey = self::CACHE_PREFIX.(int) $site->id;
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            try {
                $token = Crypt::decryptString($cached);
                if ($token !== '') {
                    return $token;
                }
            } catch (Throwable) {
                Cache::forget($cacheKey);
            }
        }

        $tokenResponse = Http::asForm()
            ->connectTimeout(5)
            ->timeout(15)
            ->withOptions(['allow_redirects' => false])
            ->post(self::TOKEN_ENDPOINT, [
                'client_id' => $appSettings->client_id,
                'client_secret' => $appSettings->client_secret,
                'refresh_token' => $site->refresh_token,
                'grant_type' => 'refresh_token',
            ]);

        if (! $tokenResponse->successful()) {
            throw new ProviderRequestException('Google Search Console', 'token refresh', $tokenResponse->status());
        }
        $token = $tokenResponse->json('access_token');
        if (! is_string($token) || $token === '') {
            throw new ProviderRequestException('Google Search Console', 'token refresh');
        }

        // Google defaults an access token to one hour; keep a minute of margin.
        $lifetime = max(120, min(3600, (int) ($tokenResponse->json('expires_in') ?? 3600)));
        Cache::put($cacheKey, Crypt::encryptString($token), $lifetime - 60);

        return $token;
    }

    /** Accept only a search type the provider knows; anything else falls back to the web report. */
    private function searchType(?string $searchType): string
    {
        $searchType = trim((string) $searchType);

        return in_array($searchType, GoogleSearchConsoleSite::SEARCH_TYPES, true) ? $searchType : 'web';
    }

    /** A provider timestamp as an ISO 8601 string, or null when it is missing or unreadable. */
    private function timestamp(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $parsed = strtotime($value);

        return $parsed === false ? null : gmdate('Y-m-d\TH:i:s\Z', $parsed);
    }

    /** @return array<int, array<string, mixed>> */
    private function listSites(string $accessToken): array
    {
        $response = Http::acceptJson()
            ->withToken($accessToken)
            ->connectTimeout(5)
            ->timeout(20)
            ->withOptions(['allow_redirects' => false])
            ->get(self::API_BASE.'/sites');

        if (! $response->successful()) {
            throw new ProviderRequestException('Google Search Console', 'site listing', $response->status());
        }

        $entries = $response->json('siteEntry') ?? [];
        // An account with no verified property answers `{}`; the caller then reports "no access".
        if (! is_array($entries)) {
            throw new ProviderRequestException('Google Search Console', 'site listing');
        }

        return array_values(array_filter($entries, fn ($entry) => is_array($entry)));
    }

    /**
     * Match the stored identifier against the account's verified properties.
     *
     * Exact identifiers are compared first, then trailing slashes are ignored and, as a last resort,
     * the comparison becomes case-insensitive because domain properties are not case-sensitive.
     *
     * @param  array<int, array<string, mixed>>  $entries
     * @return array<string, mixed>|null
     */
    private function matchingEntry(array $entries, string $siteUrl): ?array
    {
        $trimmed = trim($siteUrl);
        foreach ($entries as $entry) {
            if (($entry['siteUrl'] ?? null) === $trimmed) {
                return $entry;
            }
        }

        $withoutSlash = rtrim($trimmed, '/');
        foreach ($entries as $entry) {
            if (is_string($entry['siteUrl'] ?? null) && rtrim($entry['siteUrl'], '/') === $withoutSlash) {
                return $entry;
            }
        }

        foreach ($entries as $entry) {
            if (is_string($entry['siteUrl'] ?? null) && strcasecmp(rtrim($entry['siteUrl'], '/'), $withoutSlash) === 0) {
                return $entry;
            }
        }

        return null;
    }
}
