<?php

namespace App\Jobs;

use App\Models\GoogleAnalyticsReportExport;
use App\Models\GoogleAnalyticsReportSchedule;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Turn one due schedule into one delivery occurrence (tasks 2.06 and 2.07).
 *
 * The occurrence key is the schedule plus the run time it is serving. It is unique in the export
 * table, so two workers, a retried job or an overlapping scheduler run can only ever produce one
 * export — and therefore one mail — for the same occurrence.
 */
class DeliverReportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(public int $scheduleId) {}

    public function handle(): void
    {
        $schedule = GoogleAnalyticsReportSchedule::query()->find($this->scheduleId);
        if ($schedule === null || ! $schedule->is_active) {
            return;
        }

        // Still waiting for its turn: the scheduler scans more often than the schedule runs.
        if ($schedule->next_run_at !== null && $schedule->next_run_at->isFuture()) {
            return;
        }

        $occurrence = 'ga4-'.$schedule->id.'-'.
            str_replace([' ', ':'], ['T', ''], ($schedule->next_run_at ?? now())->toDateTimeString());

        $filters = (array) ($schedule->filters ?? []);
        [$from, $to] = GoogleAnalyticsReportSchedule::windowFor($filters);
        $filters['from'] = $from;
        $filters['to'] = $to;

        try {
            $export = GoogleAnalyticsReportExport::query()->firstOrCreate(
                ['occurrence_key' => $occurrence],
                [
                    'organization_id' => (int) $schedule->organization_id,
                    'google_analytics_saved_report_id' => $schedule->google_analytics_saved_report_id,
                    'report' => $schedule->report,
                    'format' => $schedule->format,
                    'filters' => $filters,
                    'status' => 'queued',
                    'requested_by' => $schedule->created_by,
                ]
            );
        } catch (Throwable) {
            // The same occurrence was inserted by another worker a moment ago.
            Log::channel('integrations')->info('Google Analytics scheduled delivery already handled.', [
                'schedule_id' => (int) $schedule->id,
                'occurrence' => $occurrence,
            ]);

            return;
        }

        if (! $export->wasRecentlyCreated) {
            return;
        }

        $schedule->forceFill(['next_run_at' => $schedule->nextOccurrence(), 'last_error' => null])->save();

        ExportReportJob::dispatch($export->id)
            ->chain([new DeliverAnalyticsExportJob($export->id, (int) $schedule->id)]);
    }

    public function failed(Throwable $exception): void
    {
        GoogleAnalyticsReportSchedule::query()->whereKey($this->scheduleId)->update([
            'last_error' => mb_substr($exception->getMessage() ?: $exception::class, 0, 255),
            'updated_at' => now(),
        ]);
    }
}
