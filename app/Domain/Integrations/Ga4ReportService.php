<?php

namespace App\Domain\Integrations;

use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleAnalyticsConnection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Read-only Google Analytics 4 Data API adapter.
 *
 * The adapter only knows the provider protocol: refresh the stored refresh token, post one report
 * request, and translate the response into plain arrays. It requests aggregate figures only — no
 * visitor-level identifier, no user property, no audience list — and never writes to the property.
 *
 * Every report is a single provider request with a server-side row limit, because the reporting
 * screens only show the top rows of a breakdown. Date ranges are always explicit start/end dates so
 * the caller's timezone and coverage stay unambiguous.
 */
class Ga4ReportService
{
    private const API_BASE = 'https://analyticsdata.googleapis.com/v1beta';

    /** Google caps a single report request at 200,000 rows; the screens never need that many. */
    private const MAX_ROWS = 1000;

    /**
     * Read one report for a mapped property.
     *
     * @param  array<string, mixed>  $payload  GA4 runReport body (dateRanges, dimensions, metrics, ...)
     * @return array<string, mixed>
     */
    public function runReport(GoogleAnalyticsAppSettings $settings, GoogleAnalyticsConnection $connection, array $payload): array
    {
        return $this->post($this->accessToken($settings, $connection), $connection, 'runReport', $this->bounded($payload));
    }

    /**
     * Read the realtime report.
     *
     * Realtime supports only its own small set of dimensions and metrics, so the caller passes a
     * request built from that set and the stale figures are never mixed into the dated reports.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function runRealtimeReport(GoogleAnalyticsAppSettings $settings, GoogleAnalyticsConnection $connection, array $payload): array
    {
        return $this->post($this->accessToken($settings, $connection), $connection, 'runRealtimeReport', $this->bounded($payload));
    }

    /**
     * Ask the provider whether a set of dimensions and metrics may be combined.
     *
     * Used when a property mapping is validated: a property that cannot answer the approved report
     * definitions is reported to the operator instead of failing later on the dashboard.
     *
     * @param  list<string>  $dimensions
     * @param  list<string>  $metrics
     * @return array{compatible: bool, dimensions: list<string>, metrics: list<string>}
     */
    public function checkCompatibility(GoogleAnalyticsAppSettings $settings, GoogleAnalyticsConnection $connection, array $dimensions, array $metrics): array
    {
        $body = $this->post($this->accessToken($settings, $connection), $connection, 'checkCompatibility', [
            'dimensions' => array_map(fn (string $name) => ['name' => $name], array_values($dimensions)),
            'metrics' => array_map(fn (string $name) => ['name' => $name], array_values($metrics)),
        ]);

        return $this->compatibility($body);
    }

    /**
     * Property currency and timezone as the provider reports them.
     *
     * @return array{currency: string|null, timezone: string|null}
     */
    public function metadata(GoogleAnalyticsAppSettings $settings, GoogleAnalyticsConnection $connection): array
    {
        $body = $this->post($this->accessToken($settings, $connection), $connection, 'runReport', [
            'dateRanges' => [['startDate' => 'yesterday', 'endDate' => 'yesterday']],
            'metrics' => [['name' => 'sessions']],
            'limit' => '1',
        ]);

        $metadata = is_array($body['metadata'] ?? null) ? $body['metadata'] : [];

        return [
            'currency' => filled($metadata['currencyCode'] ?? null) ? mb_substr((string) $metadata['currencyCode'], 0, 3) : null,
            'timezone' => filled($metadata['timeZone'] ?? null) ? mb_substr((string) $metadata['timeZone'], 0, 64) : null,
        ];
    }


