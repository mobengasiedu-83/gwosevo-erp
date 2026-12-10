<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One immutable lifecycle event used by attribution.
 *
 * The provider or CRM event identity is kept beside the time it happened, so a replayed webhook, a
 * retried conversion or a re-import writes nothing new. Rows are never updated: a later state is a new
 * event with its own identity, which is what lets a report explain how a deal reached won or lost.
 */
class AttributionEvent extends Model
{
    /** The lifecycle events the CRM and Finance publish to attribution. */
    public const EVENT_TYPES = [
        'lead.created',
        'lead.qualified',
        'lead.converted',
        'opportunity.created',
        'opportunity.won',
        'opportunity.lost',
    ];

    protected $fillable = [
        'organization_id', 'lead_id', 'opportunity_id', 'event_type', 'source_event_id',
        'occurred_at', 'payload',
    ];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'payload' => 'array'];
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function scopeForOrganization(Builder $query, int $organizationId): Builder
    {
        return $query->where('organization_id', $organizationId);
    }
}
