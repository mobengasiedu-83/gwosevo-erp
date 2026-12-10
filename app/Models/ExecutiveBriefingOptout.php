<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A person who asked not to receive executive briefings in one organization.
 *
 * Opting out is organization-scoped and does not remove any permission: the person keeps reading the
 * executive view whenever they choose, they simply stop receiving the scheduled mail.
 */
class ExecutiveBriefingOptout extends Model
{
    protected $fillable = ['organization_id', 'user_id'];
}
