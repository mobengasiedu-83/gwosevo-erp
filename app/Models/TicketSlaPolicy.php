<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TicketSlaPolicy extends Model
{
    protected $fillable = ['organization_id', 'priority', 'response_minutes', 'resolution_minutes', 'escalation_owner_id'];
    public function organization() { return $this->belongsTo(Organization::class); }
    public function escalationOwner() { return $this->belongsTo(User::class, 'escalation_owner_id'); }
    /** Order policies critical → low without relying on the MySQL-only FIELD() function. */
    public function scopeOrderedByPriority($query) { return $query->orderByRaw("CASE priority WHEN 'critical' THEN 1 WHEN 'high' THEN 2 WHEN 'normal' THEN 3 WHEN 'low' THEN 4 ELSE 5 END"); }
}
