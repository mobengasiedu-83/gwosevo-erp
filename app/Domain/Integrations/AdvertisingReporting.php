<?php

namespace App\Domain\Integrations;

use App\Models\AdAccount;
use App\Models\AdDailyFact;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Read the stored advertising facts into report rows and headline figures.
 *
 * One grain is read at a time: a campaign row is never added to its ad groups, because the provider
 * already reports those as different rows and adding them would count the same money twice. A ratio is
 * always computed from the two figures shown, so a zero denominator returns "not applicable" instead
 * of a zero that looks like a real result. Costs stay in the account's own currency; a consolidated
 * total is only offered when every amount in scope could be converted with an approved rate.
 */
class AdvertisingReporting
{
    /** Report tabs and the stored grain each one reads. */
    public const DIMENSIONS = ['campaigns' => 'campaign', 'ad_groups' => 'ad_group', 'ads' => 'ad'];

    /**
     * The reported window currently stored for the accounts in scope, with the window before it.
     *
     * @param  Collection<int, int>  $accountIds
     * @return array{start: string, end: string, previous_start: string, previous_end: string, has_previous: bool}|null
     */
    public function period(Collection $accountIds): ?array
    {
        if ($accountIds->isEmpty()) {
            return null;
        }

        $days = $this->windowDays();
        $latest = AdDailyFact::query()
            ->whereIn('ad_account_id', $accountIds)
            ->max('fact_date');
        if ($latest === null) {
            return null;
        }

        $end = CarbonImmutable::parse($latest);
        $start = $end->subDays($days - 1);
        $previousEnd = $start->subDay();
        $previousStart = $previousEnd->subDays($days - 1);

        $hasPrevious = AdDailyFact::query()
            ->whereIn('ad_account_id', $accountIds)
            ->whereBetween('fact_date', [$previousStart->toDateString(), $previousEnd->toDateString()])
            ->exists();

        return [
            'start' => $start->toDateString(),
            'end' => $end->toDateString(),
            'previous_start' => $previousStart->toDateString(),
            'previous_end' => $previousEnd->toDateString(),
            'has_previous' => $hasPrevious,
        ];
    }

    /**
     * One page of rows for a grain, with the change against the window before it.
     *
     * @param  Collection<int, int>  $accountIds
     * @param  array{start: string, end: string, previous_start: string, previous_end: string, has_previous: bool}|null  $period
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function rows(Collection $accountIds, string $level, ?array $period, bool $includeCost, int $perPage = 25, int $page = 1): LengthAwarePaginator
    {
        $perPage = max(5, min(100, $perPage));
        $page = max(1, $page);
        if ($period === null || ! in_array($level, AdAccount::LEVELS, true)) {
            return new LengthAwarePaginator([], 0, $perPage, $page);
        }

        $current = $this->aggregate($accountIds, $level, $period['start'], $period['end']);
        $previous = $period['has_previous']
            ? $this->aggregate($accountIds, $level, $period['previous_start'], $period['previous_end'])
            : [];

        $rows = [];
        foreach ($current as $key => $row) {
            $rows[] = $this->row($row, $previous[$key] ?? null, $includeCost);
        }
        usort($rows, function (array $a, array $b) use ($includeCost) {
            $left = $includeCost ? (float) ($a['spend'] ?? 0) : (float) $a['impressions'];
            $right = $includeCost ? (float) ($b['spend'] ?? 0) : (float) $b['impressions'];

            return $right <=> $left ?: strcmp((string) $a['entity'], (string) $b['entity']);
        });

        return new LengthAwarePaginator(
            array_slice($rows, ($page - 1) * $perPage, $perPage),
            count($rows),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );
    }

    /**
     * Sum the stored facts of one grain per account and entity.
     *
     * @param  Collection<int, int>  $accountIds
     * @return array<string, array<string, mixed>>
     */
    private function aggregate(Collection $accountIds, string $level, string $start, string $end): array
    {
        $facts = AdDailyFact::query()
            ->whereIn('ad_account_id', $accountIds)
            ->where('level', $level)
            ->whereBetween('fact_date', [$start, $end])
            ->get([
                'ad_account_id', 'external_id', 'entity_name', 'parent_external_id', 'currency',
                'impressions', 'clicks', 'spend', 'reported_conversions', 'conversion_value',
                'converted_spend', 'converted_value', 'action_type',
            ]);

        $rows = [];
        foreach ($facts as $fact) {
            $key = (int) $fact->ad_account_id.'|'.$fact->external_id;
            $rows[$key] ??= [
                'account_id' => (int) $fact->ad_account_id,
                'external_id' => (string) $fact->external_id,
                'entity' => (string) (filled($fact->entity_name) ? $fact->entity_name : $fact->external_id),
                'parent' => $fact->parent_external_id,
                'currencies' => [],
                'action_types' => [],
                'impressions' => 0,
                'clicks' => 0,
                'spend' => 0.0,
                'converted_spend' => 0.0,
                'conversions' => 0.0,
                'conversion_value' => 0.0,
                'converted_value' => 0.0,
                'missing_fx' => false,
            ];

            if (filled($fact->currency)) {
                $rows[$key]['currencies'][(string) $fact->currency] = true;
            }
            if (filled($fact->action_type)) {
                $rows[$key]['action_types'][(string) $fact->action_type] = true;
            }
            $rows[$key]['impressions'] += (int) $fact->impressions;
            $rows[$key]['clicks'] += (int) $fact->clicks;
            $rows[$key]['spend'] += (float) $fact->spend;
            $rows[$key]['converted_spend'] += (float) ($fact->converted_spend ?? 0);
            $rows[$key]['conversions'] += (float) $fact->reported_conversions;
            $rows[$key]['conversion_value'] += (float) $fact->conversion_value;
            $rows[$key]['converted_value'] += (float) ($fact->converted_value ?? 0);
            if ($fact->converted_spend === null && (float) $fact->spend > 0) {
                $rows[$key]['missing_fx'] = true;
            }
        }

        foreach ($rows as &$row) {
            $currencies = array_keys($row['currencies']);
            $row['currency_list'] = $currencies;
            $row['currency'] = match (count($currencies)) {
                0 => null,
                1 => $currencies[0],
                default => 'MIXED',
            };
            $row['action_type'] = $row['action_types'] === [] ? null : implode(', ', array_keys($row['action_types']));
            unset($row['currencies'], $row['action_types']);
        }
        unset($row);

        return $rows;
    }

