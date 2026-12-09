<?php

namespace App\Domain\Integrations;

use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleSearchConsoleSite;
use Illuminate\Support\Facades\Http;

/**
 * Read-only Google Search Console access for one configured property.
 *
 * The connector currently verifies that the authorized Google account can read the exact property
 * identifier and that Search performance can be queried. It never submits sitemaps, requests indexing
 * changes or inspects URLs, so no write scope is requested.
 */
class GoogleSearchConsoleReporter
{
    private const API_BASE = 'https://www.googleapis.com/webmasters/v3';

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
     * Read one settled Search performance window for a verified property.
     *
     * Search performance lags by roughly two days, so the window ends three days ago. The provider
     * only returns figures it is willing to disclose (low-volume searches are withheld), which is why
     * the totals come from their own aggregate query instead of being summed from the daily rows.
     *
     * @return array{
     *     period: array{start: string, end: string, previous_start: string, previous_end: string, days: int},
     *     permission_level: string,
     *     totals: array{clicks: int, impressions: int, ctr: float, position: float},
     *     previous_totals: array{clicks: int, impressions: int, ctr: float, position: float},
     *     daily: list<array{key: string, clicks: int, impressions: int, ctr: float, position: float}>,
     *     queries: list<array{key: string, clicks: int, impressions: int, ctr: float, position: float}>,
     *     pages: list<array{key: string, clicks: int, impressions: int, ctr: float, position: float}>
     * }
     */
    public function report(GoogleAnalyticsAppSettings $appSettings, GoogleSearchConsoleSite $site, int $days = 28): array
    {
        $days = max(2, min(180, $days));
        $accessToken = $this->accessToken($appSettings, $site);
        $entry = $this->matchingEntry($this->listSites($accessToken), (string) $site->site_url);
        if ($entry === null) {
            throw new ProviderRequestException('Google Search Console', 'site access verification', 403);
        }

        $end = now()->subDays(3)->startOfDay();
        $start = $end->copy()->subDays($days - 1);
        $previousEnd = $start->copy()->subDay();
        $previousStart = $previousEnd->copy()->subDays($days - 1);

        $startDate = $start->toDateString();
        $endDate = $end->toDateString();

        return [
            'period' => [
                'start' => $startDate,
                'end' => $endDate,
                'previous_start' => $previousStart->toDateString(),
                'previous_end' => $previousEnd->toDateString(),
                'days' => $days,
            ],
            'permission_level' => (string) ($entry['permissionLevel'] ?? 'unknown'),
            'totals' => $this->totals($accessToken, $site, $startDate, $endDate),
            'previous_totals' => $this->totals($accessToken, $site, $previousStart->toDateString(), $previousEnd->toDateString()),
            'daily' => $this->dimensionRows($accessToken, $site, $startDate, $endDate, 'date', (int) min(400, $days + 5), true),
            'queries' => $this->dimensionRows($accessToken, $site, $startDate, $endDate, 'query', 10),
            'pages' => $this->dimensionRows($accessToken, $site, $startDate, $endDate, 'page', 10),
        ];
    }

    /**
     * Query Search performance for one window.
     *
     * The request carries only a date window, optional dimensions and a row limit: the property is a
     * stored, validated identifier, so nothing else from the operator reaches the provider URL.
     *
     * @param  list<string>  $dimensions
     * @return list<array<string, mixed>>
     */
    private function query(string $accessToken, GoogleSearchConsoleSite $site, string $startDate, string $endDate, array $dimensions, int $rowLimit): array
    {
        $payload = [
            'startDate' => $startDate,
            'endDate' => $endDate,
            'rowLimit' => max(1, $rowLimit),
        ];
        if ($dimensions !== []) {
            $payload['dimensions'] = $dimensions;
        }

        $response = Http::acceptJson()
            ->withToken($accessToken)
            ->connectTimeout(5)
            ->timeout(20)
            ->withOptions(['allow_redirects' => false])
            ->post(self::API_BASE.'/sites/'.rawurlencode((string) $site->site_url).'/searchAnalytics/query', $payload);

        if (! $response->successful()) {
            throw new ProviderRequestException('Google Search Console', 'search performance read', $response->status());
        }

        $rows = $response->json('rows');
        if (! is_array($rows)) {
            throw new ProviderRequestException('Google Search Console', 'search performance read');
        }

        return array_values(array_filter($rows, fn ($row) => is_array($row)));
    }

    /** @return array{clicks: int, impressions: int, ctr: float, position: float} */
    private function totals(string $accessToken, GoogleSearchConsoleSite $site, string $startDate, string $endDate): array
    {
        $rows = $this->query($accessToken, $site, $startDate, $endDate, [], 1);

        return $rows === [] ? ['clicks' => 0, 'impressions' => 0, 'ctr' => 0.0, 'position' => 0.0] : $this->metric($rows[0]);
    }

    /**
     * Rows for one dimension, keyed by the dimension value.
     *
     * @return list<array{key: string, clicks: int, impressions: int, ctr: float, position: float}>
     */
    private function dimensionRows(string $accessToken, GoogleSearchConsoleSite $site, string $startDate, string $endDate, string $dimension, int $rowLimit, bool $chronological = false): array
    {
        $rows = [];
        foreach ($this->query($accessToken, $site, $startDate, $endDate, [$dimension], $rowLimit) as $row) {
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
        $tokenResponse = Http::asForm()
            ->connectTimeout(5)
            ->timeout(15)
            ->withOptions(['allow_redirects' => false])
            ->post('https://oauth2.googleapis.com/token', [
                'client_id' => $appSettings->client_id,
                'client_secret' => $appSettings->client_secret,
                'refresh_token' => $site->refresh_token,
                'grant_type' => 'refresh_token',
            ]);

        if (! $tokenResponse->successful()) {
            throw new ProviderRequestException('Google Search Console', 'token refresh', $tokenResponse->status());
        }
        if (! is_string($tokenResponse->json('access_token')) || $tokenResponse->json('access_token') === '') {
            throw new ProviderRequestException('Google Search Console', 'token refresh');
        }

        return $tokenResponse->json('access_token');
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

        $entries = $response->json('siteEntry');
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
