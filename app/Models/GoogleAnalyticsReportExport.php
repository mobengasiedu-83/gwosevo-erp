<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A queued or finished export file.
 *
 * The row is created when the export is requested, so the requester gets a job reference immediately;
 * the file itself is written by a queue worker into private storage and removed again when the
 * download window closes. `occurrence_key` makes one scheduled delivery happen once.
 */
class GoogleAnalyticsReportExport extends Model
{
    /** How long a finished file may be downloaded, in days. */
    public const RETENTION_DAYS = 7;

    public const FORMATS = ['csv' => 'CSV', 'xlsx' => 'Excel (XLSX)', 'pdf' => 'PDF'];

    protected $fillable = [
        'organization_id',
        'google_analytics_saved_report_id',
        'report',
        'format',
        'filters',
        'status',
        'requested_by',
        'storage_path',
        'size_bytes',
        'rows',
        'occurrence_key',
        'error_message',
        'completed_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'size_bytes' => 'integer',
            'rows' => 'integer',
            'completed_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function savedReport(): BelongsTo
    {
        return $this->belongsTo(GoogleAnalyticsSavedReport::class, 'google_analytics_saved_report_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** Whether the file is still downloadable: finished, not expired, and present on disk. */
    public function downloadable(): bool
    {
        return $this->status === 'completed'
            && $this->storage_path !== null
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    /** The filename a browser saves the export as. */
    public function filename(): string
    {
        $from = (string) ($this->filters['from'] ?? 'period');
        $to = (string) ($this->filters['to'] ?? '');

        return 'ga4-'.$this->report.'-'.$from.($to === '' ? '' : '-to-'.$to).'.'.$this->format;
    }

    /** The MIME type of the stored file, so a browser opens a CSV rather than sniffing it. */
    public function mimeType(): string
    {
        return match ($this->format) {
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'pdf' => 'application/pdf',
            default => 'text/csv; charset=UTF-8',
        };
    }
}
