<?php

namespace App\Domain\Integrations;

use App\Models\AdFxRate;
use Carbon\CarbonImmutable;

/**
 * Convert a native advertising amount with a rate Finance approved for that currency and day.
 *
 * The rate is looked up by organization, currency and date, using the newest approval on or before the
 * day the cost was incurred, and the exact rate, date and source are stored with the figure that was
 * converted. When no approved rate exists the converted amount stays empty: a missing rate is reported
 * as unavailable rather than filled with a guessed number, and the native amount is always shown.
 */
class AdvertisingFx
{
    /**
     * @return array{converted: float|null, rate: float|null, date: string|null, source: string|null}
     */
    public function convert(int $organizationId, string $baseCurrency, ?string $nativeCurrency, mixed $date, float $amount): array
    {
        $base = $this->currency($baseCurrency);
        $native = $this->currency($nativeCurrency);
        $day = $this->day($date);

        if ($base === null || $native === null || $day === null) {
            return ['converted' => null, 'rate' => null, 'date' => null, 'source' => null];
        }

        if ($base === $native) {
            return ['converted' => round($amount, 6), 'rate' => 1.0, 'date' => $day, 'source' => 'same currency'];
        }

        $rate = $this->rateFor($organizationId, $base, $native, $day);
        if ($rate === null) {
            return ['converted' => null, 'rate' => null, 'date' => null, 'source' => null];
        }

        return [
            'converted' => round($amount * (float) $rate->rate, 6),
            'rate' => (float) $rate->rate,
            'date' => $rate->rate_date->toDateString(),
            'source' => (string) ($rate->source ?: 'Finance approved'),
        ];
    }

    /** The newest approved rate for an organization and pair on or before a day. */
    public function rateFor(int $organizationId, string $baseCurrency, string $quoteCurrency, string $date): ?AdFxRate
    {
        return AdFxRate::query()
            ->where('organization_id', $organizationId)
            ->where('base_currency', strtoupper($baseCurrency))
            ->where('quote_currency', strtoupper($quoteCurrency))
            ->whereDate('rate_date', '<=', $date)
            ->orderByDesc('rate_date')
            ->first();
    }

    /** An ISO code, or null when the provider did not report one. */
    private function currency(mixed $value): ?string
    {
        $code = strtoupper(trim((string) $value));

        return preg_match('/^[A-Z]{3}$/', $code) === 1 ? $code : null;
    }

    private function day(mixed $value): ?string
    {
        try {
            return $value instanceof \DateTimeInterface
                ? CarbonImmutable::instance($value)->toDateString()
                : CarbonImmutable::parse((string) $value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
