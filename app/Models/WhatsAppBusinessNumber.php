<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsAppBusinessNumber extends Model
{
    protected $table = 'whatsapp_business_numbers';

    protected $fillable = [
        'organization_id',
        'business_account_id',
        'phone_number_id',
        'display_phone_number',
        'created_by',
        'updated_by',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
