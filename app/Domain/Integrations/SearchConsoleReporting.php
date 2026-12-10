<?php

namespace App\Domain\Integrations;

use App\Models\GoogleSearchConsoleFact;
use Carbon\CarbonImmutable;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Read a stored Search Console window into report rows.
 *
 * The sync stores one figure per grain for the reported window and the window before it, so a row can
 * carry its own change instead of only a headline change. CTR is always clicks over impressions and
 * average position is weighted by impressions, because averaging a rate or a rank across rows of
 * different sizes would flatter the quiet ones. Nothing here contacts a provider.
 */
class SearchConsoleReporting
{
    public const DIMENSIONS = ['query', 'page', 'device', 'country'];

    /**
     * The window currently stored for the properties in scope, with the window before it.
     *
     * @param  Collection<int, int>  $siteIds
     * @return array{start: string, end: string, previous_start: string, previous_end: string}|null
     */
    public function period(Collection $siteIds, string $searchType): ?array
    {
        if ($siteIds->isEmpty()) {
            return null;
        }

        $currentEnd = $this->scope($siteIds, $searchType)->max('period_end');
        if ($currentEnd === null) {
            return null;
        }
        $currentEndDate = CarbonImmutable::parse($currentEnd)->toDateString();
        $current = $this->scope($siteIds, $searchType)->whereDate('period_end', $currentEndDate)->orderBy('period_start')->first(['period_start', 'period_end']);
        if (! $current) {
            return null;
        }

        $previousEnd = $this->scope($siteIds, $searchType)
            ->whereDate('period_end', '<', $currentEndDate)
            ->max('period_end');
        $previousEndDate = $previousEnd === null ? null : CarbonImmutable::parse($previousEnd)->toDateString();
        $previous = $previousEndDate === null
            ? null
            : $this->scope($siteIds, $searchType)->whereDate('period_end', $previousEndDate)->orderBy('period_start')->first(['period_start', 'period_end']);

        return [
            'start' => $this->date($current->period_start),
            'end' => $this->date($current->period_end),
            'previous_start' => $previous ? $this->date($previous->period_start) : $this->date($current->period_start),
            'previous_end' => $previous ? $this->date($previous->period_end) : $this->date($current->period_start),
            'has_previous' => $previous !== null,
        ];
    }

    /**
     * One page of rows for a dimension, with the change against the window before it.
     *
     * @param  Collection<int, int>  $siteIds
     * @param  array{start: string, end: string, previous_start: string, previous_end: string, has_previous: bool}|null  $period
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function rows(Collection $siteIds, string $dimension, string $searchType, ?array $period, int $perPage = 25, int $page = 1): LengthAwarePaginator
    {
        $perPage = max(5, min(100, $perPage));
        $page = max(1, $page);
        if ($period === null || ! in_array($dimension, self::DIMENSIONS, true)) {
            return new LengthAwarePaginator([], 0, $perPage, $page);
        }

        $current = $this->aggregate($siteIds, $dimension, $searchType, $period['start'], $period['end']);
        $previous = $period['has_previous']
            ? $this->aggregate($siteIds, $dimension, $searchType, $period['previous_start'], $period['previous_end'])
            : [];

        $rows = [];
        foreach ($current as $hash => $row) {
            $before = $previous[$hash] ?? null;
            $rows[] = $this->row($row, $before);
        }
        usort($rows, fn (array $a, array $b) => [$b['clicks'], $a['value']] <=> [$a['clicks'], $b['value']]);

        return new LengthAwarePaginator(
            array_slice($rows, ($page - 1) * $perPage, $perPage),
            count($rows),
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()]
        );
    }

    /**
     * Pages and queries whose clicks fell, but only where the previous window had enough impressions.
     *
     * A handful of clicks moving is noise, so a row is only flagged once it was visible enough to be
     * meaningful. Clicks are search clicks from Search Console; they are not GA4 sessions and must not
     * be compared to that figure.
     *
     * @param  Collection<int, int>  $siteIds
     * @param  array{start: string, end: string, previous_start: string, previous_end: string, has_previous: bool}|null  $period
     * @return list<array<string, mixed>>
     */
    public function alerts(Collection $siteIds, string $searchType, ?array $period, int $limit = 5): array
    {
        if ($period === null || ! $period['has_previous']) {
            return [];
        }

        $minImpressions = max(1, (int) config('erp.search_console.alert_min_impressions', 100));
        $dropPercent = max(1.0, (float) config('erp.search_console.alert_click_drop_percent', 20));
        $alerts = [];

        foreach (['page', 'query'] as $dimension) {
            $current = $this->aggregate($siteIds, $dimension, $searchType, $period['start'], $period['end']);
            $previous = $this->aggregate($siteIds, $dimension, $searchType, $period['previous_start'], $period['previous_end']);

            foreach ($previous as $hash => $before) {
                $after = $current[$hash] ?? null;
                $row = $this->row($after ?? ['value' => $before['value']] + $before, $before);
                if ($row['previous_impressions'] < $minImpressions) {
                    continue;
                }
                if ($row['delta'] === null || $row['delta'] > -$dropPercent) {
                    continue;
                }
                $alerts[] = ['dimension' => $dimension] + $row;
            }
        }

        usort($alerts, fn (array $a, array $b) => $a['delta'] <=> $b['delta']);

        return array_slice($alerts, 0, max(1, $limit));
    }

