<?php

namespace App\Domain\Integrations;

use App\Models\MarketingPlatformConnection;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Read Meta Ads daily campaign, ad set and ad figures from the Insights API.
 *
 * The request names its level, a one-day increment and an explicit attribution window, so the figure
 * that is stored can be reproduced from the same question later. Pages are followed through the
 * provider's own `paging.next` link, because a busy account does not fit one answer. The adapter only
 * reads: it never creates a campaign, changes a budget or publishes an ad, and Meta returns aggregate
 * rows only, never a person.
 */
class MetaAdsAdapter
{
    private const GRAPH_HOST = 'https://graph.facebook.com';

    private const TIMEOUT = 30;

    private const PAGE_LIMIT = 200;

    private const MAX_PAGES = 25;

    /** The action Meta reports for each ERP grain. */
    private const LEVELS = ['campaign' => 'campaign', 'ad_group' => 'adset', 'ad' => 'ad'];

    /**
     * Conversion action types in the order the ERP prefers them.
     *
     * Meta reports several actions for the same event (a pixel purchase and an omni purchase, for
     * example). One is chosen by this fixed order and stored with its own value, because adding the
     * actions together would count the same conversion more than once.
     */
    private const CONVERSION_ACTIONS = [
        'omni_purchase',
        'purchase',
        'offsite_conversion.fb_pixel_purchase',
        'lead',
        'offsite_conversion.fb_pixel_lead',
        'onsite_conversion.lead_grouped',
        'complete_registration',
        'offsite_conversion.fb_pixel_complete_registration',
    ];

    /**
     * @return array{provider: string, currency: string|null, timezone: string|null, attribution: string, levels: array<string, list<array<string, mixed>>>, entities: list<array<string, mixed>>}
     */
    public function fetch(MarketingPlatformConnection $connection, CarbonImmutable $start, CarbonImmutable $end, ?string $attributionWindow = null): array
    {
        $provider = 'Meta Ads';
        $credentials = is_array($connection->credentials) ? $connection->credentials : [];
        $token = $this->credential($provider, $credentials, 'access_token');
        $version = $this->version((string) ($credentials['api_version'] ?? ''));
        $accountId = $this->accountId((string) $connection->account_identifier);
        $proof = $this->proof($token, $credentials);

        $account = $this->get($provider, self::GRAPH_HOST.'/'.$version.'/'.$accountId, $this->params($token, $proof, [
            'fields' => 'name,currency,timezone_name,account_status',
        ]));
        if (! $account->successful()) {
            throw new ProviderRequestException($provider, 'ad account read', $account->status());
        }

        $currency = $this->string($account->json('currency'));
        $timezone = $this->string($account->json('timezone_name'));
        $windows = $this->attributionWindows($attributionWindow);
        $attribution = implode('+', $windows);

        $levels = [];
        $entities = [];

        foreach (self::LEVELS as $level => $metaLevel) {
            $rows = $this->insights($provider, $version, $accountId, $token, $proof, $metaLevel, $start, $end, $windows);
            $levels[$level] = [];

            foreach ($rows as $row) {
                $fact = $this->fact($level, $row, $currency, $timezone, $attribution);
                if ($fact === null) {
                    continue;
                }
                $levels[$level][] = $fact;
                $entities[$level.'|'.$fact['external_id']] = [
                    'level' => $level,
                    'external_id' => $fact['external_id'],
                    'parent_external_id' => $fact['parent_external_id'],
                    'name' => $fact['name'],
                    'status' => null,
                ];
            }
        }

        return [
            'provider' => (string) $connection->provider,
            'currency' => $currency,
            'timezone' => $timezone,
            'attribution' => $attribution,
            'levels' => $levels,
            'entities' => array_values($entities),
        ];
    }

    /**
     * Read one Insights level for the window and follow pagination to the end.
     *
     * The level, the daily increment and the attribution windows are all named explicitly, because a
     * stored figure is only comparable to another one read with the same three settings (task 4.04).
     *
     * @param  list<string>  $windows
     * @return list<array<string, mixed>>
     */
    private function insights(
        string $provider,
        string $version,
        string $accountId,
        string $token,
        ?string $proof,
        string $level,
        CarbonImmutable $start,
        CarbonImmutable $end,
        array $windows
    ): array {
        $fields = match ($level) {
            'campaign' => 'campaign_id,campaign_name,spend,impressions,clicks,actions,action_values',
            'adset' => 'campaign_id,adset_id,adset_name,spend,impressions,clicks,actions,action_values',
            default => 'adset_id,ad_id,ad_name,campaign_id,spend,impressions,clicks,actions,action_values',
        };

        $url = self::GRAPH_HOST.'/'.$version.'/'.$accountId.'/insights';
        $query = $this->params($token, $proof, [
            'fields' => $fields,
            'level' => $level,
            'time_increment' => 1,
            'time_range' => json_encode(['since' => $start->toDateString(), 'until' => $end->toDateString()]),
            'action_attribution_windows' => json_encode(array_values($windows)),
            'limit' => self::PAGE_LIMIT,
        ]);

        $rows = [];
        for ($page = 0; $page < self::MAX_PAGES && is_string($url) && $url !== ''; $page++) {
            // A paging link already carries its own query, so only the first page passes params.
            $response = $this->get($provider, $url, $page === 0 ? $query : null);
            if (! $response->successful()) {
                throw new ProviderRequestException($provider, 'insights read', $response->status());
            }

            $data = $response->json('data');
            if (is_array($data)) {
                $rows = array_merge($rows, array_values(array_filter($data, fn ($row) => is_array($row))));
            }

            $next = $response->json('paging.next');
            $url = is_string($next) ? $next : '';
        }

        return $rows;
    }

