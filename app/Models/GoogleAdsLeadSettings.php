<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoogleAdsLeadSettings extends Model
{
    protected $fillable = [
        'organization_id',
        'is_active',
        'name',
        'webhook_id',
        'webhook_key',
        'created_by',
        'updated_by',
    ];

    protected $hidden = ['webhook_key'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'webhook_key' => 'encrypted'];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
