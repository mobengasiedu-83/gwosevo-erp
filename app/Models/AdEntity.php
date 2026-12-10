<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One campaign, ad group/ad set or ad the provider reported for an account.
 *
 * The row exists so a screen can name a grain without re-reading the provider, and so a campaign that
 * the provider stops returning keeps its stored facts instead of disappearing. The external ID is the
 * provider's own identifier and is unique only within one account and grain.
 */
class AdEntity extends Model
{
    protected $fillable = [
        'organization_id',
        'ad_account_id',
        'provider',
        'level',
        'external_id',
        'parent_external_id',
        'name',
        'status',
        'captured_at',
    ];

    protected function casts(): array
    {
        return [
            'captured_at' => 'datetime',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(AdAccount::class, 'ad_account_id');
    }
}
