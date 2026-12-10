<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One stored advertising figure for one account, grain, entity and day.
 *
 * The provider's own numbers are kept as reported: impressions, clicks, the native currency amount and
 * the conversion action type. The converted amount is an extra column that stays empty when no
 * approved exchange rate exists, so a missing rate can never look like a zero. A figure is never
 * derived by adding another grain to it.
 */
class AdDailyFact extends Model
{
    protected $fillable = [
        'organization_id',
        'ad_account_id',
        'provider',
        'level',
        'external_id',
        'entity_name',
        'parent_external_id',
        'fact_date',
        'currency',
        'timezone',
        'attribution_window',
        'impressions',
        'clicks',
        'cost_micros',
        'spend',
        'reported_conversions',
        'conversion_value',
        'action_type',
        'converted_spend',
        'converted_value',
        'fx_rate',
        'fx_date',
        'fx_source',
        'captured_at',
    ];

    protected function casts(): array
    {
        return [
            'fact_date' => 'date:Y-m-d',
            'fx_date' => 'date:Y-m-d',
            'impressions' => 'integer',
            'clicks' => 'integer',
            'cost_micros' => 'integer',
            'spend' => 'decimal:6',
            'reported_conversions' => 'decimal:4',
            'conversion_value' => 'decimal:6',
            'converted_spend' => 'decimal:6',
            'converted_value' => 'decimal:6',
            'fx_rate' => 'decimal:10',
            'captured_at' => 'datetime',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(AdAccount::class, 'ad_account_id');
    }
}
