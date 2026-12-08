<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MicrosoftGraphAppSetting extends Model
{
    protected $fillable = ['tenant_id', 'client_id', 'client_secret'];

    protected $hidden = ['client_secret'];

    protected function casts(): array
    {
        return ['client_secret' => 'encrypted'];
    }
}
