<?php

namespace App\Domain\Integrations;

/**
 * Normalises the stored connector figure snapshot for dashboards.
 *
 * MarketingPlatformReporter stores human-readable strings ("1,234", "12.3 %", "512.5 MB",
 * "3m 20s") because the connector page renders them verbatim. A dashboard needs numbers to total
 * accounts and to size comparison bars, so each value is parsed back into a number plus a unit.
 * Unrecognised values stay as text instead of failing the screen.
 */
final class MarketingPlatformFigures
{
    private const BYTE_UNITS = [
        'B' => 1,
        'KB' => 1024,
        'MB' => 1048576,
        'GB' => 1073741824,
        'TB' => 1099511627776,
    ];

    /**
     * Label fragments that describe an account rather than measure it, so totalling them would be
     * meaningless (status codes, currencies) or misleading (averages, scores, money in mixed
     * currencies).
     */
    private const NOT_TOTALABLE = [
        'status',
        'currency',
        'account',
        'project',
        'top event',
        'domain',
        'average',
        'score',
        'cost',
        'spend',
        'ratio',
    ];

    /**
     * @param  array<string, mixed>  $figures
     * @return list<array{label: string, display: string, value: float|null, unit: string, totalable: bool}>
     */
    public static function tiles(array $figures): array
    {
        $tiles = [];
        foreach ($figures as $label => $value) {
            $label = trim((string) $label);
            if ($label === '' || ! is_scalar($value)) {
                continue;
            }
            $tiles[] = self::tile($label, $value);
        }

        return $tiles;
    }

    /** @return array{label: string, display: string, value: float|null, unit: string, totalable: bool} */
    public static function tile(string $label, mixed $value): array
    {
        $parsed = self::parse($value);

        return [
            'label' => $label,
            'display' => $parsed['value'] === null
                ? trim((string) $value)
                : self::format($parsed['value'], $parsed['unit']),
            'value' => $parsed['value'],
            'unit' => $parsed['unit'],
            'totalable' => $parsed['value'] !== null && $parsed['unit'] === 'count' && self::measurable($label),
        ];
    }

    /** Render a parsed number using the same conventions as the connector page. */
    public static function format(float $value, string $unit): string
    {
        return match ($unit) {
            'percent' => number_format($value, 1).' %',
            'bytes' => self::humanBytes($value),
            'duration' => self::humanDuration($value),
            default => number_format($value, floor($value) === $value ? 0 : 2),
        };
    }

    /** @return array{value: float|null, unit: string} */
    private static function parse(mixed $value): array
    {
        if (is_int($value) || is_float($value)) {
            return ['value' => (float) $value, 'unit' => 'count'];
        }
        if (! is_string($value)) {
            return ['value' => null, 'unit' => 'text'];
        }

        $text = trim($value);
        if ($text === '') {
            return ['value' => null, 'unit' => 'text'];
        }
        if (preg_match('/^(-?\d+(?:\.\d+)?)\s*%$/', $text, $matches) === 1) {
            return ['value' => (float) $matches[1], 'unit' => 'percent'];
        }
        if (preg_match('/^(\d+(?:\.\d+)?)\s*(TB|GB|MB|KB|B)$/i', $text, $matches) === 1) {
            return ['value' => (float) $matches[1] * self::BYTE_UNITS[strtoupper($matches[2])], 'unit' => 'bytes'];
        }
        if (preg_match('/^(\d+)m\s(\d+)s$/', $text, $matches) === 1) {
            return ['value' => (float) ((int) $matches[1] * 60 + (int) $matches[2]), 'unit' => 'duration'];
        }
        if (preg_match('/^(\d+)\s*ms$/', $text, $matches) === 1) {
            return ['value' => (float) $matches[1] / 1000, 'unit' => 'duration'];
        }
        if (preg_match('/^(\d+(?:\.\d+)?)\s*s$/', $text, $matches) === 1) {
            return ['value' => (float) $matches[1], 'unit' => 'duration'];
        }
        if (preg_match('/^-?\d{1,3}(?:,\d{3})+(?:\.\d+)?$/', $text) === 1
            || preg_match('/^-?\d+(?:\.\d+)?$/', $text) === 1) {
            return ['value' => (float) str_replace(',', '', $text), 'unit' => 'count'];
        }

        return ['value' => null, 'unit' => 'text'];
    }

    private static function measurable(string $label): bool
    {
        $label = strtolower($label);
        foreach (self::NOT_TOTALABLE as $fragment) {
            if (str_contains($label, $fragment)) {
                return false;
            }
        }

        return true;
    }

    private static function humanBytes(float $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $index = 0;
        while ($bytes >= 1024 && $index < count($units) - 1) {
            $bytes /= 1024;
            $index++;
        }

        return round($bytes, 1).' '.$units[$index];
    }

    private static function humanDuration(float $seconds): string
    {
        if ($seconds < 1) {
            return max(0, (int) round($seconds * 1000)).' ms';
        }
        if ($seconds < 60) {
            return rtrim(rtrim(number_format($seconds, 2, '.', ''), '0'), '.').' s';
        }

        $total = (int) round($seconds);
        $hours = intdiv($total, 3600);
        $minutes = intdiv($total % 3600, 60);
        $remainder = $total % 60;

        return $hours > 0 ? $hours.'h '.$minutes.'m' : $minutes.'m '.$remainder.'s';
    }
}
