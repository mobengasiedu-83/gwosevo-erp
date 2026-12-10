<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One configurable executive alert.
 *
 * A rule compares a complete window with the complete window of the same length before it, because a
 * partial day would make every morning look like a decline. The minimum volume keeps a quiet metric
 * from triggering on a large relative move, the cooldown stops the same problem being mailed twice in
 * an afternoon, and the rule's assigned team is repeated on the event so it can be routed.
 */
class AlertRule extends Model
{
    public const DIRECTIONS = ['drop', 'increase'];

    protected $fillable = [
        'organization_id', 'name', 'product_name', 'metric', 'direction', 'threshold',
        'min_volume', 'window_days', 'cooldown_minutes', 'team', 'recipient_user_ids',
        'is_enabled', 'last_evaluated_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'threshold' => 'decimal:6',
            'min_volume' => 'integer',
            'window_days' => 'integer',
            'cooldown_minutes' => 'integer',
            'recipient_user_ids' => 'array',
            'is_enabled' => 'boolean',
            'last_evaluated_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(AlertEvent::class)->orderByDesc('triggered_at');
    }
}
