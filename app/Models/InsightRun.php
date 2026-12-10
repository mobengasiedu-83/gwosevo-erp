<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One AI-generated executive narrative, with everything needed to audit it.
 *
 * The row stores the exact authorised aggregate snapshot the model was given and its hash, together
 * with the model name and prompt version. The output is not distributed on generation: it waits for a
 * human with insights.review to approve it, and an output that cites a metric the snapshot does not
 * contain is stored as "flagged" instead of being presented as fact.
 */
class InsightRun extends Model
{
    public const STATUSES = ['queued', 'pending', 'flagged', 'approved', 'rejected', 'failed'];

    /** The statuses whose output may appear in a delivered briefing. */
    public const DISTRIBUTABLE = ['approved'];

    protected $fillable = [
        'organization_id', 'requested_by', 'scope', 'snapshot_hash', 'input_snapshot', 'model',
        'prompt_version', 'output', 'validation_issues', 'review_status', 'error', 'reviewed_by',
        'reviewed_at', 'review_note', 'generated_at',
    ];

    protected function casts(): array
    {
        return [
            'scope' => 'array',
            'input_snapshot' => 'array',
            'output' => 'array',
            'validation_issues' => 'array',
            'reviewed_at' => 'datetime',
            'generated_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** A run a reviewer must still decide on. */
    public function awaitingReview(): bool
    {
        return in_array($this->review_status, ['pending', 'flagged'], true);
    }
}