    /**
     * Parse a compatibility response.
     *
     * The provider answers one entry per requested name; anything other than COMPATIBLE is treated as
     * unusable so a report is never built on a field the property cannot answer.
     *
     * @param  array<string, mixed>  $body
     * @return array{compatible: bool, dimensions: list<string>, metrics: list<string>}
     */
    public function compatibility(array $body): array
    {
        $incompatibleDimensions = [];
        foreach ((array) ($body['dimensionCompatibilities'] ?? []) as $entry) {
            if (! is_array($entry) || ($entry['compatibility'] ?? 'COMPATIBLE') === 'COMPATIBLE') {
                continue;
            }
            $name = (string) data_get($entry, 'dimensionMetadata.apiName', '');
            if ($name !== '') {
                $incompatibleDimensions[] = $name;
            }
        }

        $incompatibleMetrics = [];
        foreach ((array) ($body['metricCompatibilities'] ?? []) as $entry) {
            if (! is_array($entry) || ($entry['compatibility'] ?? 'COMPATIBLE') === 'COMPATIBLE') {
                continue;
            }
            $name = (string) data_get($entry, 'metricMetadata.apiName', '');
            if ($name !== '') {
                $incompatibleMetrics[] = $name;
            }
        }

        return [
            'compatible' => $incompatibleDimensions === [] && $incompatibleMetrics === [],
            'dimensions' => $incompatibleDimensions,
            'metrics' => $incompatibleMetrics,
        ];
    }

    /**
     * Cap a report body so one screen cannot ask the provider for an unbounded answer.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function bounded(array $payload): array
    {
        if (array_key_exists('limit', $payload)) {
            $payload['limit'] = (string) max(1, min(self::MAX_ROWS, (int) $payload['limit']));
        }

        return $payload;
    }

    /** @param  array<string, mixed>  $payload */
    private function post(string $accessToken, GoogleAnalyticsConnection $connection, string $method, array $payload): array
    {
        $operation = $method === 'runRealtimeReport' ? 'realtime report' : 'read-only report';

        try {
            $response = Http::acceptJson()
                ->withToken($accessToken)
                ->connectTimeout(5)
                ->timeout(20)
                ->withOptions(['allow_redirects' => false])
                ->post(self::API_BASE.'/properties/'.(string) $connection->property_id.':'.$method, $payload);
        } catch (ConnectionException) {
            throw new ProviderRequestException('Google Analytics', $operation);
        }

        if ($response->failed()) {
            throw $this->failure($response, $operation);
        }

        $body = $response->json();
        if (! is_array($body) || (isset($body['rows']) && ! is_array($body['rows']))) {
            throw new ProviderRequestException('Google Analytics', $operation);
        }

        return $body;
    }

    /**
     * Turn the provider's own error into the message the screens and the integration log show.
     *
     * Quota and rate-limit answers carry the useful detail (status and Retry-After), so it is kept in
     * the message instead of being replaced by a generic failure. Nothing is retried here: Phase 2
     * owns the retry/backoff policy.
     */
    private function failure(Response $response, string $operation): ProviderRequestException
    {
        $detail = trim((string) data_get($response->json(), 'error.message', ''));
        $status = trim((string) data_get($response->json(), 'error.status', ''));
        $retryAfter = trim((string) ($response->header('Retry-After') ?: ''));

        $suffix = $detail !== '' ? ' '.mb_substr($detail, 0, 200) : '';
        if ($status !== '') {
            $suffix .= ' ['.$status.']';
        }
        if ($retryAfter !== '') {
            $suffix .= ' Retry after '.$retryAfter.'.';
        }

        return new ProviderRequestException('Google Analytics', $operation.$suffix, $response->status());
    }

    private function accessToken(GoogleAnalyticsAppSettings $settings, GoogleAnalyticsConnection $connection): string
    {
        if (blank($connection->refresh_token)) {
            throw new ProviderRequestException('Google Analytics', 'token refresh (no Google account is connected)');
        }

        try {
            $tokenResponse = Http::asForm()
                ->connectTimeout(5)
                ->timeout(15)
                ->withOptions(['allow_redirects' => false])
                ->post('https://oauth2.googleapis.com/token', [
                    'client_id' => $settings->client_id,
                    'client_secret' => $settings->client_secret,
                    'refresh_token' => $connection->refresh_token,
                    'grant_type' => 'refresh_token',
                ]);
        } catch (ConnectionException) {
            throw new ProviderRequestException('Google Analytics', 'token refresh');
        }

        if (! $tokenResponse->successful()) {
            throw new ProviderRequestException('Google Analytics', 'token refresh (the Google account must be reconnected)', $tokenResponse->status());
        }
        if (! is_string($tokenResponse->json('access_token')) || $tokenResponse->json('access_token') === '') {
            throw new ProviderRequestException('Google Analytics', 'token refresh');
        }

        return (string) $tokenResponse->json('access_token');
    }
}

