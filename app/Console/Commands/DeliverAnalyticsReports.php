<?php

namespace App\Console\Commands;

use App\Jobs\DeliverReportJob;
use App\Models\GoogleAnalyticsReportSchedule;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Turn every due delivery schedule into its next occurrence (task 2.07).
 *
 * Only the queueing happens here; the export and the mail are separate jobs, and the occurrence key on
 * the export row makes a repeated or overlapping scan harmless.
 */
class DeliverAnalyticsReports extends Command
{
    protected $signature = 'analytics:deliver-reports';

    protected $description = 'Queue the Google Analytics scheduled reports that are due';

    public function handle(): int
    {
        if (! Schema::hasTable('google_analytics_report_schedules')) {
            $this->warn('Google Analytics automation tables are not installed.');

            return self::SUCCESS;
        }

        $due = GoogleAnalyticsReportSchedule::query()
            ->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('next_run_at')->orWhere('next_run_at', '<=', now()))
            ->orderBy('id')
            ->get();

        foreach ($due as $schedule) {
            DeliverReportJob::dispatch((int) $schedule->id);
        }

        $this->info('Queued '.$due->count().' scheduled Google Analytics report(s).');

        return self::SUCCESS;
    }
}
