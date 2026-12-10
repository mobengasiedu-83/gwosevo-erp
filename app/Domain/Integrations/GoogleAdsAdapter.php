<?php

namespace App\Domain\Integrations;

use App\Models\MarketingPlatformConnection;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Read Google Ads daily campaign, ad group and ad figures with GAQL.
 *
 * The adapter only ever calls the documented read endpoints: `googleAds:search` for GAQL and the OAuth
 * token endpoint. No mutate endpoint is built or called anywhere in this class, so a campaign, budget
 * or ad can never be created, paused or edited from the ERP. Each grain is queried separately, because
 * Google reports a campaign total and its ad groups as different rows and adding them would double
 * count. Costs arrive in micros and are divided by one million to the account's own currency.
 */
class GoogleAdsAdapter
{
    private const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';

    private const API_HOST = 'https://googleads.googleapis.com';

    private const TIMEOUT = 30;

    private const PAGE_SIZE = 1000;

    private const MAX_PAGES = 25;

    private const QUERIES = [
        'campaign' => [
            'select' => 'campaign.id, campaign.name, campaign.status',
            'from' => 'campaign',
        ],
        'ad_group' => [
            'select' => 'ad_group.id, ad_group.name, ad_group.status, campaign.id',
            'from' => 'ad_group',
        ],
        'ad' => [
            'select' => 'ad_group_ad.ad.id, ad_group_ad.status, ad_group_ad.ad.name, ad_group.id, campaign.id',
            'from' => 'ad_group_ad',
        ],
    ];

    private const METRICS = 'metrics.impressions, metrics.clicks, metrics.cost_micros, metrics.conversions, metrics.conversions_value';

    /**
     * @return array{provider: string, currency: string|null, timezone: string|null, attribution: string, levels: array<string, list<array<string, mixed>>>, entities: list<array<string, mixed>>}
     */
    public function fetch(MarketingPlatformConnection $connection, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $provider = 'Google Ads';
        $credentials = is_array($connection->credentials) ? $connection->credentials : [];
        $customerId = preg_replace('/\D/', '', (string) $connection->account_identifier);
        if (! is_string($customerId) || $customerId === '') {
            throw new ProviderRequestException($provider, 'customer identifier check');
        }

        $accessToken = $this->accessToken($provider, $credentials);
        $headers = ['developer-token' => $this->credential($provider, $credentials, 'developer_token')];
        $loginCustomerId = preg_replace('/\D/', '', (string) ($credentials['login_customer_id'] ?? ''));
        if (is_string($loginCustomerId) && $loginCustomerId !== '') {
            // A manager account is addressed by naming it on every request (task 4.01).
            $headers['login-customer-id'] = $loginCustomerId;
        }

        $account = $this->search($provider, $accessToken, $headers, $customerId, 'SELECT customer.currency_code, customer.time_zone FROM customer');
        $currency = $this->string(data_get($account[0] ?? [], 'customer.currencyCode') ?? data_get($account[0] ?? [], 'customer.currency_code'));
        $timezone = $this->string(data_get($account[0] ?? [], 'customer.timeZone') ?? data_get($account[0] ?? [], 'customer.time_zone'));

        $levels = [];
        $entities = [];
        $window = "segments.date BETWEEN '".$start->toDateString()."' AND '".$end->toDateString()."'";

        foreach (self::QUERIES as $level => $query) {
            $rows = $this->search(
                $provider,
                $accessToken,
                $headers,
                $customerId,
                'SELECT '.$query['select'].', segments.date, '.self::METRICS.' FROM '.$query['from'].' WHERE '.$window
            );

            $levels[$level] = [];
            foreach ($rows as $row) {
                $fact = $this->fact($level, $row, $currency, $timezone);
                if ($fact === null) {
                    continue;
                }
                $levels[$level][] = $fact;
                $entities[$level.'|'.$fact['external_id']] = [
                    'level' => $level,
                    'external_id' => $fact['external_id'],
                    'parent_external_id' => $fact['parent_external_id'],
                    'name' => $fact['name'],
                    'status' => $fact['status'],
                ];
            }
        }

        return [
            'provider' => (string) $connection->provider,
            'currency' => $currency,
            'timezone' => $timezone,
            'attribution' => 'provider_default',
            'levels' => $levels,
            'entities' => array_values($entities),
        ];
    }

