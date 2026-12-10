<?php

namespace App\Domain\Integrations;

use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleSearchConsoleFact;
use App\Models\GoogleSearchConsoleSite;
use App\Models\GoogleSearchConsoleSitemap;
use App\Models\GoogleSearchConsoleSnapshot;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Store read-only Search Console snapshots and row level facts for an organization's properties.
 *
 * Each run reads the settled window once and keeps the totals, the daily series, the top queries and
 * pages for the overview screen, plus one stored figure per dimension grain (date, query, page,
 * device and country) for the reported window and the window before it. Storing the provider's own
 * aggregate totals means the screen never has to re-add figures that Search Console may have withheld
 * for privacy.
 *
 * A run is idempotent: the grain rows for exactly these two windows are replaced inside one
 * transaction, so replaying a day overwrites its own rows and a failed read leaves the previous
 * figures untouched.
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
            $report = $this->reporter->report(
                $settings,
                $site,
                max(2, (int) config('erp.search_console.facts_days', 28)),
                $site->search_type
            );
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

        $snapshot = DB::transaction(function () use ($site, $report) {
            $snapshot = $this->storeSnapshot($site, $report);
            $this->storeFacts($site, $report);
            $site->forceFill([
                'last_checked_at' => now(),
                'last_synced_at' => now(),
                'last_error' => null,
            ])->save();

            return $snapshot;
        });

        // A sitemap read is reporting, not a prerequisite: its failure must not discard good figures.
        try {
            $this->refreshSitemaps($settings, $site);
        } catch (Throwable $exception) {
            Log::channel('integrations')->warning('Google Search Console sitemap listing failed.', [
                'organization_id' => (int) $site->organization_id,
                'site_url' => (string) $site->site_url,
                'error' => $exception->getMessage(),
            ]);
        }

        Log::channel('integrations')->info('Google Search Console snapshot stored.', [
            'organization_id' => (int) $site->organization_id,
            'site_url' => (string) $site->site_url,
            'period_end' => $report['period']['end'],
            'search_type' => $report['search_type'] ?? 'web',
            'clicks' => $report['totals']['clicks'],
            'impressions' => $report['totals']['impressions'],
        ]);

        return $snapshot;
    }

    /**
     * Replace the stored sitemap list for one property with what Search Console currently reports.
     *
     * @return int the number of sitemaps stored
     */
    public function refreshSitemaps(GoogleAnalyticsAppSettings $settings, GoogleSearchConsoleSite $site): int
    {
        if (blank($site->refresh_token)) {
            throw new RuntimeException('Connect a Google account before loading Search Console sitemaps.');
        }

        $sitemaps = $this->reporter->sitemaps($settings, $site);

        DB::transaction(function () use ($site, $sitemaps) {
            GoogleSearchConsoleSitemap::query()
                ->where('google_search_console_site_id', (int) $site->id)
                ->delete();

            foreach ($sitemaps as $sitemap) {
                GoogleSearchConsoleSitemap::query()->create([
                    'organization_id' => (int) $site->organization_id,
                    'google_search_console_site_id' => (int) $site->id,
                    'path' => $sitemap['path'],
                    'type' => $sitemap['type'],
                    'last_submitted' => $sitemap['last_submitted'],
                    'last_downloaded' => $sitemap['last_downloaded'],
                    'is_pending' => $sitemap['is_pending'],
                    'is_sitemap_index' => $sitemap['is_sitemap_index'],
                    'errors' => $sitemap['errors'],
                    'warnings' => $sitemap['warnings'],
                    'contents' => $sitemap['contents'],
                    'captured_at' => now(),
                ]);
            }

            $site->forceFill(['sitemaps_checked_at' => now()])->save();
        });

        return count($sitemaps);
    }

    /** @param array<string, mixed> $report */
    private function storeSnapshot(GoogleSearchConsoleSite $site, array $report): GoogleSearchConsoleSnapshot
    {
        return GoogleSearchConsoleSnapshot::query()->updateOrCreate(
            [
                'google_search_console_site_id' => (int) $site->id,
                'period_end' => $report['period']['end'],
            ],
            [
                'organization_id' => (int) $site->organization_id,
                'period_start' => $report['period']['start'],
                'search_type' => $report['search_type'] ?? 'web',
                'captured_at' => now(),
                'totals' => $report['totals'],
                'previous_totals' => $report['previous_totals'],
                'daily' => $report['daily'],
                'queries' => $report['queries'],
                'pages' => $report['pages'],
                'coverage' => $report['coverage'] ?? null,
                'incomplete' => $report['incomplete'] ?? null,
            ]
        );
    }

    /**
     * Write one row per grain for the reported window and the window before it.
     *
     * The rows for exactly these two windows are removed first, inside the caller's transaction, so a
     * replay stores the same rows again and a property that stops reporting keeps its older windows.
     *
     * @param  array<string, mixed>  $report
     */
    private function storeFacts(GoogleSearchConsoleSite $site, array $report): void
    {
        $searchType = (string) ($report['search_type'] ?? 'web');
        $grains = is_array($report['grains'] ?? null) ? $report['grains'] : [];
        $windows = [
            [(string) $report['period']['start'], (string) $report['period']['end']],
            [(string) $report['period']['previous_start'], (string) $report['period']['previous_end']],
        ];

        GoogleSearchConsoleFact::query()
            ->where('google_search_console_site_id', (int) $site->id)
            ->where('search_type', $searchType)
            ->where(function ($query) use ($windows) {
                foreach ($windows as [$start, $end]) {
                    $query->orWhere(fn ($inner) => $inner->whereDate('period_start', $start)->whereDate('period_end', $end));
                }
            })
            ->delete();

        $capturedAt = now();
        $rows = [];
        foreach ($grains as $dimension => $grain) {
            foreach (['current', 'previous'] as $side) {
                $period = $side === 'current' ? $windows[0] : $windows[1];
                foreach ((array) ($grain[$side] ?? []) as $row) {
                    $value = trim((string) ($row['key'] ?? ''));
                    if ($value === '') {
                        continue;
                    }
                    $rows[] = [
                        'organization_id' => (int) $site->organization_id,
                        'google_search_console_site_id' => (int) $site->id,
                        'dimension' => (string) $dimension,
                        'search_type' => $searchType,
                        'value_hash' => sha1($dimension.'|'.$value),
                        'dimension_value' => mb_substr($value, 0, 255),
                        'period_start' => $period[0],
                        'period_end' => $period[1],
                        'clicks' => (int) ($row['clicks'] ?? 0),
                        'impressions' => (int) ($row['impressions'] ?? 0),
                        'ctr' => round((float) ($row['ctr'] ?? 0), 2),
                        'position' => round((float) ($row['position'] ?? 0), 1),
                        'captured_at' => $capturedAt,
                        'created_at' => $capturedAt,
                        'updated_at' => $capturedAt,
                    ];
                }
            }
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            GoogleSearchConsoleFact::query()->insert($chunk);
        }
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
