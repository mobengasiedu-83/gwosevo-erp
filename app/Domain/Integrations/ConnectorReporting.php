<?php

namespace App\Domain\Integrations;

use App\Models\ConnectorSnapshot;
use App\Models\MarketingPlatformConnection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * History and reporting for the read-only marketing platform connectors.
 *
 * The connection row keeps the figures from the last access check. This service adds the piece a
 * dashboard needs: every check is recorded, so a report can show the latest figures, how they moved
 * since the reading before, and a small trend line. Connections that were checked before snapshots
 * were recorded still render, because the stored summary is used as the only available reading.
 */
final class ConnectorReporting
{
    /** How many stored checks a report reads. Older rows stay in the table for audit. */
    public const HISTORY_LIMIT = 30;

    /**
     * Record the figures one access check returned.
     *
     * Identical readings are skipped so an impatient operator clicking "check" twice does not create
     * a flat, meaningless step in the trend line.
     *
     * @param  array{summary?: string, figures?: array<string, mixed>}  $result
     */
    public function record(MarketingPlatformConnection $connection, array $result, string $source = 'check'): ?ConnectorSnapshot
    {
        $figures = $this->figures(is_array($result['figures'] ?? null) ? $result['figures'] : []);
        if ($figures === []) {
            return null;
        }

        $latest = ConnectorSnapshot::query()
            ->where('marketing_platform_connection_id', $connection->id)
            ->orderByDesc('captured_at')
            ->orderByDesc('id')
            ->first();
        if ($latest !== null && $latest->figures == $figures) {
            return null;
        }

        return ConnectorSnapshot::query()->create([
            'organization_id' => (int) $connection->organization_id,
            'provider' => (string) $connection->provider,
            'marketing_platform_connection_id' => (int) $connection->id,
            'source' => in_array($source, ['check', 'dashboard', 'report'], true) ? $source : 'check',
            'captured_at' => now(),
            'summary' => Str::limit((string) ($result['summary'] ?? ''), 250),
            'figures' => $figures,
        ]);
    }

    /**
     * Everything one connection report screen renders.
     *
     * @return array<string, mixed>
     */
    public function report(MarketingPlatformConnection $connection): array
    {
        $definition = MarketingPlatformCatalog::definition((string) $connection->provider);
        $history = $this->history($connection);
        $latest = $history->last();
        $previous = $history->count() > 1 ? $history->get($history->count() - 2) : null;
        $previousValues = collect(MarketingPlatformFigures::tiles(is_array($previous?->figures) ? $previous->figures : []))
            ->keyBy('label');

        $tiles = [];
        foreach (MarketingPlatformFigures::tiles(is_array($latest?->figures) ? $latest->figures : []) as $tile) {
            $tiles[] = $tile + [
                'delta' => $this->delta($tile, $previousValues->get($tile['label'])),
                'spark' => $this->spark($this->series($history, $tile['label'])),
            ];
        }

        $columns = array_slice(array_column($tiles, 'label'), 0, 5);
        $rows = [];
        foreach ($history->reverse()->take(12) as $snapshot) {
            $values = collect(MarketingPlatformFigures::tiles(is_array($snapshot->figures) ? $snapshot->figures : []))->keyBy('label');
            $rows[] = [
                'captured_at' => $snapshot->captured_at,
                'source' => (string) $snapshot->source,
                'summary' => filled($snapshot->summary) ? (string) $snapshot->summary : null,
                'values' => collect($columns)->mapWithKeys(
                    fn (string $column) => [$column => $values->get($column)['display'] ?? '—']
                )->all(),
            ];
        }

        $category = (string) ($definition['category'] ?? '');

        return [
            'id' => (int) $connection->id,
            'provider' => (string) ($definition['name'] ?? Str::headline((string) $connection->provider)),
            'provider_key' => (string) $connection->provider,
            'category' => $category,
            'category_name' => MarketingPlatformCatalog::CATEGORIES[$category] ?? null,
            'retrieves' => (string) ($definition['retrieves'] ?? ''),
            'docs' => (string) ($definition['docs'] ?? ''),
            'identifier' => (string) ($definition['identifier']['label'] ?? 'Account identifier'),
            'account' => (string) $connection->account_identifier,
            'label' => filled($connection->label) ? (string) $connection->label : null,
            'active' => (bool) $connection->is_active,
            'last_checked_at' => $connection->last_checked_at,
            'error' => filled($connection->last_error) ? (string) $connection->last_error : null,
            'summary' => filled($latest?->summary) ? (string) $latest->summary : null,
            'tiles' => $tiles,
            'columns' => $columns,
            'rows' => $rows,
            'samples' => $history->count(),
            'latest_at' => $latest?->captured_at,
        ];
    }

