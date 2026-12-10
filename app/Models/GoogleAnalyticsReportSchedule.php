<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A delivery schedule: which report, how often, and who may receive it.
 *
 * Only user ids are stored. Who may actually receive the file is decided again when the mail goes
 * out, so removing someone's access, membership or account stops their copy without touching the
 * schedule.
 */
class GoogleAnalyticsReportSchedule extends Model
{
    public const FREQUENCIES = ['daily' => 'Every day', 'weekly' => 'Every week', 'monthly' => 'Every month'];

    protected $fillable = [
        'organization_id',
        'google_analytics_saved_report_id',
        'report',
        'frequency',
        'recipient_user_ids',
        'filters',
        'format',
        'is_active',
        'next_run_at',
        'last_sent_at',
        'last_error',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'recipient_user_ids' => 'array',
            'filters' => 'array',
            'is_active' => 'boolean',
            'next_run_at' => 'datetime',
            'last_sent_at' => 'datetime',
        ];
    }

    public function savedReport(): BelongsTo
    {
        return $this->belongsTo(GoogleAnalyticsSavedReport::class, 'google_analytics_saved_report_id');
    }

    /** The next occurrence after the one being delivered now. */
    public function nextOccurrence(): CarbonImmutable
    {
        $base = $this->next_run_at ? $this->next_run_at->toImmutable() : CarbonImmutable::now();

        return match ($this->frequency) {
            'daily' => $base->addDay(),
            'monthly' => $base->addMonthNoOverflow(),
            default => $base->addWeek(),
        };
    }

    /**
     * Resolve the window a schedule sends, at delivery time.
     *
     * A rolling window always ends yesterday, which is the newest complete day, so a daily send never
     * claims a day Google is still counting. A custom window keeps the dates it was saved with.
     *
     * @param  array<string, mixed>  $filters
     * @return array{0: string, 1: string}
     */
    public static function windowFor(array $filters, ?CarbonImmutable $today = null): array
    {
        $kind = (string) ($filters['period_kind'] ?? 'last_28_days');
        $yesterday = ($today ?? CarbonImmutable::now())->startOfDay()->subDay();

        if ($kind === 'custom' && filled($filters['from'] ?? null) && filled($filters['to'] ?? null)) {
            $from = CarbonImmutable::parse((string) $filters['from'])->startOfDay();
            $to = CarbonImmutable::parse((string) $filters['to'])->startOfDay();

            return [$from->toDateString(), ($to->lessThan($from) ? $from : $to)->toDateString()];
        }

        $days = match ($kind) {
            'last_7_days' => 7,
            'last_90_days' => 90,
            default => 28,
        };

        return [$yesterday->subDays($days - 1)->toDateString(), $yesterday->toDateString()];
    }
}
