<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One read-only marketing platform connection (SEO, web performance or advertising).
 *
 * Credentials are stored as an encrypted array because each platform needs a different combination
 * of keys, tokens or secrets. They are never rendered; the connector list only shows whether the
 * provider accepted them during the last access check.
 */
class MarketingPlatformConnection extends Model
{
    protected $fillable = [
        'organization_id',
        'provider',
        'account_identifier',
        'label',
        'credentials',
        'is_active',
        'connected_at',
        'last_checked_at',
        'last_error',
        'last_summary',
    ];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array',
            'is_active' => 'boolean',
            'connected_at' => 'datetime',
            'last_checked_at' => 'datetime',
            'last_summary' => 'array',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