    /**
     * One GAQL page loop. A next page token is followed until it stops, so a large account is read
     * completely instead of being silently truncated at the first page.
     *
     * @param  array<string, string>  $headers
     * @return list<array<string, mixed>>
     */
    private function search(string $provider, string $accessToken, array $headers, string $customerId, string $query): array
    {
        $rows = [];
        $pageToken = null;

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $payload = ['query' => $query, 'pageSize' => self::PAGE_SIZE];
            if (is_string($pageToken) && $pageToken !== '') {
                $payload['pageToken'] = $pageToken;
            }

            try {
                $response = Http::acceptJson()
                    ->withToken($accessToken)
                    ->withHeaders($headers)
                    ->connectTimeout(5)
                    ->timeout(self::TIMEOUT)
                    ->withOptions(['allow_redirects' => false])
                    ->post(self::API_HOST.'/'.config('erp.advertising.google_api_version', 'v18').'/customers/'.$customerId.'/googleAds:search', $payload);
            } catch (ConnectionException) {
                throw new ProviderRequestException($provider, 'read-only report');
            }

            if (! $response->successful()) {
                throw new ProviderRequestException($provider, 'read-only report', $response->status());
            }

            $results = $response->json('results');
            if (is_array($results)) {
                $rows = array_merge($rows, array_values(array_filter($results, fn ($row) => is_array($row))));
            }

            $pageToken = $response->json('nextPageToken');
            if (! is_string($pageToken) || $pageToken === '') {
                break;
            }
        }

        return $rows;
    }

    /**
     * Normalise one GAQL row into the stored fact shape.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>|null
     */
    private function fact(string $level, array $row, ?string $currency, ?string $timezone): ?array
    {
        $metrics = is_array($row['metrics'] ?? null) ? $row['metrics'] : [];
        $date = $this->string(data_get($row, 'segments.date'));
        if ($date === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return null;
        }

        [$externalId, $name, $parent, $status] = match ($level) {
            'campaign' => [
                $this->string(data_get($row, 'campaign.id')),
                $this->string(data_get($row, 'campaign.name')),
                null,
                $this->string(data_get($row, 'campaign.status')),
            ],
            'ad_group' => [
                $this->string(data_get($row, 'adGroup.id')),
                $this->string(data_get($row, 'adGroup.name')),
                $this->string(data_get($row, 'campaign.id')),
                $this->string(data_get($row, 'adGroup.status')),
            ],
            default => [
                $this->string(data_get($row, 'adGroupAd.ad.id')),
                $this->string(data_get($row, 'adGroupAd.ad.name')),
                $this->string(data_get($row, 'adGroup.id')),
                $this->string(data_get($row, 'adGroupAd.status')),
            ],
        };

        if ($externalId === null) {
            return null;
        }

        $micros = (int) round((float) $this->number($metrics['costMicros'] ?? $metrics['cost_micros'] ?? 0));

        return [
            'level' => $level,
            'external_id' => $externalId,
            'name' => $name ?? ucfirst(str_replace('_', ' ', $level)).' '.$externalId,
            'parent_external_id' => $parent,
            'status' => $status,
            'date' => $date,
            'impressions' => (int) round((float) $this->number($metrics['impressions'] ?? 0)),
            'clicks' => (int) round((float) $this->number($metrics['clicks'] ?? 0)),
            'cost_micros' => $micros,
            // Task 4.03: cost_micros is divided by one million; the native currency is untouched.
            'spend' => round($micros / 1000000, 6),
            'conversions' => round((float) $this->number($metrics['conversions'] ?? 0), 4),
            'conversion_value' => round((float) $this->number($metrics['conversionsValue'] ?? $metrics['conversions_value'] ?? 0), 6),
            // Google aggregates its conversion actions into one reported figure.
            'action_type' => 'conversion',
            'currency' => $currency,
            'timezone' => $timezone,
        ];
    }

    /** @param array<string, mixed> $credentials */
    private function accessToken(string $provider, array $credentials): string
    {
        try {
            $response = Http::asForm()
                ->connectTimeout(5)
                ->timeout(self::TIMEOUT)
                ->withOptions(['allow_redirects' => false])
                ->post(self::TOKEN_ENDPOINT, [
                    'client_id' => $this->credential($provider, $credentials, 'client_id'),
                    'client_secret' => $this->credential($provider, $credentials, 'client_secret'),
                    'refresh_token' => $this->credential($provider, $credentials, 'refresh_token'),
                    'grant_type' => 'refresh_token',
                ]);
        } catch (ConnectionException) {
            throw new ProviderRequestException($provider, 'token refresh');
        }

        if (! $response->successful()) {
            throw new ProviderRequestException($provider, 'token refresh', $response->status());
        }

        $token = $response->json('access_token');
        if (! is_string($token) || $token === '') {
            throw new ProviderRequestException($provider, 'token refresh');
        }

        return $token;
    }

    /** @param array<string, mixed> $credentials */
    private function credential(string $provider, array $credentials, string $field): string
    {
        $value = $credentials[$field] ?? null;
        if (! is_string($value) || trim($value) === '') {
            throw new ProviderRequestException($provider, 'credential check');
        }

        return trim($value);
    }

    private function string(mixed $value): ?string
    {
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function number(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }
}