    /**
     * Compact latest-reading summaries for the connector reporting dashboard.
     *
     * @param  Collection<int, MarketingPlatformConnection>  $connections
     * @return array<int, array<string, mixed>>
     */
    public function summaries(Collection $connections): array
    {
        $ids = $connections->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($ids === []) {
            return [];
        }

        $grouped = ConnectorSnapshot::query()
            ->whereIn('marketing_platform_connection_id', $ids)
            ->orderBy('captured_at')
            ->orderBy('id')
            ->get()
            ->groupBy('marketing_platform_connection_id');

        $summaries = [];
        foreach ($connections as $connection) {
            $history = $grouped->get($connection->id, collect())->values();
            if ($history->isEmpty()) {
                $history = $this->legacyHistory($connection);
            }

            $latest = $history->last();
            $previous = $history->count() > 1 ? $history->get($history->count() - 2) : null;
            $tiles = MarketingPlatformFigures::tiles(is_array($latest?->figures) ? $latest->figures : []);
            $previousValues = collect(MarketingPlatformFigures::tiles(is_array($previous?->figures) ? $previous->figures : []))
                ->keyBy('label');

            $headline = collect($tiles)->first(fn (array $tile) => $tile['totalable']);
            $summaries[(int) $connection->id] = [
                'tiles' => array_slice($tiles, 0, 4),
                'change' => $headline === null ? null : $this->delta($headline, $previousValues->get($headline['label'])),
                'headline' => $headline['label'] ?? null,
                'captured_at' => $latest?->captured_at,
                'samples' => $history->count(),
                'reporting' => $tiles !== [],
                'spark' => $headline === null ? null : $this->spark($this->series($history, $headline['label'])),
            ];
        }

        return $summaries;
    }

    /** @return Collection<int, ConnectorSnapshot> */
    public function history(MarketingPlatformConnection $connection, int $limit = self::HISTORY_LIMIT): Collection
    {
        $history = ConnectorSnapshot::query()
            ->where('marketing_platform_connection_id', $connection->id)
            ->orderByDesc('captured_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reverse()
            ->values();

        return $history->isEmpty() ? $this->legacyHistory($connection) : $history;
    }

    /**
     * A connection checked before snapshot history existed still reports its stored reading.
     *
     * @return Collection<int, ConnectorSnapshot>
     */
    private function legacyHistory(MarketingPlatformConnection $connection): Collection
    {
        $figures = is_array($connection->last_summary)
            ? ($connection->last_summary['figures'] ?? null)
            : null;
        if (! is_array($figures) || $figures === []) {
            return collect();
        }

        return collect([new ConnectorSnapshot([
            'organization_id' => (int) $connection->organization_id,
            'provider' => (string) $connection->provider,
            'marketing_platform_connection_id' => (int) $connection->id,
            'source' => 'check',
            'captured_at' => $connection->last_checked_at ?? now(),
            'summary' => is_string($connection->last_summary['summary'] ?? null) ? $connection->last_summary['summary'] : null,
            'figures' => $this->figures($figures),
        ])]);
    }

    /**
     * Values for one metric across the stored checks, oldest first.
     *
     * @param  Collection<int, ConnectorSnapshot>  $history
     * @return list<array{captured_at: mixed, value: float}>
     */
    private function series(Collection $history, string $label): array
    {
        $series = [];
        foreach ($history as $snapshot) {
            foreach (MarketingPlatformFigures::tiles(is_array($snapshot->figures) ? $snapshot->figures : []) as $tile) {
                if ($tile['label'] === $label && $tile['value'] !== null) {
                    $series[] = ['captured_at' => $snapshot->captured_at, 'value' => (float) $tile['value']];
                }
            }
        }

        return $series;
    }

    /**
     * Change against the previous reading, or null when there is nothing to compare.
     *
     * @param  array{label: string, display: string, value: float|null, unit: string, totalable: bool}  $tile
     * @param  array{label: string, display: string, value: float|null, unit: string, totalable: bool}|null  $before
     * @return array{percent: float, previous: string, direction: string}|null
     */
    private function delta(array $tile, ?array $before): ?array
    {
        if ($before === null || $tile['value'] === null || $before['value'] === null || (float) $before['value'] === 0.0) {
            return null;
        }

        $percent = round((($tile['value'] - $before['value']) / abs((float) $before['value'])) * 100, 1);

        return [
            'percent' => $percent,
            'previous' => $before['display'],
            'direction' => $percent > 0 ? 'up' : ($percent < 0 ? 'down' : 'flat'),
        ];
    }

    /**
     * A 100 x 26 polyline for the metric trend, or null when a single reading cannot form a line.
     *
     * @param  list<array{captured_at: mixed, value: float}>  $series
     * @return array{points: string, first: float, last: float, change: float|null, samples: int}|null
     */
    private function spark(array $series): ?array
    {
        $count = count($series);
        if ($count < 2) {
            return null;
        }

        $values = array_column($series, 'value');
        $min = min($values);
        $max = max($values);
        $width = 100.0;
        $height = 26.0;
        $stepX = $width / ($count - 1);

        $points = [];
        foreach ($values as $index => $value) {
            $ratio = $max > $min ? ($value - $min) / ($max - $min) : 0.5;
            $points[] = round($index * $stepX, 2).','.round($height - 3 - $ratio * ($height - 6), 2);
        }

        $first = (float) $values[0];
        $last = (float) $values[$count - 1];

        return [
            'points' => implode(' ', $points),
            'first' => $first,
            'last' => $last,
            'change' => $first === 0.0 ? null : round((($last - $first) / abs($first)) * 100, 1),
            'samples' => $count,
        ];
    }

    /**
     * Keep only the plain labels and scalar values a provider returned.
     *
     * @param  array<mixed>  $figures
     * @return array<string, string|int|float>
     */
    private function figures(array $figures): array
    {
        $clean = [];
        foreach ($figures as $label => $value) {
            $label = trim(Str::limit((string) $label, 120, ''));
            if ($label === '' || ! is_scalar($value)) {
                continue;
            }
            $clean[$label] = is_string($value) ? Str::limit($value, 160, '') : $value;
        }

        return $clean;
    }
}
