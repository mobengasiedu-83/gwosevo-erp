<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SnapchatLeadSettings extends Model
{
    protected $fillable = [
        'organization_id',
        'is_active',
        'access_token',
        'ad_account_id',
        'form_id',
        'form_name',
        'webhook_id',
        'integration_id',
        'webhook_secret',
        'created_by',
        'updated_by',
    ];

    protected $hidden = ['access_token', 'webhook_secret'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'access_token' => 'encrypted',
            'webhook_secret' => 'encrypted',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
