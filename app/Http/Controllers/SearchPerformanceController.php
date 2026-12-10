<?php

namespace App\Http\Controllers;

use App\Domain\Administration\Modules;
use App\Domain\Integrations\GoogleSearchConsoleSyncService;
use App\Domain\Integrations\SearchConsoleInspectionService;
use App\Domain\Integrations\SearchConsoleReporting;
use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleSearchConsoleSite;
use App\Models\GoogleSearchConsoleSnapshot;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Search Console and SEO reporting for verified Google Search Console properties.
 *
 * The screen renders what the last load stored, so reading it never contacts Google. The overview
 * shows clicks, impressions, CTR and average position against the previous window of the same length,
 * the daily click trend, the top queries and pages the provider disclosed and the pages or queries
 * whose clicks declined. The other reports read the stored per-grain facts: queries, pages, devices
 * and countries, plus the read-only sitemap list and sampled URL inspections.
 *
 * Every action is authorised on the server: reading needs `seo.view` (or the earlier analytics view
 * permission), loading figures needs `seo.mapping.manage` (or analytics manage) and inspecting a URL
 * needs `seo.inspect`. A property that belongs to another organization is refused, not ignored.
 */
class SearchPerformanceController extends Controller
{
    /** The report tabs the screen can render. */
    public const REPORTS = ['overview', 'queries', 'pages', 'devices', 'countries', 'sitemaps', 'inspection'];

    /** A report tab names a plural menu; the stored grain is singular. */
    private const REPORT_DIMENSIONS = ['queries' => 'query', 'pages' => 'page', 'devices' => 'device', 'countries' => 'country'];

    public function index(
        Request $request,
        SearchConsoleReporting $reporting,
        SearchConsoleInspectionService $inspections
    ) {
        $this->authorizeView($request);
        $org = $this->organisation($request);
        $seoEnabled = (bool) config('erp.features.marketing_search_console_seo', true);

        $report = (string) $request->query('report', 'overview');
        $report = in_array($report, self::REPORTS, true) ? $report : 'overview';
        // The row level reports, sitemaps and inspection are the Phase 3 addition behind the flag.
        abort_if($report !== 'overview' && ! $seoEnabled, 404);

        $sites = GoogleSearchConsoleSite::query()
            ->where('organization_id', $org)
            ->orderBy('site_url')
            ->get();
        $activeSites = $sites->where('is_active', true)->values();
        $selected = $activeSites->first(fn (GoogleSearchConsoleSite $site) => $site->id === (int) $request->query('site'));
        $scoped = $selected ? collect([$selected]) : $activeSites;

        $snapshots = GoogleSearchConsoleSnapshot::query()
            ->where('organization_id', $org)
            ->whereIn('google_search_console_site_id', $scoped->pluck('id'))
            ->orderByDesc('period_end')
            ->orderByDesc('captured_at')
            ->get()
            ->unique('google_search_console_site_id')
            ->keyBy('google_search_console_site_id');

        $history = $selected === null
            ? collect()
            : GoogleSearchConsoleSnapshot::query()
                ->where('organization_id', $org)
                ->where('google_search_console_site_id', $selected->id)
                ->orderByDesc('period_end')
                ->limit(12)
                ->get()
                ->reverse()
                ->values();

        $settings = GoogleAnalyticsAppSettings::query()->find(1);
        $siteIds = $scoped->pluck('id');
        $searchType = (string) ($selected?->search_type ?: 'web');
        $period = $reporting->period($siteIds, $searchType);

        return view('marketing.search-performance', [
            'sites' => $sites,
            'activeSites' => $activeSites,
            'selected' => $selected,
            'snapshots' => $snapshots,
            'history' => $history,
            'summary' => $this->summarise($scoped, $snapshots),
            'configured' => $settings !== null && filled($settings->client_id) && filled($settings->client_secret),
            'canManage' => $this->canAny($request, ['seo.mapping.manage', 'marketing.analytics.manage']),
            'canInspect' => $seoEnabled && $this->canAny($request, ['seo.inspect', 'seo.mapping.manage', 'marketing.analytics.manage']),
            'seoEnabled' => $seoEnabled,
            'report' => $report,
            'reports' => $seoEnabled ? self::REPORTS : ['overview'],
            'searchType' => $searchType,
            'period' => $period,
            'board' => isset(self::REPORT_DIMENSIONS[$report])
                ? $reporting->rows($siteIds, self::REPORT_DIMENSIONS[$report], $searchType, $period, (int) $request->query('per_page', 25), (int) $request->query('page', 1))
                : null,
            'alerts' => $reporting->alerts($siteIds, $searchType, $period),
            'alertMinImpressions' => (int) config('erp.search_console.alert_min_impressions', 100),
            'sitemaps' => $selected ? $selected->sitemaps()->orderByDesc('errors')->orderBy('path')->get() : collect(),
            'inspections' => $selected
                ? $selected->inspections()->with('requester')->orderByDesc('id')->limit(25)->get()
                : collect(),
            'inspectionQuota' => $selected ? $inspections->quota($selected) : null,
        ]);
    }

