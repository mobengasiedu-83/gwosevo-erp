<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The credit one model gave one deal.
 *
 * A row is a single credit: one deal, one model version and one basis. The unique key on those three
 * columns is what stops a re-run from paying the same deal twice, so a refund or a model change
 * replaces the row instead of adding a second one. A null touch is the documented unknown bucket and
 * is always reported separately rather than being mixed into a channel's total.
 */
class AttributionResult extends Model
{
    /** The revenue basis a credit can be priced on. Finance owns both amounts. */
    public const BASES = ['booked', 'collected'];

    protected $fillable = [
        'organization_id', 'opportunity_id', 'model_version', 'marketing_touch_id', 'credit',
        'revenue', 'currency', 'basis', 'computed_at',
    ];

    protected function casts(): array
    {
        return [
            'credit' => 'decimal:8',
            'revenue' => 'decimal:6',
            'computed_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function marketingTouch(): BelongsTo
    {
        return $this->belongsTo(MarketingTouch::class, 'marketing_touch_id');
    }

    public function scopeForOrganization(Builder $query, int $organizationId): Builder
    {
        return $query->where('organization_id', $organizationId);
    }

    /** The unknown bucket, reported separately from every channel. */
    public function isUnknown(): bool
    {
        return $this->marketing_touch_id === null;
    }

    public function modelLabel(): string
    {
        $models = (array) config('erp.attribution.models', []);

        return (string) ($models[$this->model_version]['label'] ?? $this->model_version);
    }
}
