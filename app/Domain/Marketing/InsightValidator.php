<?php

namespace App\Domain\Marketing;

/**
 * Check a generated narrative against the snapshot it claims to describe.
 *
 * The model is not trusted to police itself. Every observation must name a metric the snapshot holds,
 * repeat a value that matches the stored figure within a small tolerance, and carry a claim. Every
 * hypothesis must be grounded in metric ids that exist. An output that fails these checks is stored
 * with its issues and marked "flagged", so a reviewer sees exactly which claim the model could not
 * support; it is never treated as an approved observation.
 */
class InsightValidator
{
    /** A claim may round a figure, but not misstate it by more than one percent. */
    private const TOLERANCE = 0.01;

    /**
     * @return array{valid: bool, issues: list<string>}
     */
    public function validate(array $output, array $snapshot): array
    {
        $issues = [];
        $metrics = collect($snapshot['metrics'] ?? [])->keyBy('metric_id');

        if (! is_string($output['summary'] ?? null) || trim((string) $output['summary']) === '') {
            $issues[] = 'The output has no summary.';
        }

        $observations = $output['observations'] ?? null;
        if (! is_array($observations)) {
            $issues[] = 'The output has no observations list.';
            $observations = [];
        }

        if ($observations === []) {
            $issues[] = 'The output contains no observations, so there is nothing to check against the snapshot.';
        }

        foreach (array_values($observations) as $index => $observation) {
            $number = $index + 1;
            if (! is_array($observation)) {
                $issues[] = "Observation {$number} is not an object.";

                continue;
            }

            $metricId = trim((string) ($observation['metric_id'] ?? ''));
            $metric = $metrics->get($metricId);
            if ($metric === null) {
                $issues[] = "Observation {$number} cites the unknown metric \"{$metricId}\".";

                continue;
            }

            if (! is_numeric($observation['value'] ?? null)) {
                $issues[] = "Observation {$number} does not state a numeric value for {$metricId}.";

                continue;
            }

            if ($metric['value'] === null) {
                $issues[] = "Observation {$number} cites {$metricId}, which has no stored value for this period.";

                continue;
            }

            $expected = (float) $metric['value'];
            $claimed = (float) $observation['value'];
            $allowed = max(0.01, abs($expected) * self::TOLERANCE);
            if (abs($expected - $claimed) > $allowed) {
                $issues[] = "Observation {$number} states {$claimed} for {$metricId} but the snapshot value is {$expected}.";
            }

            if (! is_string($observation['claim'] ?? null) || trim((string) $observation['claim']) === '') {
                $issues[] = "Observation {$number} has no claim text.";
            }
        }

        $hypotheses = $output['hypotheses'] ?? [];
        if (! is_array($hypotheses)) {
            $issues[] = 'The hypotheses field is not a list.';
            $hypotheses = [];
        }

        foreach (array_values($hypotheses) as $index => $hypothesis) {
            $number = $index + 1;
            if (! is_array($hypothesis)) {
                $issues[] = "Hypothesis {$number} is not an object.";

                continue;
            }

            if (! is_string($hypothesis['statement'] ?? null) || trim((string) $hypothesis['statement']) === '') {
                $issues[] = "Hypothesis {$number} has no statement.";
            }

            $basis = $hypothesis['basis_metric_ids'] ?? null;
            if (! is_array($basis) || $basis === []) {
                $issues[] = "Hypothesis {$number} does not name the metrics it is based on.";

                continue;
            }

            foreach ($basis as $metricId) {
                if ($metrics->get((string) $metricId) === null) {
                    $issues[] = "Hypothesis {$number} is based on the unknown metric \"{$metricId}\".";
                }
            }
        }

        $recommendations = $output['recommendations'] ?? [];
        if (! is_array($recommendations)) {
            $issues[] = 'The recommendations field is not a list.';
            $recommendations = [];
        }

        foreach (array_values($recommendations) as $index => $recommendation) {
            $number = $index + 1;
            if (! is_array($recommendation)) {
                $issues[] = "Recommendation {$number} is not an object.";

                continue;
            }

            if (! is_string($recommendation['action'] ?? null) || trim((string) $recommendation['action']) === '') {
                $issues[] = "Recommendation {$number} has no action.";
            }

            foreach ((array) ($recommendation['metric_ids'] ?? []) as $metricId) {
                if ($metrics->get((string) $metricId) === null) {
                    $issues[] = "Recommendation {$number} cites the unknown metric \"{$metricId}\".";
                }
            }
        }

        return ['valid' => $issues === [], 'issues' => array_values(array_unique($issues))];
    }
}
