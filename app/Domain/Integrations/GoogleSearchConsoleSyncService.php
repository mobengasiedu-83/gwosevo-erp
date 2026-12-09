<?php

namespace App\Domain\Integrations;

use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleSearchConsoleSite;
use App\Models\GoogleSearchConsoleSnapshot;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Store read-only Search Console snapshots for an organization's verified properties.
 *
 * Each run reads the settled window once and keeps the totals, the daily series, the top queries and
 * the top pages. Storing the provider's own aggregate totals means the screen never has to re-add
 * figures that Search Console may have withheld for privacy.
 */
class GoogleSearchConsoleSyncService
{
    public function __construct(private GoogleSearchConsoleReporter $reporter) {}

    /**
     * @return array{synced: int, skipped: int, failed: list<array{site: string, message: string}>}
     */
    public function syncOrganization(int $organizationId, ?int $siteId = null): array
    {
        $settings = $this->settings();
        $sites = GoogleSearchConsoleSite::query()
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->when($siteId, fn ($query) => $query->whereKey($siteId))
            ->orderBy('site_url')
            ->get();

        $result = ['synced' => 0, 'skipped' => 0, 'failed' => []];
        foreach ($sites as $site) {
            if (blank($site->refresh_token)) {
                $result['skipped']++;

                continue;
            }

            try {
                $this->syncSite($settings, $site);
                $result['synced']++;
            } catch (Throwable $exception) {
                $result['failed'][] = [
                    'site' => (string) $site->site_url,
                    'message' => $exception->getMessage() ?: 'The provider did not return a usable report.',
                ];
            }
        }

        return $result;
    }

    public function syncSite(GoogleAnalyticsAppSettings $settings, GoogleSearchConsoleSite $site): GoogleSearchConsoleSnapshot
    {
        if (! $site->is_active) {
            throw new RuntimeException('This Google Search Console property connection is disabled in Integration & API Management.');
        }
        if (blank($site->refresh_token)) {
            throw new RuntimeException('Connect a Google account before loading Search Console figures.');
        }

        try {
            $report = $this->reporter->report($settings, $site);
        } catch (Throwable $exception) {
            $site->forceFill([
                'last_checked_at' => now(),
                'last_error' => mb_substr($exception->getMessage() ?: 'Search performance read failed.', 0, 255),
            ])->save();
            Log::channel('integrations')->warning('Google Search Console snapshot failed.', [
                'organization_id' => (int) $site->organization_id,
                'site_url' => (string) $site->site_url,
                'error' => $exception->getMessage(),
            ]);

            throw $exception;
        }

        $snapshot = GoogleSearchConsoleSnapshot::query()->updateOrCreate(
            [
                'google_search_console_site_id' => (int) $site->id,
                'period_end' => $report['period']['end'],
            ],
            [
                'organization_id' => (int) $site->organization_id,
                'period_start' => $report['period']['start'],
                'captured_at' => now(),
                'totals' => $report['totals'],
                'previous_totals' => $report['previous_totals'],
                'daily' => $report['daily'],
                'queries' => $report['queries'],
                'pages' => $report['pages'],
            ]
        );

        $site->forceFill(['last_checked_at' => now(), 'last_error' => null])->save();

        Log::channel('integrations')->info('Google Search Console snapshot stored.', [
            'organization_id' => (int) $site->organization_id,
            'site_url' => (string) $site->site_url,
            'period_end' => $report['period']['end'],
            'clicks' => $report['totals']['clicks'],
            'impressions' => $report['totals']['impressions'],
        ]);

        return $snapshot;
    }

    private function settings(): GoogleAnalyticsAppSettings
    {
        $settings = GoogleAnalyticsAppSettings::query()->find(1);
        if (! $settings || blank($settings->client_id) || blank($settings->client_secret)) {
            throw new RuntimeException('The shared Google OAuth application is not configured in Integration & API Management.');
        }

        return $settings;
    }
}
