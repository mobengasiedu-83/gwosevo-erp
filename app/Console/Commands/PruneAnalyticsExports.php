<?php

namespace App\Console\Commands;

use App\Models\GoogleAnalyticsReportExport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Remove export files whose download window has closed (task 2.06).
 *
 * The row stays so the export history still explains what was produced and when it was removed, but
 * the file itself is deleted: an analytics export is a copy of the organization's figures and should
 * not outlive the seven days it is offered for.
 */
class PruneAnalyticsExports extends Command
{
    protected $signature = 'analytics:prune-exports';

    protected $description = 'Delete Google Analytics export files whose download window has expired';

    public function handle(): int
    {
        if (! Schema::hasTable('google_analytics_report_exports')) {
            $this->warn('Google Analytics automation tables are not installed.');

            return self::SUCCESS;
        }

        $removed = 0;

        $expired = GoogleAnalyticsReportExport::query()
            ->whereNotNull('storage_path')
            ->whereNotIn('status', ['expired'])
            ->where(fn ($query) => $query->where(fn ($inner) => $inner->whereNotNull('expires_at')->where('expires_at', '<=', now()))
                ->orWhere(fn ($inner) => $inner->where('status', 'completed')->whereNull('expires_at')))
            ->orderBy('id')
            ->get();

        foreach ($expired as $export) {
            $path = $export->storage_path;
            if ($path !== null && Storage::disk('local')->exists($path)) {
                Storage::disk('local')->delete($path);
            }

            $export->forceFill([
                'status' => 'expired',
                'storage_path' => null,
                'error_message' => 'Removed after the seven-day download window.',
            ])->save();
            $removed++;
        }

        $this->info('Removed '.$removed.' expired Google Analytics export file(s).');

        return self::SUCCESS;
    }
}
