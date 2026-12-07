<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FacebookLeadSettings extends Model
{
    public $incrementing = false;

    protected $fillable = [
        'id',
        'app_id',
        'app_secret',
        'webhook_verify_token',
        'graph_api_version',
        'updated_by',
    ];

    protected $hidden = ['app_secret', 'webhook_verify_token'];

    protected function casts(): array
    {
        return [
            'app_secret' => 'encrypted',
            'webhook_verify_token' => 'encrypted',
        ];
    }
}
