<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CalendarSyncAppSetting extends Model
{
    protected $fillable = ['provider', 'client_id', 'client_secret'];

    protected $hidden = ['client_secret'];

    protected function casts(): array
    {
        return ['client_secret' => 'encrypted'];
    }
}
