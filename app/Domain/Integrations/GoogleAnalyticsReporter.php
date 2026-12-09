<?php

namespace App\Domain\Integrations;

use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleAnalyticsConnection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class GoogleAnalyticsReporter
{
    private const METRICS = [
        ['name' => 'sessions'],
        ['name' => 'activeUsers'],
        ['name' => 'conversions'],
    ];

    /**
     * Request a read-only Google Analytics 4 report for one property connection.
     *
     * The report is aggregate only: no visitor-level identifiers are requested or stored. The current
     * 28-day channel breakdown is returned with the previous 28-day totals for comparison and a daily
     * sessions/active-user trend for the chart on the analytics dashboard.
     */
    public function report(
        GoogleAnalyticsAppSettings $appSettings,
        GoogleAnalyticsConnection $connection
    ): array {
        $accessToken = $this->accessToken($appSettings, $connection);
        $propertyId = (string) $connection->property_id;

        $report = $this->runReport($accessToken, $propertyId, [
            'dateRanges' => [['startDate' => '28daysAgo', 'endDate' => 'yesterday']],
            'dimensions' => [['name' => 'sessionDefaultChannelGroup']],
            'metrics' => self::METRICS,
            'metricAggregations' => ['TOTAL'],
            'orderBys' => [['metric' => ['metricName' => 'sessions'], 'desc' => true]],
            'limit' => '10',
        ]);

        $totals = $this->totals($report);
        $rows = collect($report['rows'] ?? [])
            ->filter(fn ($row) => is_array($row) && ! str_starts_with((string) data_get($row, 'dimensionValues.0.value', ''), 'RESERVED_'))
            ->map(fn (array $row) => [
                'channel' => (string) data_get($row, 'dimensionValues.0.value', 'Unassigned'),
                'sessions' => (string) data_get($row, 'metricValues.0.value', '0'),
                'active_users' => (string) data_get($row, 'metricValues.1.value', '0'),
                'conversions' => (string) data_get($row, 'metricValues.2.value', '0'),
            ])
            ->values()
            ->all();

        $previousTotals = $this->previousTotals($accessToken, $propertyId);
        $trend = $this->trend($accessToken, $propertyId);

        $connection->forceFill(['last_reported_at' => now()])->save();

        return [
            'property_id' => $connection->property_id,
            'period' => 'Last 28 complete days',
            'period_start' => now()->subDays(28)->startOfDay()->toDateString(),
            'period_end' => now()->subDay()->startOfDay()->toDateString(),
            'totals' => $totals,
            'previous_totals' => $previousTotals,
            'rows' => $rows,
            'trend' => $trend,
        ];
    }

    private function accessToken(GoogleAnalyticsAppSettings $appSettings, GoogleAnalyticsConnection $connection): string
    {
        $tokenResponse = Http::asForm()
            ->connectTimeout(5)
            ->timeout(15)
            ->withOptions(['allow_redirects' => false])
            ->post('https://oauth2.googleapis.com/token', [
                'client_id' => $appSettings->client_id,
                'client_secret' => $appSettings->client_secret,
                'refresh_token' => $connection->refresh_token,
                'grant_type' => 'refresh_token',
            ]);

        if (! $tokenResponse->successful()) {
            throw new ProviderRequestException('Google Analytics', 'token refresh', $tokenResponse->status());
        }
        if (! is_string($tokenResponse->json('access_token')) || $tokenResponse->json('access_token') === '') {
            throw new ProviderRequestException('Google Analytics', 'token refresh');
        }

        return $tokenResponse->json('access_token');
    }

    private function runReport(string $accessToken, string $propertyId, array $payload): array
    {
        $reportResponse = Http::acceptJson()
            ->withToken($accessToken)
            ->connectTimeout(5)
            ->timeout(20)
            ->withOptions(['allow_redirects' => false])
            ->post('https://analyticsdata.googleapis.com/v1beta/properties/'.$propertyId.':runReport', $payload);

        if (! $reportResponse->successful()) {
            throw new ProviderRequestException('Google Analytics', 'read-only report', $reportResponse->status());
        }
        if (! is_array($reportResponse->json('rows', []))) {
            throw new ProviderRequestException('Google Analytics', 'read-only report');
        }

        return $reportResponse->json();
    }

    /** Previous 28-day totals. Comparison data is optional, so a provider error leaves the figures unknown. */
    private function previousTotals(string $accessToken, string $propertyId): array
    {
        try {
            return $this->totals($this->runReport($accessToken, $propertyId, [
                'dateRanges' => [['startDate' => '56daysAgo', 'endDate' => '29daysAgo']],
                'dimensions' => [['name' => 'sessionDefaultChannelGroup']],
                'metrics' => self::METRICS,
                'metricAggregations' => ['TOTAL'],
                'limit' => '1',
            ]));
        } catch (ConnectionException|ProviderRequestException) {
            return [];
        }
    }

    /** Daily sessions and active users for the current period. The chart is optional, so failures are ignored. */
    private function trend(string $accessToken, string $propertyId): array
    {
        try {
            $report = $this->runReport($accessToken, $propertyId, [
                'dateRanges' => [['startDate' => '28daysAgo', 'endDate' => 'yesterday']],
                'dimensions' => [['name' => 'date']],
                'metrics' => [['name' => 'sessions'], ['name' => 'activeUsers']],
                'orderBys' => [['dimension' => ['dimensionName' => 'date']]],
                'limit' => '28',
            ]);
        } catch (ConnectionException|ProviderRequestException) {
            return [];
        }

        return collect($report['rows'] ?? [])
            ->filter(fn ($row) => is_array($row))
            ->map(fn (array $row) => [
                'date' => $this->formatDate((string) data_get($row, 'dimensionValues.0.value', '')),
                'sessions' => (int) data_get($row, 'metricValues.0.value', 0),
                'active_users' => (int) data_get($row, 'metricValues.1.value', 0),
            ])
            ->filter(fn (array $point) => $point['date'] !== '')
            ->values()
            ->all();
    }

    private function totals(array $report): array
    {
        $totalRow = collect($report['totals'] ?? [])
            ->first(fn ($row) => is_array($row) && is_array($row['metricValues'] ?? null));
        if (! $totalRow) {
            $totalRow = collect($report['rows'] ?? [])
                ->first(fn ($row) => is_array($row) && str_starts_with((string) data_get($row, 'dimensionValues.0.value', ''), 'RESERVED_'));
        }
        $metricValues = collect(is_array($totalRow) ? ($totalRow['metricValues'] ?? []) : [])->pluck('value')->all();

        if ($metricValues === []) {
            $sums = [];
            foreach ($report['rows'] ?? [] as $row) {
                foreach ((array) data_get($row, 'metricValues', []) as $index => $metricValue) {
                    $sums[$index] = ($sums[$index] ?? 0) + (float) data_get($metricValue, 'value', 0);
                }
            }
            $metricValues = array_map(fn ($value) => (string) (int) round((float) $value), $sums);
        }

        return [
            'sessions' => (string) ($metricValues[0] ?? '0'),
            'active_users' => (string) ($metricValues[1] ?? '0'),
            'conversions' => (string) ($metricValues[2] ?? '0'),
        ];
    }

    /** Google Analytics returns dates as YYYYMMDD; keep anything unexpected readable rather than dropping it. */
    private function formatDate(string $value): string
    {
        return preg_match('/^\d{8}$/', $value) === 1
            ? substr($value, 0, 4).'-'.substr($value, 4, 2).'-'.substr($value, 6, 2)
            : $value;
    }
}