    /**
     * Normalise one Insights row into the stored fact shape.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>|null
     */
    private function fact(string $level, array $row, ?string $currency, ?string $timezone, string $attribution): ?array
    {
        $date = $this->string($row['date_start'] ?? null);
        if ($date === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return null;
        }

        [$externalId, $name, $parent] = match ($level) {
            'campaign' => [
                $this->string($row['campaign_id'] ?? null),
                $this->string($row['campaign_name'] ?? null),
                null,
            ],
            'ad_group' => [
                $this->string($row['adset_id'] ?? null),
                $this->string($row['adset_name'] ?? null),
                $this->string($row['campaign_id'] ?? null),
            ],
            default => [
                $this->string($row['ad_id'] ?? null),
                $this->string($row['ad_name'] ?? null),
                $this->string($row['adset_id'] ?? null),
            ],
        };

        if ($externalId === null) {
            return null;
        }

        $action = $this->conversion($row);

        return [
            'level' => $level,
            'external_id' => $externalId,
            'name' => $name ?? ucfirst(str_replace('_', ' ', $level)).' '.$externalId,
            'parent_external_id' => $parent,
            'status' => null,
            'date' => $date,
            'impressions' => (int) round((float) $this->number($row['impressions'] ?? 0)),
            'clicks' => (int) round((float) $this->number($row['clicks'] ?? 0)),
            'cost_micros' => null,
            'spend' => round((float) $this->number($row['spend'] ?? 0), 6),
            'conversions' => $action['count'],
            'conversion_value' => $action['value'],
            // The provider's own action type is kept, so a conversion is never described as another one.
            'action_type' => $action['type'],
            'currency' => $currency,
            'timezone' => $timezone,
            'attribution' => $attribution,
        ];
    }

    /**
     * The one conversion action this row is reported under, with its own value.
     *
     * @param  array<string, mixed>  $row
     * @return array{type: string|null, count: float, value: float}
     */
    private function conversion(array $row): array
    {
        $counts = $this->actionMap($row['actions'] ?? null);
        $values = $this->actionMap($row['action_values'] ?? null);

        foreach (self::CONVERSION_ACTIONS as $type) {
            if (array_key_exists($type, $counts) || array_key_exists($type, $values)) {
                return [
                    'type' => $type,
                    'count' => round($counts[$type] ?? 0.0, 4),
                    'value' => round($values[$type] ?? 0.0, 6),
                ];
            }
        }

        return ['type' => null, 'count' => 0.0, 'value' => 0.0];
    }

    /**
     * Sum the provider's action list by action type.
     *
     * Meta can return the same type twice in one answer, so the values are added per type rather than
     * taken from the first entry.
     *
     * @return array<string, float>
     */
    private function actionMap(mixed $actions): array
    {
        if (! is_array($actions)) {
            return [];
        }

        $map = [];
        foreach ($actions as $action) {
            if (! is_array($action) || ! is_string($action['action_type'] ?? null)) {
                continue;
            }
            $map[$action['action_type']] = ($map[$action['action_type']] ?? 0.0) + $this->number($action['value'] ?? 0);
        }

        return $map;
    }

    /**
     * The attribution windows to read with.
     *
     * A saved Meta window wins; otherwise the configured default is used. Only the four documented
     * values are accepted, so a typo cannot silently become "no attribution window".
     *
     * @return list<string>
     */
    private function attributionWindows(?string $stored): array
    {
        $allowed = ['7d_click', '1d_click', '7d_view', '1d_view'];
        $windows = array_values(array_filter(
            array_map('trim', explode('+', strtolower((string) $stored))),
            fn (string $window) => in_array($window, $allowed, true)
        ));

        if ($windows !== []) {
            return $windows;
        }

        $configured = array_values(array_filter(
            (array) config('erp.advertising.meta_attribution', ['7d_click', '1d_view']),
            fn ($window) => is_string($window) && in_array($window, $allowed, true)
        ));

        return $configured === [] ? ['7d_click', '1d_view'] : $configured;
    }

    /** `act_1234`, whether or not the stored identifier carried the prefix. */
    private function accountId(string $identifier): string
    {
        $digits = preg_replace('/\D/', '', $identifier);
        if (! is_string($digits) || $digits === '') {
            throw new ProviderRequestException('Meta Ads', 'account identifier check');
        }

        return 'act_'.$digits;
    }

    private function version(string $stored): string
    {
        $stored = trim($stored);
        if (preg_match('/^v?\d{1,2}\.\d$/', $stored) === 1) {
            return 'v'.ltrim($stored, 'vV');
        }

        $configured = (string) config('erp.advertising.meta_api_version', 'v21.0');

        return preg_match('/^v?\d{1,2}\.\d$/', $configured) === 1 ? 'v'.ltrim($configured, 'vV') : 'v21.0';
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function params(string $token, ?string $proof, array $extra): array
    {
        $params = ['access_token' => $token];
        if ($proof !== null) {
            $params['appsecret_proof'] = $proof;
        }

        return array_merge($params, $extra);
    }

    private function proof(string $token, array $credentials): ?string
    {
        $secret = $credentials['app_secret'] ?? null;

        return is_string($secret) && trim($secret) !== '' ? hash_hmac('sha256', $token, trim($secret)) : null;
    }

    /** @param array<string, mixed>|string|null $query */
    private function get(string $provider, string $url, array|string|null $query = null)
    {
        try {
            return Http::acceptJson()
                ->connectTimeout(5)
                ->timeout(self::TIMEOUT)
                ->withOptions(['allow_redirects' => false])
                ->get($url, $query);
        } catch (ConnectionException) {
            throw new ProviderRequestException($provider, 'read-only report');
        }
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