    /**
     * Load the saved set of figures for one property, or every enabled property.
     */
    public function load(Request $request, GoogleSearchConsoleSyncService $sync)
    {
        $this->guardAny($request, ['seo.mapping.manage', 'marketing.analytics.manage']);
        $org = $this->organisation($request);
        $data = $request->validate(['site' => ['nullable', 'integer']]);

        $siteId = filled($data['site'] ?? null) ? (int) $data['site'] : null;
        if ($siteId !== null) {
            $site = GoogleSearchConsoleSite::query()
                ->where('organization_id', $org)
                ->whereKey($siteId)
                ->first();
            abort_unless($site, 404);
            if (! $site->is_active) {
                return back()->withErrors(['search' => 'This Search Console property connection is disabled. Enable it in Integration & API Management → Connector settings before loading figures.']);
            }
        }

        try {
            $result = $sync->syncOrganization($org, $siteId);
        } catch (Throwable $exception) {
            return back()->withErrors(['search' => $exception->getMessage()]);
        }

        Log::channel('integrations')->info('Search performance snapshot load requested.', [
            'organization_id' => $org,
            'site_id' => $siteId,
            'synced' => $result['synced'],
            'skipped' => $result['skipped'],
            'failed' => count($result['failed']),
            'actor_id' => $request->user()->id,
        ]);

        if ($result['synced'] === 0 && $result['skipped'] === 0 && $result['failed'] === []) {
            return back()->with('warning', 'No enabled Search Console property is registered for this organization. Add one in Integration & API Management → Connector settings first.');
        }

        $message = $result['synced'].' Search Console snapshot(s) stored.';
        if ($result['skipped'] > 0) {
            $message .= ' '.$result['skipped'].' property connection(s) still need a connected Google account.';
        }
        foreach ($result['failed'] as $failure) {
            $message .= ' '.$failure['site'].': '.$failure['message'];
        }

        return back()->with($result['failed'] === [] ? 'success' : 'warning', $message);
    }

    /**
     * Refresh the read-only sitemap list for one property.
     *
     * Nothing is submitted, deleted or pinged: Search Console is asked what it already knows.
     */
    public function refreshSitemaps(Request $request, GoogleSearchConsoleSyncService $sync)
    {
        $this->guardAny($request, ['seo.mapping.manage', 'marketing.analytics.manage']);
        abort_unless((bool) config('erp.features.marketing_search_console_seo', true), 404);
        $org = $this->organisation($request);
        $data = $request->validate(['site' => ['required', 'integer']]);
        $site = GoogleSearchConsoleSite::query()
            ->where('organization_id', $org)
            ->findOrFail((int) $data['site']);
        if (! $site->is_active) {
            return back()->withErrors(['search' => 'This Search Console property connection is disabled. Enable it before refreshing sitemaps.']);
        }

        $settings = GoogleAnalyticsAppSettings::query()->find(1);
        if (! $settings || blank($settings->client_id) || blank($settings->client_secret)) {
            return back()->withErrors(['search' => 'The shared Google OAuth application is not configured in Integration & API Management.']);
        }

        try {
            $count = $sync->refreshSitemaps($settings, $site);
        } catch (Throwable $exception) {
            return back()->withErrors(['search' => $exception->getMessage()]);
        }

        Log::channel('integrations')->info('Search Console sitemaps refreshed.', [
            'organization_id' => $org,
            'site_url' => (string) $site->site_url,
            'sitemaps' => $count,
            'actor_id' => $request->user()->id,
        ]);

        return back()->with('success', $count.' submitted sitemap(s) read from Search Console. Nothing was submitted or changed.');
    }

