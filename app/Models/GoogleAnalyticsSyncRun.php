<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One provider chunk: a property, a report menu and a date window, in one mode.
 *
 * The row is written before the provider is called and updated afterwards, so a failed or interrupted
 * run still explains itself on the sync health screen. The unique grain means replaying the same
 * chunk updates this row instead of adding a second history entry.
 */
class GoogleAnalyticsSyncRun extends Model
{
    /** The provider attempts one chunk may make before an operator is asked to look at it. */
    public const MAX_ATTEMPTS = 5;

    protected $fillable = [
        'organization_id',
        'google_analytics_connection_id',
        'report',
        'mode',
        'window_start',
        'window_end',
        'status',
        'attempts',
        'blocks',
        'rows',
        'error_code',
        'error_message',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'window_start' => 'date',
            'window_end' => 'date',
            'attempts' => 'integer',
            'blocks' => 'integer',
            'rows' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(GoogleAnalyticsConnection::class, 'google_analytics_connection_id');
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** Whether the run can still be retried without operator review. */
    public function retryable(int $limit = self::MAX_ATTEMPTS): bool
    {
        return in_array($this->status, ['queued', 'running', 'retrying'], true) && $this->attempts < $limit;
    }
}