    /**
     * Sum the same grain across every property in scope.
     *
     * @param  Collection<int, int>  $siteIds
     * @return array<string, array{value: string, clicks: int, impressions: int, position_weight: float}>
     */
    private function aggregate(Collection $siteIds, string $dimension, string $searchType, string $start, string $end): array
    {
        $rows = GoogleSearchConsoleFact::query()
            ->whereIn('google_search_console_site_id', $siteIds)
            ->where('dimension', $dimension)
            ->where('search_type', $searchType)
            ->whereDate('period_start', $start)
            ->whereDate('period_end', $end)
            ->get(['value_hash', 'dimension_value', 'clicks', 'impressions', 'position']);

        $totals = [];
        foreach ($rows as $row) {
            $hash = (string) $row->value_hash;
            $impressions = (int) $row->impressions;
            $totals[$hash] ??= ['value' => (string) $row->dimension_value, 'clicks' => 0, 'impressions' => 0, 'position_weight' => 0.0];
            $totals[$hash]['clicks'] += (int) $row->clicks;
            $totals[$hash]['impressions'] += $impressions;
            $totals[$hash]['position_weight'] += (float) $row->position * $impressions;
        }

        return $totals;
    }

    /**
     * One report row: the current figure, the previous figure and the click change.
     *
     * @param  array{value: string, clicks?: int, impressions?: int, position_weight?: float}  $current
     * @param  array{value: string, clicks: int, impressions: int, position_weight: float}|null  $previous
     * @return array<string, mixed>
     */
    private function row(array $current, ?array $previous): array
    {
        $clicks = (int) ($current['clicks'] ?? 0);
        $impressions = (int) ($current['impressions'] ?? 0);
        $previousClicks = (int) ($previous['clicks'] ?? 0);
        $previousImpressions = (int) ($previous['impressions'] ?? 0);

        return [
            'value' => (string) ($current['value'] ?? $previous['value'] ?? ''),
            'clicks' => $clicks,
            'impressions' => $impressions,
            // CTR is always computed from the two figures shown, never taken from a stored ratio.
            'ctr' => $impressions > 0 ? round($clicks / $impressions * 100, 2) : 0.0,
            'position' => $impressions > 0 ? round((float) ($current['position_weight'] ?? 0) / $impressions, 1) : 0.0,
            'previous_clicks' => $previousClicks,
            'previous_impressions' => $previousImpressions,
            'previous_ctr' => $previousImpressions > 0 ? round($previousClicks / $previousImpressions * 100, 2) : 0.0,
            'previous_position' => $previousImpressions > 0 ? round((float) ($previous['position_weight'] ?? 0) / $previousImpressions, 1) : 0.0,
            'delta' => $previousClicks > 0 ? round(($clicks - $previousClicks) / $previousClicks * 100, 1) : null,
        ];
    }

    /** @param  Collection<int, int>  $siteIds */
    private function scope(Collection $siteIds, string $searchType)
    {
        return GoogleSearchConsoleFact::query()
            ->whereIn('google_search_console_site_id', $siteIds)
            ->where('search_type', $searchType);
    }

    private function date(mixed $value): string
    {
        return $value instanceof \DateTimeInterface
            ? CarbonImmutable::instance($value)->toDateString()
            : (string) $value;
    }
}
