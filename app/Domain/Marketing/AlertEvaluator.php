<?php

namespace App\Domain\Marketing;

use App\Models\AlertEvent;
use App\Models\AlertRule;
use App\Models\User;
use App\Notifications\ExecutiveAlertNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Evaluate the configured executive alert rules against complete windows only.
 *
 * A window ends yesterday, because a partial day would make every morning look like a decline. The
 * baseline is the complete window of the same length immediately before it, so the comparison is like
 * for like. Three rules keep the alert feed quiet and useful: the metric must carry at least the
 * minimum sample, the same rule cannot fire twice inside its cooldown, and the rule id plus the window
 * key is unique — evaluating the same window again writes one event, not a second copy.
 */
class AlertEvaluator
{
    public function __construct(private ExecutiveKpiService $kpi) {}

    /**
     * @return array{evaluated: int, triggered: int, skipped: list<array{rule: int, reason: string}>}
     */
    public function evaluate(int $organizationId, ?CarbonImmutable $asOf = null, ?string $timezone = null): array
    {
        $asOf = $asOf ?? CarbonImmutable::now($timezone ?? (string) config('erp.executive.timezone', config('app.timezone')));
        $lastCompleteDay = $asOf->startOfDay()->subDay();

        $rules = AlertRule::query()
            ->where('organization_id', $organizationId)
            ->where('is_enabled', true)
            ->orderBy('id')
            ->get();

        $triggered = 0;
        $skipped = [];

        foreach ($rules as $rule) {
            $metric = (string) $rule->metric;
            $rule->forceFill(['last_evaluated_at' => now()])->save();

            if ($this->kpi->definition($metric) === null) {
                $skipped[] = ['rule' => (int) $rule->id, 'reason' => 'The rule names a metric this deployment does not publish.'];

                continue;
            }

            $windowDays = max(1, min(90, (int) ($rule->window_days ?: config('erp.executive.alert_window_days', 7))));
            $windowEnd = $lastCompleteDay;
            $windowStart = $windowEnd->subDays($windowDays - 1);
            $baselineEnd = $windowStart->subDay();
            $baselineStart = $baselineEnd->subDays($windowDays - 1);
            $windowKey = $metric.':'.$windowEnd->toDateString();

            // Staleness is a state of the data, not a period comparison, so it is evaluated differently.
            if ($metric === 'data_staleness_hours') {
                $hours = $this->kpi->staleness($organizationId, (string) $rule->product_name)['hours'];
                if ($hours === null) {
                    $skipped[] = ['rule' => (int) $rule->id, 'reason' => 'No stored fact exists, so there is no age to compare.'];

                    continue;
                }
                if ($hours < abs((float) $rule->threshold)) {
                    continue;
                }
                if ($this->inCooldown($rule, $asOf) || $this->windowAlreadyAlerted($rule, $windowKey)) {
                    continue;
                }
                $triggered += $this->trigger($rule, $windowKey, $windowStart, $windowEnd, $hours, null, null, 1, [
                    'kind' => 'staleness',
                    'hours_since_newest_fact' => $hours,
                    'threshold_hours' => abs((float) $rule->threshold),
                ], $asOf) ? 1 : 0;

                continue;
            }

            $current = $this->kpi->figures($organizationId, (string) $rule->product_name, $windowStart->toDateString(), $windowEnd->toDateString());
            $previous = $this->kpi->figures($organizationId, (string) $rule->product_name, $baselineStart->toDateString(), $baselineEnd->toDateString());

            $value = $current['metrics'][$metric] ?? null;
            $baseline = $previous['metrics'][$metric] ?? null;
            $sample = $this->kpi->sampleVolume($metric, $current['metrics']);

            if (! is_numeric($value) || ! is_numeric($baseline)) {
                $skipped[] = ['rule' => (int) $rule->id, 'reason' => 'The metric is unavailable for this scope, so no honest comparison exists.'];

                continue;
            }

            if ($sample < (int) $rule->min_volume) {
                $skipped[] = ['rule' => (int) $rule->id, 'reason' => 'The sample is below the rule\'s minimum volume.'];

                continue;
            }

            if ((float) $baseline === 0.0) {
                $skipped[] = ['rule' => (int) $rule->id, 'reason' => 'The previous window is zero, so a percentage change cannot be computed.'];

                continue;
            }

            $change = round((((float) $value - (float) $baseline) / abs((float) $baseline)) * 100, 4);
            $threshold = abs((float) $rule->threshold);
            $breached = $rule->direction === 'drop' ? $change <= -$threshold : $change >= $threshold;

            if (! $breached) {
                continue;
            }

            if ($this->inCooldown($rule, $asOf) || $this->windowAlreadyAlerted($rule, $windowKey)) {
                continue;
            }

            $triggered += $this->trigger($rule, $windowKey, $windowStart, $windowEnd, (float) $value, (float) $baseline, $change, $sample, [
                'kind' => 'change',
                'metric' => $metric,
                'current_window' => ['from' => $windowStart->toDateString(), 'to' => $windowEnd->toDateString()],
                'baseline_window' => ['from' => $baselineStart->toDateString(), 'to' => $baselineEnd->toDateString()],
                'observed' => (float) $value,
                'baseline' => (float) $baseline,
                'change_percent' => $change,
                'threshold_percent' => $threshold,
                'direction' => (string) $rule->direction,
                'sample_volume' => $sample,
            ], $asOf) ? 1 : 0;
        }

        return ['evaluated' => $rules->count(), 'triggered' => $triggered, 'skipped' => $skipped];
    }

