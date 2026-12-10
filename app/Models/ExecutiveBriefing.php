<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A scheduled executive briefing: weekly on a chosen weekday, or monthly on a chosen day.
 *
 * The schedule stores recipient user ids rather than addresses. The people who may receive it are
 * resolved again when the briefing is sent, so a deactivated account, a removed organization
 * membership, a withdrawn permission or a recorded opt-out stops the mail. Each occurrence is keyed
 * by its period, so a repeated scheduler run produces one delivery per recipient, not two.
 */
class ExecutiveBriefing extends Model
{
    public const CADENCES = ['weekly', 'monthly'];

    protected $fillable = [
        'organization_id', 'name', 'product_name', 'cadence', 'timezone', 'weekday', 'day_of_month',
        'recipient_user_ids', 'include_insights', 'is_active', 'next_run_at', 'last_sent_at',
        'last_error', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'weekday' => 'integer',
            'day_of_month' => 'integer',
            'recipient_user_ids' => 'array',
            'include_insights' => 'boolean',
            'is_active' => 'boolean',
            'next_run_at' => 'datetime',
            'last_sent_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(ExecutiveBriefingDelivery::class)->orderByDesc('created_at');
    }

    /** The product scope label used on screen; an empty name is the whole organization. */
    public function scopeLabel(): string
    {
        return $this->product_name === '' ? 'Every product' : (string) $this->product_name;
    }
}
