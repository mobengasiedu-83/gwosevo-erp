<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A saved report definition: which approved menu, product, platform, channel and period to read.
 *
 * Only the fields the module already reports on may be stored, so a saved report cannot become a way
 * to ask Google for a dimension nobody approved. Saving the same name again keeps its history: the
 * definition is frozen in `definition` and the version counter increments, so an export can always say
 * which definition it was built from.
 */
class GoogleAnalyticsSavedReport extends Model
{
    protected $fillable = [
        'organization_id',
        'name',
        'report',
        'platform',
        'channel',
        'google_analytics_connection_id',
        'period_kind',
        'period_start',
        'period_end',
        'version',
        'definition',
        'is_shared',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'period_start' => 'date',
            'period_end' => 'date',
            'version' => 'integer',
            'definition' => 'array',
            'is_shared' => 'boolean',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(GoogleAnalyticsConnection::class, 'google_analytics_connection_id');
    }

    public function exports(): HasMany
    {
        return $this->hasMany(GoogleAnalyticsReportExport::class, 'google_analytics_saved_report_id');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(GoogleAnalyticsReportSchedule::class, 'google_analytics_saved_report_id');
    }
}
