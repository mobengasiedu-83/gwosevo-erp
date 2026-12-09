<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoogleAnalyticsSnapshot extends Model
{
    protected $fillable = [
        'organization_id',
        'google_analytics_connection_id',
        'period_start',
        'period_end',
        'captured_at',
        'totals',
        'previous_totals',
        'channels',
        'trend',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'captured_at' => 'datetime',
            'totals' => 'array',
            'previous_totals' => 'array',
            'channels' => 'array',
            'trend' => 'array',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(GoogleAnalyticsConnection::class, 'google_analytics_connection_id');
    }
}
