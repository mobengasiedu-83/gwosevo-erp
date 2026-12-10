<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One finance-approved exchange rate for a currency pair on a day.
 *
 * A rate is stored with its date, value and source rather than read live, so a consolidated amount can
 * be explained later even after the market moved. A pair that has no approved rate leaves the
 * converted amount empty; the ERP never invents a fallback rate.
 */
class AdFxRate extends Model
{
    protected $fillable = [
        'organization_id',
        'base_currency',
        'quote_currency',
        'rate_date',
        'rate',
        'source',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'rate_date' => 'date:Y-m-d',
            'rate' => 'decimal:10',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
