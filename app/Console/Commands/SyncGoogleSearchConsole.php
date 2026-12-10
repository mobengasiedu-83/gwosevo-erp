<?php

namespace App\Console\Commands;

use App\Domain\Integrations\GoogleSearchConsoleSyncService;
use App\Jobs\SyncSearchConsoleSiteJob;
use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleSearchConsoleSite;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Store the settled Search performance window for every verified property.
 *
 * Search Console reporting lags by about two days, so a daily run is enough: the window is the 28
 * days ending three days ago, and the provider's own totals never change once that window is settled.
 *
 * `--queue` dispatches one unique job per property instead of reading inline, which is how a large
 * portfolio is spread across workers without one slow property holding up the rest.
 */
class SyncGoogleSearchConsole extends Command
{
    protected $signature = 'analytics:sync-search-console
        {--site= : Sync one Search Console property connection by internal ID}
        {--organization= : Only sync properties of one organization ID}
        {--queue : Dispatch one job per property instead of reading inline}';

    protected $description = 'Store read-only Google Search Console snapshots for verified properties';

    public function handle(GoogleSearchConsoleSyncService $sync): int
    {
        if (! Schema::hasTable('google_search_console_sites') || ! Schema::hasTable('google_search_console_snapshots')) {
            $this->warn('Google Search Console reporting tables are not installed.');

            return self::SUCCESS;
        }

        $settings = GoogleAnalyticsAppSettings::query()->find(1);
        if (! $settings || blank($settings->client_id) || blank($settings->client_secret)) {
            $this->warn('The shared Google OAuth application is not configured.');

            return self::SUCCESS;
        }

        $sites = GoogleSearchConsoleSite::query()
            ->whereNotNull('refresh_token')
            ->where('is_active', true)
            ->when($this->option('site'), fn ($query) => $query->whereKey((int) $this->option('site')))
            ->when($this->option('organization'), fn ($query) => $query->where('organization_id', (int) $this->option('organization')))
            ->orderBy('organization_id')
            ->orderBy('site_url')
            ->get();

        if ($sites->isEmpty()) {
            $this->info('No Search Console property is due.');

            return self::SUCCESS;
        }

        if ((bool) $this->option('queue')) {
            foreach ($sites as $site) {
                SyncSearchConsoleSiteJob::dispatch((int) $site->id);
            }
            $this->info("Queued {$sites->count()} Search Console property sync(s).");

            return self::SUCCESS;
        }

        $stored = 0;
        $failed = 0;
        foreach ($sites as $site) {
            try {
                $sync->syncSite($settings, $site);
                $stored++;
            } catch (\Throwable $exception) {
                $failed++;
                $this->error('Property '.$site->site_url.': '.$exception->getMessage());
            }
        }

        $this->info("Stored {$stored} Search Console snapshot(s); {$failed} failed.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
