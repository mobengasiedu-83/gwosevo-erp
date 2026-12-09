<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LinkedInLeadSettings extends Model
{
    protected $table = 'linkedin_lead_settings';

    protected $fillable = [
        'organization_id',
        'is_active',
        'access_token',
        'owner_urn',
        'webhook_id',
        'webhook_key',
        'subscription_id',
        'created_by',
        'updated_by',
    ];

    protected $hidden = ['access_token', 'webhook_key'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'access_token' => 'encrypted',
            'webhook_key' => 'encrypted',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