    /**
     * Queue one sampled URL inspection for a property the URL belongs to.
     *
     * The URL is validated against the property before anything is sent, and the daily allowance is
     * checked before the job is queued. A request that cannot be served is stored as deferred with no
     * verdict instead of inventing one.
     */
    public function inspect(Request $request, SearchConsoleInspectionService $inspections)
    {
        $this->guardAny($request, ['seo.inspect', 'seo.mapping.manage', 'marketing.analytics.manage']);
        abort_unless((bool) config('erp.features.marketing_search_console_seo', true), 404);
        $org = $this->organisation($request);
        $data = $request->validate([
            'site' => ['required', 'integer'],
            'url' => ['required', 'string', 'max:500', 'url:http,https'],
        ]);
        $site = GoogleSearchConsoleSite::query()
            ->where('organization_id', $org)
            ->findOrFail((int) $data['site']);
        if (! $site->is_active) {
            return back()->withErrors(['url' => 'This Search Console property connection is disabled. Enable it before inspecting a URL.']);
        }
        if (! $site->coversUrl((string) $data['url'])) {
            // A URL outside the property is refused before Google is contacted (task 3.05).
            return back()->withErrors(['url' => 'That URL does not belong to '.$site->site_url.'. Choose the property that owns it.']);
        }

        try {
            $inspection = $inspections->queue($site, (string) $data['url'], (int) $request->user()->id);
        } catch (RuntimeException $exception) {
            return back()->withErrors(['url' => $exception->getMessage()]);
        }

        Log::channel('integrations')->info('Search Console URL inspection queued.', [
            'organization_id' => $org,
            'site_url' => (string) $site->site_url,
            'inspection_id' => (int) $inspection->id,
            'status' => (string) $inspection->status,
            'actor_id' => $request->user()->id,
        ]);

        if ($inspection->status === 'deferred') {
            return back()->with('warning', 'The daily URL inspection allowance for this property is used up, so this request is deferred. Nothing was sent to Google and no verdict is shown.');
        }

        return back()->with('success', 'URL inspection queued. The verdict, coverage, canonical and crawl time appear on this tab once the worker answers.');
    }

