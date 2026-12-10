<?php

namespace App\Domain\Integrations;

use App\Models\AdAccount;
use App\Models\AdDailyFact;
use App\Models\AdEntity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Store read-only Google Ads and Meta Ads figures for the accounts mapped to an organization.
 *
 * Two windows of daily facts are read: the reported window and the window before it, so a row can show
 * its own change. Every grain is stored as its own row and the grains are never added together. A
 * provider failure is isolated to its account: the other accounts are stored, the failed account keeps
 * the first error message and its earlier figures stay where they are. A run is idempotent because the
 * account's rows for exactly the two windows are replaced inside one transaction.
 */
class AdvertisingSyncService
{
    public function __construct(
        private GoogleAdsAdapter $googleAds,
        private MetaAdsAdapter $metaAds,
        private AdvertisingFx $fx
    ) {}

    /**
     * The window read by a run: the reported window plus the window before it.
     *
     * @return array{start: CarbonImmutable, end: CarbonImmutable, reported_start: CarbonImmutable}
     */
    public function window(): array
    {
        $days = max(7, min(92, (int) config('erp.advertising.window_days', 28)));
        $lag = max(0, min(14, (int) config('erp.advertising.lag_days', 2)));
        $end = CarbonImmutable::today()->subDays($lag);

        return [
            'start' => $end->subDays($days * 2 - 1),
            'end' => $end,
            'reported_start' => $end->subDays($days - 1),
        ];
    }

    /**
     * @return array{synced: int, skipped: int, failed: list<array{account: string, message: string}>}
     */
    public function syncOrganization(int $organizationId, ?int $accountId = null): array
    {
        $accounts = AdAccount::query()
            ->with('connection')
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->when($accountId, fn ($query) => $query->whereKey($accountId))
            ->orderBy('id')
            ->get();

        /** @var array{synced: int, skipped: int, failed: list<array{account: string, message: string}>} $result */
        $result = ['synced' => 0, 'skipped' => 0, 'failed' => []];
        foreach ($accounts as $account) {
            $connection = $account->connection;
            if (! $connection || ! $connection->is_active || ! is_array($connection->credentials) || $connection->credentials === []) {
                $result['skipped']++;

                continue;
            }

            try {
                $this->syncAccount($account);
                $result['synced']++;
            } catch (Throwable $exception) {
                $result['failed'][] = [
                    'account' => $account->displayName(),
                    'message' => $exception->getMessage() ?: 'The provider did not return a usable report.',
                ];
            }
        }

        return $result;
    }

    public function syncAccount(AdAccount $account): AdAccount
    {
        if (! $account->is_active) {
            throw new RuntimeException('This advertising account is disabled and is not read.');
        }

        $connection = $account->connection;
        if (! $connection) {
            throw new RuntimeException('The connector connection for this advertising account no longer exists.');
        }
        if (! $connection->is_active) {
            throw new RuntimeException('The connector connection for this advertising account is disabled in Integration & API Management.');
        }

        $window = $this->window();

        try {
            $report = $this->read($account, $window['start'], $window['end']);
        } catch (Throwable $exception) {
            $account->forceFill([
                'last_error' => mb_substr($exception->getMessage() ?: 'Advertising read failed.', 0, 255),
            ])->save();

            Log::channel('integrations')->warning('Advertising account sync failed.', [
                'organization_id' => (int) $account->organization_id,
                'account_id' => (int) $account->id,
                'provider' => (string) $account->provider,
                'error' => $exception->getMessage(),
            ]);

            throw $exception;
        }

        return $this->store($account, $report, $window);
    }

