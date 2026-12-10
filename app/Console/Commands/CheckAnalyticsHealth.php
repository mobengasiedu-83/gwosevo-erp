<?php

namespace App\Console\Commands;

use App\Domain\Integrations\AnalyticsSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Record the health of every mapped property (task 2.08).
 *
 * The check is local on purpose: it reads the last successful run, the newest attempt, the token state
 * and the stored coverage, so running it every fifteen minutes never spends the property's provider
 * quota. A stale or failing property is alerted once an hour and shown on the sync health table.
 */
class CheckAnalyticsHealth extends Command
{
    protected $signature = 'analytics:check-health';

    protected $description = 'Record and report the health of the mapped Google Analytics properties';

    public function handle(AnalyticsSyncService $sync): int
    {
        if (! Schema::hasTable('google_analytics_sync_runs')) {
            $this->warn('Google Analytics automation tables are not installed.');

            return self::SUCCESS;
        }

        $counts = $sync->checkHealth();

        $this->info('Checked '.$counts['checked'].' Google Analytics propert'.($counts['checked'] === 1 ? 'y' : 'ies')
            .': '.$counts['ok'].' ok, '.$counts['idle'].' on demand, '.$counts['stale'].' stale, '
            .$counts['failing'].' failing, '.$counts['paused'].' paused.');

        if ($counts['stale'] > 0 || $counts['failing'] > 0) {
            $this->warn('Review the sync health table: a stale or failing property keeps its last good figures but is not current.');
        }

        return self::SUCCESS;
    }
}
