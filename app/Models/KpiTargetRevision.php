<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a target said before it was last changed.
 *
 * The revision is written in the same transaction as the target save, so the history cannot drift
 * from the current value. It records the period as well, because a period edited in place would
 * otherwise leave the earlier agreement attached to the wrong dates.
 */
class KpiTargetRevision extends Model
{
    protected $fillable = [
        'kpi_target_id', 'organization_id', 'metric', 'product_name', 'period_start', 'period_end',
        'previous_target', 'target', 'unit', 'direction', 'changed_by', 'changed_at',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date:Y-m-d',
            'period_end' => 'date:Y-m-d',
            'previous_target' => 'decimal:6',
            'target' => 'decimal:6',
            'changed_at' => 'datetime',
        ];
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(KpiTarget::class, 'kpi_target_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
