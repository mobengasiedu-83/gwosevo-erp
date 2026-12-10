<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One briefing occurrence for one recipient.
 *
 * The occurrence key is the period the briefing covers (for example "weekly:2026-12-01"), and the
 * unique key on briefing, occurrence and recipient is what makes a repeated run harmless. The status
 * records what actually happened, so a delivery log can distinguish "sent" from "the recipient lost
 * access before it went out".
 */
class ExecutiveBriefingDelivery extends Model
{
    public const STATUSES = ['pending', 'sent', 'failed', 'skipped'];

    protected $fillable = [
        'organization_id', 'executive_briefing_id', 'occurrence_key', 'recipient_id', 'status',
        'sent_at', 'error',
    ];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function briefing(): BelongsTo
    {
        return $this->belongsTo(ExecutiveBriefing::class, 'executive_briefing_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }
}
