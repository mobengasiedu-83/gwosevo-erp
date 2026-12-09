<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FacebookLeadPage extends Model
{
    protected $fillable = [
        'organization_id',
        'is_active',
        'page_id',
        'page_name',
        'access_token',
        'created_by',
        'updated_by',
    ];

    protected $hidden = ['access_token'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'access_token' => 'encrypted'];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
