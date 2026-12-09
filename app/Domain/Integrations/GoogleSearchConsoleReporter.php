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
        $response = Http::acceptJson()
            ->withToken($accessToken)
            ->connectTimeout(5)
            ->timeout(20)
            ->withOptions(['allow_redirects' => false])
            ->post(self::API_BASE.'/sites/'.rawurlencode((string) $site->site_url).'/searchAnalytics/query', [
                'startDate' => $startDate,
                'endDate' => $endDate,
                'rowLimit' => 5,
            ]);

        if (! $response->successful()) {
            throw new ProviderRequestException('Google Search Console', 'search performance read', $response->status());
        }

        $rows = $response->json('rows');
        if (! is_array($rows)) {
            throw new ProviderRequestException('Google Search Console', 'search performance read');
        }

        return [
            'site_url' => (string) $site->site_url,
            'permission_level' => (string) ($entry['permissionLevel'] ?? 'unknown'),
            'period' => $startDate.' to '.$endDate,
            'rows' => count($rows),
            'clicks' => (int) round((float) ($rows[0]['clicks'] ?? 0)),
            'impressions' => (int) round((float) ($rows[0]['impressions'] ?? 0)),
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
