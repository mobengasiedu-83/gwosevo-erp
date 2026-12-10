<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One alert that actually fired, for one rule and one complete window.
 *
 * The rule id and window key are unique, so evaluating the same window again — a retried job, an
 * overlapping scheduler, two workers — writes one event rather than a second copy. The evidence keeps
 * the observed value, the baseline it was compared with and the sample size, so a reader can see why
 * the alert exists instead of trusting the subject line.
 */
class AlertEvent extends Model
{
    public const STATUSES = ['open', 'acknowledged'];

    protected $fillable = [
        'organization_id', 'alert_rule_id', 'metric', 'window_key', 'window_start', 'window_end',
        'observed_value', 'baseline_value', 'change_percent', 'sample_volume', 'severity',
        'status', 'team', 'evidence', 'triggered_at', 'acknowledged_at', 'acknowledged_by',
    ];

    protected function casts(): array
    {
        return [
            'window_start' => 'date:Y-m-d',
            'window_end' => 'date:Y-m-d',
            'observed_value' => 'decimal:6',
            'baseline_value' => 'decimal:6',
            'change_percent' => 'decimal:8',
            'sample_volume' => 'integer',
            'evidence' => 'array',
            'triggered_at' => 'datetime',
            'acknowledged_at' => 'datetime',
        ];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(AlertRule::class, 'alert_rule_id');
    }
}
