<?php

namespace App\Domain\Marketing;

use Illuminate\Support\Arr;

/**
 * Build the authorised aggregate snapshot an AI model may see.
 *
 * The snapshot contains metric ids, labels, units, values, the period they cover and the report each
 * figure came from. It contains no lead, contact, customer, employee or user record and no credential:
 * the executive board is already aggregate, so the model is handed aggregates and nothing else. The
 * hash is taken over the canonical form, so the same figures always hash to the same value and an
 * insight run can prove exactly which snapshot produced its claims.
 */
class InsightSnapshot
{
    public function __construct(private ExecutiveKpiService $kpi) {}

    /**
     * @return array<string, mixed>
     */
    public function build(int $organizationId, string $product, string $from, string $to): array
    {
        $board = $this->kpi->snapshot($organizationId, $product, $from, $to);

        $metrics = [];
        foreach ($board['metrics'] as $id => $metric) {
            $metrics[] = [
                'metric_id' => $id,
                'label' => $metric['label'],
                'unit' => $metric['unit'],
                'value' => $metric['value'],
                'previous_period_value' => $metric['previous'],
                'change_percent' => $metric['change_percent'],
                'period' => $board['period'],
                'previous_period' => $board['previous_period'],
                'source_report' => $metric['source']['label'],
                'source_reference' => $metric['source']['route'],
                'definition' => $metric['note'],
                'available' => $metric['value'] !== null,
            ];
        }
        usort($metrics, fn (array $a, array $b) => $a['metric_id'] <=> $b['metric_id']);

        $coverage = collect($board['coverage'])->sortBy('key')->values()->map(fn (array $row) => [
            'source' => $row['key'],
            'status' => $row['status'],
            'rows' => $row['rows'],
            'last_at' => $row['last_at'],
        ])->all();

        $snapshot = [
            'organization_id' => $organizationId,
            'product' => $product === '' ? 'every product' : $product,
            'period' => $board['period'],
            'previous_period' => $board['previous_period'],
            'base_currency' => $board['base_currency'],
            'metrics' => $metrics,
            'data_quality' => $coverage,
            'freshness' => [
                'newest_at' => $board['freshness']['newest_at'],
                'hours' => $board['freshness']['hours'],
                'stale' => $board['freshness']['stale'],
            ],
            'definitions' => [
                'platform_conversions' => 'Reported by the advertising platform on its own attribution window. Never added to CRM won deals.',
                'won_deals' => 'A deal Sales marked won and closed inside the period.',
                'won_revenue' => 'Finance net amount, excluding tax and issued credit notes.',
                'pipeline_amount' => 'Open opportunity amounts, a planning figure and not Finance revenue.',
            ],
        ];

        // Only the claim-bearing figures are hashed: a moving capture or freshness timestamp must not
        // make two identical requests look different, or the idempotency check could never work.
        $snapshot['snapshot_hash'] = hash('sha256', json_encode($this->canonical(Arr::only($snapshot, [
            'organization_id', 'product', 'period', 'previous_period', 'base_currency', 'metrics', 'definitions',
        ])), JSON_THROW_ON_ERROR));
        $snapshot['generated_at'] = $board['generated_at'];

        return $snapshot;
    }

    /**
     * Sort every associative array by key so the hash does not depend on insertion order.
     */
    private function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_keys($value) !== range(0, count($value) - 1)) {
            ksort($value);
        }

        foreach ($value as $key => $item) {
            $value[$key] = $this->canonical($item);
        }

        return $value;
    }
}