    /** A rule already fired inside its own cooldown, so the same problem is not mailed again. */
    private function inCooldown(AlertRule $rule, CarbonImmutable $asOf): bool
    {
        $minutes = max(0, (int) $rule->cooldown_minutes);
        if ($minutes === 0) {
            return false;
        }

        return AlertEvent::query()
            ->where('alert_rule_id', $rule->id)
            ->where('triggered_at', '>=', $asOf->subMinutes($minutes)->toDateTimeString())
            ->exists();
    }

    /** The unique rule and window key already has an event, so a replay writes nothing. */
    private function windowAlreadyAlerted(AlertRule $rule, string $windowKey): bool
    {
        return AlertEvent::query()
            ->where('alert_rule_id', $rule->id)
            ->where('window_key', $windowKey)
            ->exists();
    }

    /**
     * Store the event once and route it to the rule's team.
     *
     * @param  array<string, mixed>  $evidence
     */
    private function trigger(AlertRule $rule, string $windowKey, CarbonImmutable $start, CarbonImmutable $end, ?float $observed, ?float $baseline, ?float $change, int $sample, array $evidence, CarbonImmutable $triggeredAt): bool
    {
        $event = AlertEvent::query()->firstOrCreate(
            ['alert_rule_id' => $rule->id, 'window_key' => $windowKey],
            [
                'organization_id' => $rule->organization_id,
                'metric' => (string) $rule->metric,
                'window_start' => $start->toDateString(),
                'window_end' => $end->toDateString(),
                'observed_value' => $observed,
                'baseline_value' => $baseline,
                'change_percent' => $change,
                'sample_volume' => $sample,
                'severity' => $rule->direction === 'drop' ? 'warning' : 'info',
                'status' => 'open',
                'team' => $rule->team,
                'evidence' => $evidence,
                // The evaluation moment, not the wall clock, so a replay of the same run is explicit
                // and the cooldown is measured against the same window the rule was checked for.
                'triggered_at' => $triggeredAt->utc()->toDateTimeString(),
            ]
        );

        if (! $event->wasRecentlyCreated) {
            return false;
        }

        $this->notify($rule, $event);

        Log::channel('daily')->info('Executive alert triggered.', [
            'organization_id' => (int) $rule->organization_id,
            'alert_rule_id' => (int) $rule->id,
            'metric' => (string) $rule->metric,
            'window_key' => $windowKey,
            'team' => $rule->team,
        ]);

        return true;
    }

    /**
     * Mail the responsible people, resolving them now rather than when the rule was saved.
     *
     * A recipient who has been deactivated, removed from the organization or lost access receives
     * nothing, and a mail failure never prevents the event from being stored.
     */
    private function notify(AlertRule $rule, AlertEvent $event): void
    {
        $ids = collect((array) ($rule->recipient_user_ids ?? []))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return;
        }

        $recipients = User::query()
            ->whereIn('id', $ids->all())
            ->where('status', 'active')
            ->whereHas('organizations', fn ($query) => $query->whereKey((int) $rule->organization_id))
            ->get()
            ->filter(fn (User $user) => $user->isSuperAdmin() || $user->can('alerts.manage') || $user->can('executive.view'))
            ->values();

        foreach ($recipients as $recipient) {
            try {
                $recipient->notify(new ExecutiveAlertNotification($event, $rule));
            } catch (\Throwable $exception) {
                Log::channel('daily')->warning('Executive alert mail could not be sent.', [
                    'alert_event_id' => (int) $event->id,
                    'recipient_id' => (int) $recipient->id,
                    'reason' => $exception->getMessage(),
                ]);
            }
        }
    }
}
