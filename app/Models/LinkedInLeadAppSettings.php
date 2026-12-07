<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LinkedInLeadAppSettings extends Model
{
    protected $table = 'linkedin_lead_app_settings';

    protected $fillable = ['id', 'app_secret', 'updated_by'];

    protected $hidden = ['app_secret'];

    protected function casts(): array
    {
        return ['app_secret' => 'encrypted'];
    }
}