    /**
     * Combine the stored snapshots for the properties in scope.
     *
     * CTR and average position are re-weighted by impressions instead of averaged, so one busy
     * property does not get flattened out by a quiet one.
     *
     * @param  Collection<int, GoogleSearchConsoleSite>  $scoped
     * @param  Collection<int, GoogleSearchConsoleSnapshot>  $snapshots
     * @return array<string, mixed>
     */
    private function summarise(Collection $scoped, Collection $snapshots): array
    {
        $totals = ['clicks' => 0, 'impressions' => 0, 'ctr' => 0.0, 'position' => 0.0];
        $previous = ['clicks' => 0, 'impressions' => 0, 'ctr' => 0.0, 'position' => 0.0];
        $positionWeight = 0.0;
        $previousPositionWeight = 0.0;
        $rows = [];
        $period = null;
        $reporting = 0;

        foreach ($scoped as $site) {
            $snapshot = $snapshots->get($site->id);
            $current = is_array($snapshot?->totals) ? $snapshot->totals : null;
            $before = is_array($snapshot?->previous_totals) ? $snapshot->previous_totals : null;

            if ($current !== null) {
                $reporting++;
                $totals['clicks'] += (int) ($current['clicks'] ?? 0);
                $totals['impressions'] += (int) ($current['impressions'] ?? 0);
                $positionWeight += (float) ($current['position'] ?? 0) * (int) ($current['impressions'] ?? 0);
                if ($period === null || $snapshot->period_end->greaterThan($period['end'])) {
                    $period = ['start' => $snapshot->period_start, 'end' => $snapshot->period_end];
                }
            }

            if ($before !== null) {
                $previous['clicks'] += (int) ($before['clicks'] ?? 0);
                $previous['impressions'] += (int) ($before['impressions'] ?? 0);
                $previousPositionWeight += (float) ($before['position'] ?? 0) * (int) ($before['impressions'] ?? 0);
            }

            $rows[] = [
                'id' => (int) $site->id,
                'site_url' => (string) $site->site_url,
                'product_name' => filled($site->product_name) ? (string) $site->product_name : null,
                'clicks' => $current === null ? null : (int) ($current['clicks'] ?? 0),
                'impressions' => $current === null ? null : (int) ($current['impressions'] ?? 0),
                'ctr' => $current === null ? null : (float) ($current['ctr'] ?? 0),
                'position' => $current === null ? null : (float) ($current['position'] ?? 0),
                'period_start' => $snapshot?->period_start,
                'period_end' => $snapshot?->period_end,
                'captured_at' => $snapshot?->captured_at,
                'last_checked_at' => $site->last_checked_at,
                'error' => filled($site->last_error) ? (string) $site->last_error : null,
            ];
        }

        foreach ([&$totals, &$previous] as $index => &$set) {
            $set['ctr'] = $set['impressions'] > 0 ? round($set['clicks'] / $set['impressions'] * 100, 2) : 0.0;
            $weight = $index === 0 ? $positionWeight : $previousPositionWeight;
            $set['position'] = $set['impressions'] > 0 ? round($weight / $set['impressions'], 1) : 0.0;
        }
        unset($set);

        return [
            'totals' => $totals,
            'previous' => $previous,
            'tiles' => [
                $this->tile('Clicks', (float) $totals['clicks'], (float) $previous['clicks'], number_format($totals['clicks']), 0),
                $this->tile('Impressions', (float) $totals['impressions'], (float) $previous['impressions'], number_format($totals['impressions']), 0),
                $this->tile('Average CTR', $totals['ctr'], $previous['ctr'], number_format($totals['ctr'], 2).' %', 2, false, ' %'),
                $this->tile('Average position', $totals['position'], $previous['position'], number_format($totals['position'], 1), 1, true),
            ],
            'rows' => $rows,
            'period' => $period,
            'reporting' => $reporting,
            'awaiting' => count($rows) - $reporting,
        ];
    }

    /**
     * One headline figure with its change against the previous window.
     *
     * @return array{label: string, display: string, value: float, decimals: int, delta: float|null, improved: bool|null, inverse: bool}
     */
    private function tile(string $label, float $value, float $previous, string $display, int $decimals, bool $inverse = false, string $suffix = ''): array
    {
        $delta = $previous === 0.0 ? null : round(($value - $previous) / abs($previous) * 100, 1);

        return [
            'label' => $label,
            'display' => $display,
            'value' => $value,
            'decimals' => $decimals,
            'suffix' => $suffix,
            'delta' => $delta,
            // A lower average position is better, so the arrow direction follows the metric.
            'improved' => $delta === null || $delta === 0.0 ? null : (($delta > 0) !== $inverse),
            'inverse' => $inverse,
        ];
    }

    private function guard(Request $request, string $ability): void
    {
        abort_unless(app(Modules::class)->enabled('marketing'), 404);
        abort_unless($request->user()->can($ability), 403);
    }

    /**
     * Reading needs the SEO view permission, or the analytics view permission that predates it.
     */
    private function authorizeView(Request $request): void
    {
        abort_unless(app(Modules::class)->enabled('marketing'), 404);
        abort_unless($request->user()->can('seo.view') || $request->user()->can('marketing.analytics.view'), 403);
    }

    /** @param list<string> $abilities */
    private function guardAny(Request $request, array $abilities): void
    {
        abort_unless(app(Modules::class)->enabled('marketing'), 404);
        abort_unless($request->user()->canAny($abilities), 403);
    }

    /** @param list<string> $abilities */
    private function canAny(Request $request, array $abilities): bool
    {
        return (bool) $request->user()?->canAny($abilities);
    }

    private function organisation(Request $request): int
    {
        $id = (int) $request->user()->active_organization_id;
        abort_unless($id && $request->user()->canAccessOrganization($id), 403);

        return $id;
    }
}
