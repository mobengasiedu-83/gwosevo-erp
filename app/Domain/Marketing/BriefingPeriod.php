<?php

namespace App\Domain\Marketing;

use App\Models\ExecutiveBriefing;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Work out which complete period a briefing covers, and when it should run next.
 *
 * A weekly briefing covers the Monday to Sunday week before the run, and a monthly briefing covers the
 * previous calendar month; both are complete in the briefing's own timezone, which is why the period
 * is computed there rather than in the server's timezone. The occurrence key is the period itself, so a
 * repeated run, two workers or an overlapping scheduler produce one delivery per recipient instead of
 * two mails about the same week.
 */
class BriefingPeriod
{
    /**
     * @return array{from: string, to: string, key: string, label: string}
     */
    public function previous(ExecutiveBriefing $briefing, ?CarbonImmutable $now = null): array
    {
        $timezone = $this->timezone($briefing);
        $now = ($now ?? CarbonImmutable::now($timezone))->setTimezone($timezone);

        if ($briefing->cadence === 'monthly') {
            $start = $now->startOfMonth()->subMonthNoOverflow()->startOfMonth();
            $end = $start->endOfMonth();

            return [
                'from' => $start->toDateString(),
                'to' => $end->toDateString(),
                'key' => 'monthly:'.$start->format('Y-m'),
                'label' => $start->format('F Y'),
            ];
        }

        $start = $now->startOfWeek(CarbonInterface::MONDAY)->subWeek()->startOfDay();
        $end = $start->endOfWeek(CarbonInterface::SUNDAY)->startOfDay();

        return [
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'key' => 'weekly:'.$start->toDateString(),
            'label' => $start->format('j M').' – '.$end->format('j M Y'),
        ];
    }

    /** The next scheduled run time for a briefing, in its own timezone and configured hour. */
    public function nextRun(ExecutiveBriefing $briefing, ?CarbonImmutable $after = null): CarbonImmutable
    {
        $timezone = $this->timezone($briefing);
        $hour = max(0, min(23, (int) config('erp.executive.briefing.hour', 6)));
        $now = ($after ?? CarbonImmutable::now($timezone))->setTimezone($timezone);

        if ($briefing->cadence === 'monthly') {
            $day = max(1, min(28, (int) $briefing->day_of_month));
            $candidate = $now->startOfMonth()->addDays($day - 1)->setTime($hour, 0);
            if ($candidate->lessThanOrEqualTo($now)) {
                $candidate = $now->addMonthNoOverflow()->startOfMonth()->addDays($day - 1)->setTime($hour, 0);
            }

            return $candidate->utc();
        }

        $weekday = max(1, min(7, (int) $briefing->weekday));
        $candidate = $now->startOfWeek(CarbonInterface::MONDAY)->addDays($weekday - 1)->setTime($hour, 0);
        if ($candidate->lessThanOrEqualTo($now)) {
            $candidate = $candidate->addWeek();
        }

        return $candidate->utc();
    }

    /**
     * The period a scheduled run should cover: the complete period before the run date, not "now".
     *
     * Using the scheduled time means a scheduler that starts late still sends the correct week or month
     * rather than skipping one.
     *
     * @return array{from: string, to: string, key: string, label: string}
     */
    public function occurrenceFor(ExecutiveBriefing $briefing, CarbonImmutable $scheduledAt): array
    {
        return $this->previous($briefing, $scheduledAt->setTimezone($this->timezone($briefing)));
    }

    private function timezone(ExecutiveBriefing $briefing): string
    {
        $timezone = (string) ($briefing->timezone ?: config('erp.executive.briefing.timezone', config('app.timezone')));

        return in_array($timezone, timezone_identifiers_list(), true) ? $timezone : 'UTC';
    }

    /**
     * Rebuild a period from its stored occurrence key, so a queued or retried delivery covers the same
     * week or month it was queued for.
     *
     * @return array{from: string, to: string, key: string, label: string}|null
     */
    public function fromKey(string $key): ?array
    {
        if (str_starts_with($key, 'weekly:')) {
            $start = CarbonImmutable::parse(substr($key, 7))->startOfWeek(CarbonInterface::MONDAY)->startOfDay();
            $end = $start->endOfWeek(CarbonInterface::SUNDAY)->startOfDay();

            return [
                'from' => $start->toDateString(),
                'to' => $end->toDateString(),
                'key' => $key,
                'label' => $start->format('j M').' – '.$end->format('j M Y'),
            ];
        }

        if (str_starts_with($key, 'monthly:')) {
            $start = CarbonImmutable::parse(substr($key, 8).'-01')->startOfMonth();
            $end = $start->endOfMonth();

            return [
                'from' => $start->toDateString(),
                'to' => $end->toDateString(),
                'key' => $key,
                'label' => $start->format('F Y'),
            ];
        }

        return null;
    }
}