    /**
     * One report row: the current figures, the previous figures and the change between them.
     *
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>|null  $previous
     * @return array<string, mixed>
     */
    private function row(array $current, ?array $previous, bool $includeCost): array
    {
        $impressions = (int) $current['impressions'];
        $clicks = (int) $current['clicks'];
        $conversions = round((float) $current['conversions'], 2);
        $spend = $includeCost ? round((float) $current['spend'], 2) : null;
        $value = $includeCost ? round((float) $current['conversion_value'], 2) : null;

        $previousClicks = (int) ($previous['clicks'] ?? 0);
        $previousConversions = round((float) ($previous['conversions'] ?? 0), 2);
        $previousSpend = $includeCost ? round((float) ($previous['spend'] ?? 0), 2) : null;

        return [
            'key' => (int) $current['account_id'].'|'.$current['external_id'],
            'account_id' => (int) $current['account_id'],
            'external_id' => (string) $current['external_id'],
            'entity' => (string) $current['entity'],
            'parent' => $current['parent'],
            'currency' => $current['currency'],
            'action_type' => $current['action_type'],
            'impressions' => $impressions,
            'clicks' => $clicks,
            'ctr' => $impressions > 0 ? round($clicks / $impressions * 100, 2) : null,
            'spend' => $spend,
            'cpc' => $spend !== null && $clicks > 0 ? round($spend / $clicks, 2) : null,
            'cpm' => $spend !== null && $impressions > 0 ? round($spend / $impressions * 1000, 2) : null,
            'conversions' => $conversions,
            'conversion_value' => $value,
            'cpa' => $spend !== null && $conversions > 0 ? round($spend / $conversions, 2) : null,
            'roas' => $spend !== null && $spend > 0 && $value !== null ? round($value / $spend, 2) : null,
            'previous_impressions' => (int) ($previous['impressions'] ?? 0),
            'previous_clicks' => $previousClicks,
            'previous_conversions' => $previousConversions,
            'previous_spend' => $previousSpend,
            'clicks_change' => $this->change($clicks, $previousClicks),
            'conversions_change' => $this->change($conversions, $previousConversions),
            'spend_change' => $spend === null ? null : $this->change($spend, $previousSpend),
            'has_previous' => $previous !== null,
        ];
    }