    /**
     * Replace the account's rows for exactly the two windows, then record the freshness summary.
     *
     * @param  array<string, mixed>  $report
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, reported_start: CarbonImmutable}  $window
     */
    private function store(AdAccount $account, array $report, array $window): AdAccount
    {
        /** @var AdAccount $stored */
        $stored = DB::transaction(function () use ($account, $report, $window): AdAccount {
            AdDailyFact::query()
                ->where('ad_account_id', (int) $account->id)
                ->whereBetween('fact_date', [$window['start']->toDateString(), $window['end']->toDateString()])
                ->delete();

            AdEntity::query()->where('ad_account_id', (int) $account->id)->delete();

            $capturedAt = now();
            $currency = $this->currency($report['currency'] ?? null);
            $organizationId = (int) $account->organization_id;
            $baseCurrency = (string) config('erp.advertising.base_currency', 'GHS');
            $attribution = (string) ($report['attribution'] ?? 'provider_default');

            /** @var list<array<string, mixed>> $facts */
            $facts = [];
            /** @var array<string, int> $counts */
            $counts = [];
            /** @var array<string, true> $missing */
            $missing = [];

            foreach ((array) $report['levels'] as $level => $rows) {
                $counts[$level] = 0;
                foreach ((array) $rows as $row) {
                    // A provider may report a blank or non-string currency on a row. The account's
                    // own currency is used then, so the amount is still converted with an approved
                    // rate instead of being reported as an unknown currency.
                    $nativeCurrency = $this->currency($row['currency'] ?? null) ?? $currency;
                    $amount = $this->fx->convert($organizationId, $baseCurrency, $nativeCurrency, $row['date'], (float) ($row['spend'] ?? 0));
                    $value = $this->fx->convert($organizationId, $baseCurrency, $nativeCurrency, $row['date'], (float) ($row['conversion_value'] ?? 0));
                    if ($amount['converted'] === null && (float) ($row['spend'] ?? 0) > 0) {
                        $missing[$this->currency($nativeCurrency) ?? 'UNKNOWN'] = true;
                    }

                    $facts[] = [
                        'organization_id' => (int) $account->organization_id,
                        'ad_account_id' => (int) $account->id,
                        'provider' => (string) $account->provider,
                        'level' => (string) $level,
                        'external_id' => mb_substr((string) $row['external_id'], 0, 190),
                        'entity_name' => mb_substr((string) ($row['name'] ?? ''), 0, 255),
                        'parent_external_id' => filled($row['parent_external_id'] ?? null) ? mb_substr((string) $row['parent_external_id'], 0, 190) : null,
                        'fact_date' => (string) $row['date'],
                        'currency' => $this->currency($nativeCurrency),
                        'timezone' => filled($report['timezone'] ?? null) ? mb_substr((string) $report['timezone'], 0, 64) : null,
                        'attribution_window' => mb_substr($attribution, 0, 60),
                        'impressions' => (int) ($row['impressions'] ?? 0),
                        'clicks' => (int) ($row['clicks'] ?? 0),
                        'cost_micros' => $row['cost_micros'] ?? null,
                        'spend' => round((float) ($row['spend'] ?? 0), 6),
                        'reported_conversions' => round((float) ($row['conversions'] ?? 0), 4),
                        'conversion_value' => round((float) ($row['conversion_value'] ?? 0), 6),
                        'action_type' => filled($row['action_type'] ?? null) ? mb_substr((string) $row['action_type'], 0, 80) : null,
                        'converted_spend' => $amount['converted'],
                        'converted_value' => $value['converted'],
                        'fx_rate' => $amount['rate'],
                        'fx_date' => $amount['date'],
                        'fx_source' => $amount['source'],
                        'captured_at' => $capturedAt,
                        'created_at' => $capturedAt,
                        'updated_at' => $capturedAt,
                    ];
                    $counts[$level]++;
                }
            }

            foreach (array_chunk($facts, 200) as $chunk) {
                AdDailyFact::query()->insert($chunk);
            }

            /** @var list<array<string, mixed>> $entities */
            $entities = [];
            foreach ((array) $report['entities'] as $entity) {
                $entities[] = [
                    'organization_id' => (int) $account->organization_id,
                    'ad_account_id' => (int) $account->id,
                    'provider' => (string) $account->provider,
                    'level' => (string) $entity['level'],
                    'external_id' => mb_substr((string) $entity['external_id'], 0, 190),
                    'parent_external_id' => filled($entity['parent_external_id'] ?? null) ? mb_substr((string) $entity['parent_external_id'], 0, 190) : null,
                    'name' => mb_substr((string) ($entity['name'] ?? ''), 0, 255),
                    'status' => filled($entity['status'] ?? null) ? mb_substr((string) $entity['status'], 0, 40) : null,
                    'captured_at' => $capturedAt,
                    'created_at' => $capturedAt,
                    'updated_at' => $capturedAt,
                ];
            }
            foreach (array_chunk($entities, 200) as $chunk) {
                AdEntity::query()->insert($chunk);
            }

            $account->forceFill([
                'currency' => $this->currency($currency),
                'timezone' => filled($report['timezone'] ?? null) ? mb_substr((string) $report['timezone'], 0, 64) : null,
                'last_synced_at' => now(),
                'last_error' => null,
                'last_summary' => [
                    'window' => ['start' => $window['start']->toDateString(), 'end' => $window['end']->toDateString()],
                    'reported_window' => ['start' => $window['reported_start']->toDateString(), 'end' => $window['end']->toDateString()],
                    'levels' => $counts,
                    'facts' => count($facts),
                    'currency' => $this->currency($currency),
                    'base_currency' => $baseCurrency,
                    'attribution' => $attribution,
                    'missing_fx' => array_keys($missing),
                ],
            ])->save();

            Log::channel('integrations')->info('Advertising account figures stored.', [
                'organization_id' => (int) $account->organization_id,
                'account_id' => (int) $account->id,
                'provider' => (string) $account->provider,
                'window' => [$window['start']->toDateString(), $window['end']->toDateString()],
                'facts' => count($facts),
                'missing_fx' => array_keys($missing),
            ]);

            return $account->refresh();
        });

        return $stored;
    }

    /**
     * Read one account through the adapter that belongs to its provider.
     *
     * @return array<string, mixed>
     */
    private function read(AdAccount $account, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $connection = $account->connection;
        if (! $connection) {
            throw new RuntimeException('The connector connection for this advertising account no longer exists.');
        }

        return match ((string) $account->provider) {
            'google_ads' => $this->googleAds->fetch($connection, $start, $end),
            'meta_ads' => $this->metaAds->fetch($connection, $start, $end, (string) $account->attribution_window),
            default => throw new RuntimeException('This advertising provider is not supported by campaign reporting.'),
        };
    }

    private function currency(mixed $value): ?string
    {
        $code = strtoupper(trim((string) $value));

        return preg_match('/^[A-Z]{3}$/', $code) === 1 ? $code : null;
    }
}
