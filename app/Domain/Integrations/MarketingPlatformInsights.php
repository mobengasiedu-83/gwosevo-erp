<?php

namespace App\Domain\Integrations;

use App\Models\MarketingPlatformConnection;
use Illuminate\Support\Collection;

/**
 * Builds the read-only board behind the connector insight dashboards.
 *
 * Every provider keeps its own section because the platforms measure different things: Instagram
 * reports followers and reach, Google Ads reports clicks and cost, Bunny.net reports bandwidth.
 * Figures come from the snapshot MarketingPlatformReporter stored during the last access check, so
 * the dashboard never contacts a provider and never shows a credential.
 */
final class MarketingPlatformInsights
{
    /**
     * @param  Collection<int, MarketingPlatformConnection>  $connections
     * @param  array<string, string>  $categories
     * @param  list<string>  $visibleCategories
     */
    public function board(Collection $connections, array $categories, array $visibleCategories, ?string $category = null): array
    {
        $groups = [];
        $totals = ['accounts' => 0, 'reporting' => 0, 'metrics' => 0, 'failing' => 0, 'checked_at' => null];

        foreach ($visibleCategories as $key) {
            if ($category !== null && $key !== $category) {
                continue;
            }

            $providers = [];
            foreach (MarketingPlatformCatalog::providersFor($key) as $providerKey) {
                $definition = MarketingPlatformCatalog::definition($providerKey);
                if ($definition === null) {
                    continue;
                }
                $providers[] = $this->provider($providerKey, $definition, $connections->where('provider', $providerKey)->values());
            }

            $group = [
                'key' => $key,
                'name' => $categories[$key] ?? $key,
                'providers' => $providers,
                'accounts' => 0,
                'reporting' => 0,
                'metrics' => 0,
                'failing' => 0,
                'checked_at' => null,
            ];
            foreach ($providers as $provider) {
                $group['accounts'] += count($provider['accounts']);
                $group['reporting'] += $provider['reporting'];
                $group['metrics'] += $provider['metrics'];
                $group['failing'] += $provider['failing'];
                if ($provider['checked_at'] && ($group['checked_at'] === null || $provider['checked_at']->greaterThan($group['checked_at']))) {
                    $group['checked_at'] = $provider['checked_at'];
                }
            }
            $groups[$key] = $group;

            $totals['accounts'] += $group['accounts'];
            $totals['reporting'] += $group['reporting'];
            $totals['metrics'] += $group['metrics'];
            $totals['failing'] += $group['failing'];
            if ($group['checked_at'] && ($totals['checked_at'] === null || $group['checked_at']->greaterThan($totals['checked_at']))) {
                $totals['checked_at'] = $group['checked_at'];
            }
        }

        return ['groups' => $groups, 'totals' => $totals];
    }

    /**
     * @param  array<string, mixed>  $definition
     * @param  Collection<int, MarketingPlatformConnection>  $connections
     */
    private function provider(string $key, array $definition, Collection $connections): array
    {
        $accounts = [];
        $columns = [];
        $sums = [];
        $checkedAt = null;

        foreach ($connections as $connection) {
            $snapshot = is_array($connection->last_summary) ? $connection->last_summary : [];
            $tiles = MarketingPlatformFigures::tiles(is_array($snapshot['figures'] ?? null) ? $snapshot['figures'] : []);
            $accounts[] = [
                'id' => $connection->id,
                'identifier' => (string) $connection->account_identifier,
                'label' => filled($connection->label) ? (string) $connection->label : null,
                'active' => (bool) $connection->is_active,
                'checked_at' => $connection->last_checked_at,
                'error' => filled($connection->last_error) ? (string) $connection->last_error : null,
                'summary' => filled($snapshot['summary'] ?? null) ? (string) $snapshot['summary'] : null,
                'tiles' => $tiles,
                'reporting' => $tiles !== [],
            ];

            foreach ($tiles as $tile) {
                $columns[$tile['label']] = true;
                if (! $tile['totalable']) {
                    continue;
                }
                $sums[$tile['label']] ??= ['label' => $tile['label'], 'unit' => $tile['unit'], 'value' => 0.0, 'accounts' => 0];
                $sums[$tile['label']]['value'] += (float) $tile['value'];
                $sums[$tile['label']]['accounts']++;
            }

            if ($connection->last_checked_at && ($checkedAt === null || $connection->last_checked_at->greaterThan($checkedAt))) {
                $checkedAt = $connection->last_checked_at;
            }
        }

        $totals = [];
        foreach ($sums as $sum) {
            // A "total" of one account would just repeat the figure shown below it.
            if ($sum['accounts'] < 2) {
                continue;
            }
            $totals[] = [
                'label' => $sum['label'],
                'display' => MarketingPlatformFigures::format($sum['value'], $sum['unit']),
                // The dashboard animates the figure up to its stored value, so the raw number and
                // its unit travel with the formatted text. Both are already public on this screen.
                'value' => $sum['value'],
                'unit' => $sum['unit'],
                'accounts' => $sum['accounts'],
            ];
        }

        return [
            'key' => $key,
            'name' => (string) $definition['name'],
            'category' => (string) $definition['category'],
            'priority' => (string) $definition['priority'],
            'retrieves' => (string) $definition['retrieves'],
            'docs' => (string) $definition['docs'],
            'identifier' => (string) $definition['identifier']['label'],
            'accounts' => $accounts,
            'columns' => array_slice(array_keys($columns), 0, 6),
            'totals' => $totals,
            'headline' => $this->headline($accounts),
            'reporting' => count(array_filter($accounts, fn (array $account) => $account['reporting'])),
            'failing' => count(array_filter($accounts, fn (array $account) => $account['error'] !== null)),
            'checked_at' => $checkedAt,
            'metrics' => count($columns),
        ];
    }

    /**
     * Pick the figure the reporting accounts share so they can be compared on one scale.
     *
     * @param  list<array<string, mixed>>  $accounts
     * @return array{label: string, scale: float, rows: list<array<string, mixed>>}|null
     */
    private function headline(array $accounts): ?array
    {
        $coverage = [];
        $order = [];
        foreach ($accounts as $account) {
            foreach ($account['tiles'] as $tile) {
                if (! $tile['totalable']) {
                    continue;
                }
                $order[$tile['label']] ??= count($order);
                $coverage[$tile['label']] = ($coverage[$tile['label']] ?? 0) + 1;
            }
        }
        if ($coverage === []) {
            return null;
        }

        // Widest coverage wins; the reporter's own order breaks the tie.
        $candidates = array_keys($coverage);
        usort($candidates, fn (string $a, string $b) => ($coverage[$b] <=> $coverage[$a]) ?: ($order[$a] <=> $order[$b]));
        $label = $candidates[0];

        $rows = [];
        foreach ($accounts as $account) {
            foreach ($account['tiles'] as $tile) {
                if ($tile['label'] !== $label) {
                    continue;
                }
                $rows[] = [
                    'id' => $account['id'],
                    'identifier' => $account['identifier'],
                    'label' => $account['label'],
                    'display' => $tile['display'],
                    'value' => (float) $tile['value'],
                ];
            }
        }
        usort($rows, fn (array $a, array $b) => $b['value'] <=> $a['value']);

        $scale = max(1.0, (float) max(array_column($rows, 'value')));
        foreach ($rows as $index => $row) {
            $rows[$index]['share'] = round($row['value'] / $scale * 100, 1);
        }

        return ['label' => $label, 'scale' => $scale, 'rows' => $rows];
    }
}