    /**
     * Headline figures for one grain, with the change against the window before it.
     *
     * Spend is only totalled when it is comparable: one currency in scope, or every amount converted
     * with an approved rate. Anything else is reported as unavailable rather than added across
     * currencies.
     *
     * @param  Collection<int, int>  $accountIds
     * @param  array{start: string, end: string, previous_start: string, previous_end: string, has_previous: bool}|null  $period
     * @return array{tiles: list<array<string, mixed>>, totals: array<string, mixed>|null, currencies: list<string>, consolidation: array{available: bool, missing: list<string>}, rows: int}
     */
    public function summary(Collection $accountIds, string $level, ?array $period, bool $includeCost): array
    {
        if ($period === null) {
            return ['tiles' => [], 'totals' => null, 'currencies' => [], 'consolidation' => ['available' => false, 'missing' => []], 'rows' => 0];
        }

        $current = $this->aggregate($accountIds, $level, $period['start'], $period['end']);
        $previous = $period['has_previous']
            ? $this->aggregate($accountIds, $level, $period['previous_start'], $period['previous_end'])
            : [];

        $totals = $this->totals($current, $includeCost);
        $before = $this->totals($previous, $includeCost);

        $tiles = [
            $this->tile('Impressions', $totals['impressions'], $before['impressions'], 0),
            $this->tile('Clicks', $totals['clicks'], $before['clicks'], 0),
            $this->tile('CTR', $totals['ctr'], $before['ctr'], 2, false, ' %'),
            $this->tile('Conversions', $totals['conversions'], $before['conversions'], 1),
        ];

        if ($includeCost) {
            $currency = $totals['currency'];
            $suffix = $currency === null ? '' : ' '.$currency;
            $tiles[] = $this->tile('Spend', $totals['spend'], $before['spend'], 2, false, $suffix, 'Unavailable');
            $tiles[] = $this->tile('CPC', $totals['cpc'], $before['cpc'], 2, true, $suffix);
            $tiles[] = $this->tile('CPM', $totals['cpm'], $before['cpm'], 2, true, $suffix);
            $tiles[] = $this->tile('CPA', $totals['cpa'], $before['cpa'], 2, true, $suffix);
            $tiles[] = $this->tile('ROAS', $totals['roas'], $before['roas'], 2, false, ' ×');
        }

        return [
            'tiles' => $tiles,
            'totals' => $totals,
            'currencies' => $totals['currencies'],
            'consolidation' => [
                'available' => $totals['spend'] !== null && ! $totals['mixed'],
                'missing' => $totals['missing'],
            ],
            'rows' => count($current),
        ];
    }

