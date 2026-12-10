<?php

namespace App\Console\Commands;

use App\Domain\Integrations\AnalyticsSyncService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Queue the Google Analytics chunks one mode covers (task 2.01).
 *
 * The scheduler runs this hourly and nightly; an operator can also run it for one property, or with an
 * explicit window, when the screen has no queued reads. Nothing is read in this process: each chunk
 * becomes a queued job, so a slow provider cannot hold the scheduler.
 */
class DispatchAnalyticsSync extends Command
{
    protected $signature = 'analytics:dispatch
        {--mode=hourly : hourly, nightly, backfill or manual}
        {--connection= : One property connection by internal ID}
        {--from= : First day of an explicit window (YYYY-MM-DD)}
        {--to= : Last day of an explicit window (YYYY-MM-DD)}';

    protected $description = 'Queue the Google Analytics property chunks due for one sync mode';

    public function handle(AnalyticsSyncService $sync): int
    {
        if (! Schema::hasTable('google_analytics_sync_runs')) {
            $this->warn('Google Analytics automation tables are not installed.');

            return self::SUCCESS;
        }

        $mode = (string) $this->option('mode');
        if (! in_array($mode, AnalyticsSyncService::MODES, true)) {
            $this->error('Choose one mode: '.implode(', ', AnalyticsSyncService::MODES).'.');

            return self::FAILURE;
        }

        try {
            $from = $this->day($this->option('from'));
            $to = $this->day($this->option('to'));
        } catch (Throwable) {
            $this->error('Use YYYY-MM-DD for --from and --to.');

            return self::FAILURE;
        }

        $connectionId = filled($this->option('connection')) ? (int) $this->option('connection') : null;

        $result = $sync->dispatch($mode, null, $connectionId, $from, $to);

        foreach (array_unique($result['messages']) as $message) {
            $this->line($message);
        }

        $this->info('Queued '.$result['dispatched'].' property read(s) for '.$mode.'; '.$result['skipped'].' skipped.');

        return self::SUCCESS;
    }

    private function day(mixed $value): ?CarbonImmutable
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw new \InvalidArgumentException('Invalid day');
        }

        return CarbonImmutable::createFromFormat('Y-m-d', $value)->startOfDay();
    }
}
