<?php

namespace App\Console\Commands;

use App\Domain\Integrations\GoogleAnalyticsSyncService;
use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleAnalyticsConnection;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class SyncGoogleAnalytics extends Command
{
    protected $signature = 'analytics:sync-google
        {--connection= : Sync one GA4 property connection by internal ID}
        {--force : Sync connections marked for on-demand reporting only}';

    protected $description = 'Store read-only Google Analytics 4 snapshots for properties due an automated sync';

    public function handle(GoogleAnalyticsSyncService $sync): int
    {
        if (! Schema::hasTable('google_analytics_connections') || ! Schema::hasTable('google_analytics_snapshots')) {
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
            ->filter(fn (GoogleAnalyticsConnection $connection) => $this->option('force') || $this->option('connection') || $sync->isDue($connection));

        if ($connections->isEmpty()) {
            $this->info('No Google Analytics connections are due.');

            return self::SUCCESS;
        }

        $stored = 0;
        $failed = 0;
        foreach ($connections as $connection) {
            try {
                $sync->syncConnection($settings, $connection);
                $stored++;
            } catch (\Throwable $exception) {
                $failed++;
                $this->error('Property '.$connection->property_id.': '.$exception->getMessage());
            }
        }

        $this->info("Stored {$stored} Google Analytics snapshot(s); {$failed} failed.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