    /**
     * Combine one grain's rows into comparable totals.
     *
     * @param  array<string, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function totals(array $rows, bool $includeCost): array
    {
        $impressions = 0;
        $clicks = 0;
        $conversions = 0.0;
        $spend = 0.0;
        $convertedSpend = 0.0;
        $value = 0.0;
        $convertedValue = 0.0;
        $currencies = [];
        $missing = [];
        $complete = true;

        foreach ($rows as $row) {
            $impressions += (int) $row['impressions'];
            $clicks += (int) $row['clicks'];
            $conversions += (float) $row['conversions'];
            $spend += (float) $row['spend'];
            $convertedSpend += (float) $row['converted_spend'];
            $value += (float) $row['conversion_value'];
            $convertedValue += (float) $row['converted_value'];
            foreach ($row['currency_list'] as $currency) {
                $currencies[$currency] = true;
            }
            if ($row['missing_fx']) {
                $complete = false;
                foreach ($row['currency_list'] as $currency) {
                    $missing[$currency] = true;
                }
                if ($row['currency_list'] === []) {
                    $missing['an unreported currency'] = true;
                }
            }
        }

        $single = count($currencies) === 1;
        $currency = $single
            ? array_key_first($currencies)
            : ($currencies === [] ? null : strtoupper((string) config('erp.advertising.base_currency', 'GHS')));

        $spendTotal = null;
        $valueTotal = null;
        if ($includeCost) {
            if ($single) {
                $spendTotal = round($spend, 2);
                $valueTotal = round($value, 2);
            } elseif ($complete && $currencies !== []) {
                // Multi-currency: only a fully converted total is comparable.
                $spendTotal = round($convertedSpend, 2);
                $valueTotal = round($convertedValue, 2);
            }
        }

        return [
            'impressions' => $impressions,
            'clicks' => $clicks,
            'conversions' => round($conversions, 2),
            'spend' => $spendTotal,
            'value' => $valueTotal,
            'currency' => $currency,
            'mixed' => ! $single,
            'currencies' => array_keys($currencies),
            'missing' => array_keys($missing),
            'ctr' => $impressions > 0 ? round($clicks / $impressions * 100, 2) : null,
            'cpc' => $spendTotal !== null && $clicks > 0 ? round($spendTotal / $clicks, 2) : null,
            'cpm' => $spendTotal !== null && $impressions > 0 ? round($spendTotal / $impressions * 1000, 2) : null,
            'cpa' => $spendTotal !== null && $conversions > 0 ? round($spendTotal / $conversions, 2) : null,
            'roas' => $spendTotal !== null && $spendTotal > 0 && $valueTotal !== null ? round($valueTotal / $spendTotal, 2) : null,
        ];
    }

    /**
     * Daily points for the trend chart of one grain.
     *
     * @param  Collection<int, int>  $accountIds
     * @param  array{start: string, end: string, previous_start: string, previous_end: string, has_previous: bool}|null  $period
     * @return list<array{date: string, clicks: int, impressions: int, spend: float|null}>
     */
    public function daily(Collection $accountIds, string $level, ?array $period, bool $includeCost): array
    {
        if ($period === null) {
            return [];
        }

        $facts = AdDailyFact::query()
            ->whereIn('ad_account_id', $accountIds)
            ->where('level', $level)
            ->whereBetween('fact_date', [$period['start'], $period['end']])
            ->get(['fact_date', 'currency', 'spend', 'converted_spend', 'clicks', 'impressions']);

        $days = [];
        foreach ($facts as $fact) {
            $date = $fact->fact_date->toDateString();
            $days[$date] ??= ['date' => $date, 'spend' => 0.0, 'converted' => 0.0, 'currencies' => [], 'clicks' => 0, 'impressions' => 0, 'missing' => false];
            $days[$date]['spend'] += (float) $fact->spend;
            $days[$date]['converted'] += (float) ($fact->converted_spend ?? 0);
            $days[$date]['clicks'] += (int) $fact->clicks;
            $days[$date]['impressions'] += (int) $fact->impressions;
            if (filled($fact->currency)) {
                $days[$date]['currencies'][(string) $fact->currency] = true;
            }
            if ($fact->converted_spend === null && (float) $fact->spend > 0) {
                $days[$date]['missing'] = true;
            }
        }
        ksort($days);

        $points = [];
        foreach ($days as $day) {
            $single = count($day['currencies']) === 1;
            $points[] = [
                'date' => $day['date'],
                'clicks' => $day['clicks'],
                'impressions' => $day['impressions'],
                'spend' => ! $includeCost ? null : ($single ? round($day['spend'], 2) : ($day['missing'] || $day['currencies'] === [] ? null : round($day['converted'], 2))),
            ];
        }

        return $points;
    }

    /**
     * One headline figure with its change against the previous window.
     *
     * @return array{label: string, display: string, value: float|null, decimals: int, suffix: string, delta: float|null, improved: bool|null, inverse: bool}
     */
    private function tile(string $label, ?float $value, ?float $previous, int $decimals, bool $inverse = false, string $suffix = '', ?string $unavailable = null): array
    {
        $display = $value === null ? ($unavailable ?? 'N/A') : number_format($value, $decimals).$suffix;
        $delta = $value === null || $previous === null || $previous <= 0.0
            ? null
            : round(($value - $previous) / $previous * 100, 1);

        return [
            'label' => $label,
            'display' => $display,
            'value' => $value,
            'decimals' => $decimals,
            'suffix' => $suffix,
            'delta' => $delta,
            // A lower CPC, CPM or CPA is better, so the arrow follows the metric, not the sign.
            'improved' => $delta === null || $delta === 0.0 ? null : (($delta > 0) !== $inverse),
            'inverse' => $inverse,
        ];
    }

    private function windowDays(): int
    {
        return max(7, min(92, (int) config('erp.advertising.window_days', 28)));
    }

    private function change(float $value, ?float $previous): ?float
    {
        if ($previous === null || $previous <= 0.0) {
            return null;
        }

        return round(($value - $previous) / $previous * 100, 1);
    }
}
