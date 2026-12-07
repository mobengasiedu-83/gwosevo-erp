<?php

namespace App\Domain\Integrations;

use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleAnalyticsConnection;
use Illuminate\Support\Facades\Http;

class GoogleAnalyticsReporter
{
    public function report(
        GoogleAnalyticsAppSettings $appSettings,
        GoogleAnalyticsConnection $connection
    ): array {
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

        $reportResponse = Http::acceptJson()
            ->withToken($tokenResponse->json('access_token'))
            ->connectTimeout(5)
            ->timeout(20)
            ->withOptions(['allow_redirects' => false])
            ->post('https://analyticsdata.googleapis.com/v1beta/properties/'.$connection->property_id.':runReport', [
                'dateRanges' => [['startDate' => '28daysAgo', 'endDate' => 'yesterday']],
                'dimensions' => [['name' => 'sessionDefaultChannelGroup']],
                'metrics' => [
                    ['name' => 'sessions'],
                    ['name' => 'activeUsers'],
                    ['name' => 'conversions'],
                ],
                'metricAggregations' => ['TOTAL'],
                'orderBys' => [['metric' => ['metricName' => 'sessions'], 'desc' => true]],
                'limit' => '10',
            ]);

        if (! $reportResponse->successful()) {
            throw new ProviderRequestException('Google Analytics', 'read-only report', $reportResponse->status());
        }
        if (! is_array($reportResponse->json('rows', []))) {
            throw new ProviderRequestException('Google Analytics', 'read-only report');
        }

        $report = $reportResponse->json();
        $totalRow = collect($report['totals'] ?? [])
            ->first(fn ($row) => is_array($row) && is_array($row['metricValues'] ?? null));
        if (! $totalRow) {
            $totalRow = collect($report['rows'] ?? [])
                ->first(fn ($row) => is_array($row) && str_starts_with((string) data_get($row, 'dimensionValues.0.value', ''), 'RESERVED_'));
        }
        $metricValues = collect(is_array($totalRow) ? ($totalRow['metricValues'] ?? []) : [])->pluck('value')->all();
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

        $connection->forceFill(['last_reported_at' => now()])->save();

        return [
            'property_id' => $connection->property_id,
            'period' => 'Last 28 complete days',
            'totals' => [
                'sessions' => (string) ($metricValues[0] ?? '0'),
                'active_users' => (string) ($metricValues[1] ?? '0'),
                'conversions' => (string) ($metricValues[2] ?? '0'),
            ],
            'rows' => $rows,
        ];
    }
}
