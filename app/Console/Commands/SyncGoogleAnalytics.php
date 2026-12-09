<?php

namespace App\Console\Commands;

use App\Domain\Integrations\GoogleAnalyticsReportingService;
use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleAnalyticsConnection;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SyncGoogleAnalytics extends Command
{
    protected $signature = 'analytics:sync-google
        {--connection= : Load one GA4 property connection by internal ID}
        {--tab= : Load one report menu instead of every dated menu}
        {--force : Load connections marked for on-demand reporting only}';

    protected $description = 'Store read-only Google Analytics 4 report blocks for properties due a scheduled load';

    public function handle(GoogleAnalyticsReportingService $reporting): int
    {
        if (! Schema::hasTable('google_analytics_connections') || ! Schema::hasTable('google_analytics_report_snapshots')) {
            $this->warn('Google Analytics reporting tables are not installed.');

            return self::SUCCESS;
        }

        $settings = GoogleAnalyticsAppSettings::query()->find(1);
        if (! $settings || blank($settings->client_id) || blank($settings->client_secret)) {
            $this->warn('The shared Google OAuth application is not configured.');

            return self::SUCCESS;
        }

        $connections = GoogleAnalyticsConnection::query()
            ->whereNotNull('refresh_token')
            ->where('is_active', true)
            ->when($this->option('connection'), fn ($query) => $query->whereKey((int) $this->option('connection')))
            ->when(! $this->option('force') && ! $this->option('connection'), fn ($query) => $query->whereIn('sync_frequency', ['hourly', 'daily']))
            ->orderBy('organization_id')
            ->orderBy('property_id')
            ->get()
            ->filter(fn (GoogleAnalyticsConnection $connection) => $this->option('force')
                || $this->option('connection')
                || $reporting->isDue($connection));

        if ($connections->isEmpty()) {
            $this->info('No Google Analytics connections are due.');

            return self::SUCCESS;
        }

        // The same settled window the screens default to: the newest complete day and the 28 days
        // before it, so a scheduled load and a hand-loaded report cover the same period.
        $to = CarbonImmutable::now()->subDay()->startOfDay();
        $from = $to->subDays(27);

        $tabs = $this->tabs($reporting);

        $stored = 0;
        $failed = 0;
        foreach ($connections as $connection) {
            foreach ($tabs as $tab) {
                try {
                    $result = $reporting->load($settings, $connection, $tab, $from, $to);
                    $stored += $result['stored'];
                    foreach ($result['failed'] as $failure) {
                        $this->error($connection->label().' ('.$tab.'): '.$failure);
                    }
                } catch (Throwable $exception) {
                    $failed++;
                    $this->error('Property '.$connection->property_id.' ('.$tab.'): '.$exception->getMessage());
                }
            }
        }

        Log::channel('integrations')->info('Scheduled Google Analytics load finished.', [
            'properties' => $connections->count(),
            'reports' => count($tabs),
            'blocks_stored' => $stored,
            'failed' => $failed,
        ]);

        $this->info("Stored {$stored} Google Analytics report block(s); {$failed} failed.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * The menus a scheduled load refreshes.
     *
     * Only the dated reports are stored: product comparison is assembled from the overview figures
     * already stored, and realtime is read live and never persisted.
     *
     * @return list<string>
     */
    private function tabs(GoogleAnalyticsReportingService $reporting): array
    {
        $requested = $this->option('tab');
        if (filled($requested)) {
            $tab = $reporting->tab((string) $requested);

            return in_array($tab, ['comparison', 'realtime'], true) ? [] : [$tab];
        }

        return array_values(array_diff(array_keys(GoogleAnalyticsReportingService::TABS), ['comparison', 'realtime']));
    }
}
