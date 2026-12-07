<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GoogleAnalyticsAppSettings extends Model
{
    protected $table = 'google_analytics_app_settings';

    protected $fillable = ['id', 'client_id', 'client_secret'];

    protected $hidden = ['client_secret'];

    protected function casts(): array
    {
        return ['client_secret' => 'encrypted'];
    }
}
