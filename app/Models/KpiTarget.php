<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The agreed value of one executive metric for one product and period.
 *
 * A target is not edited into silence: each save is written to kpi_target_revisions, so a revised
 * number can always be compared with the one it replaced. The unique grain keeps one current target
 * per organization, product, metric and period, which is what stops two rows competing on the board.
 * "up" means a higher value is better; "down" is used for a metric such as cost per lead, where a
 * lower number is the improvement.
 */
class KpiTarget extends Model
{
    public const DIRECTIONS = ['up', 'down'];

    public const UNITS = ['count', 'currency', 'ratio', 'hours'];

    protected $fillable = [
        'organization_id', 'product_name', 'metric', 'period_start', 'period_end', 'target',
        'unit', 'direction', 'owner_id', 'created_by',
    ];

    protected function casts(): array
    {
        return ['period_start' => 'date:Y-m-d', 'period_end' => 'date:Y-m-d', 'target' => 'decimal:6'];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(KpiTargetRevision::class)->orderByDesc('changed_at');
    }

    /** The product scope label used on screen; an empty name is the whole organization. */
    public function scopeLabel(): string
    {
        return $this->product_name === '' ? 'Every product' : (string) $this->product_name;
    }
}
