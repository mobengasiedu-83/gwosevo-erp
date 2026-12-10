<?php

namespace Tests\Feature;

use App\Domain\Integrations\GoogleSearchConsoleReporter;
use App\Domain\Integrations\ProviderRequestException;
use App\Domain\Integrations\SearchConsoleInspectionService;
use App\Jobs\InspectSearchConsoleUrl;
use App\Jobs\SyncSearchConsoleSiteJob;
use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleSearchConsoleFact;
use App\Models\GoogleSearchConsoleInspection;
use App\Models\GoogleSearchConsoleSite;
use App\Models\GoogleSearchConsoleSitemap;
use App\Models\GoogleSearchConsoleSnapshot;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Phase 3: Search Console and SEO monitoring.
 *
 * The screen never contacts Google; the sync and the inspection service do. Each test therefore seeds
 * what is already stored or fakes the provider, and asserts the authorisation, the grain and window a
 * figure was stored under, and that a failure never becomes a verdict.
 */
class SearchConsoleSeoTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $seoManager;

    protected function setUp(): void
    {
        parent::setUp();
        URL::forceScheme('https');

        foreach ([
            'marketing.view',
            'marketing.analytics.view',
            'marketing.analytics.manage',
            'seo.view',
            'seo.inspect',
            'seo.mapping.manage',
        ] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->organization = Organization::create(['name' => 'GWO SEVO', 'code' => 'GWO']);
        $this->seoManager = $this->userFor($this->organization, 'SEO Manager', [
            'marketing.view',
            'marketing.analytics.view',
            'marketing.analytics.manage',
            'seo.view',
            'seo.inspect',
            'seo.mapping.manage',
        ]);
    }

    public function test_sync_stores_every_grain_for_both_windows_and_reconciles_with_the_provider_totals(): void
    {
        $this->settings();
        $site = $this->site();
        $this->fakeProvider();

        $this->actingAsVerified($this->seoManager)
            ->from(route('marketing.search.index', ['site' => $site->id]))
            ->post(route('marketing.search.sync'), ['site' => $site->id])
            ->assertRedirect(route('marketing.search.index', ['site' => $site->id]))
            ->assertSessionHas('success');

        $snapshot = GoogleSearchConsoleSnapshot::query()->where('google_search_console_site_id', $site->id)->firstOrFail();
        // P3-01: the aggregate clicks shown are the provider's own totals, not a sum of limited rows.
        $this->assertSame(100, $snapshot->totals['clicks']);
        $this->assertSame(1000, $snapshot->totals['impressions']);
        $this->assertSame(50, $snapshot->previous_totals['clicks']);
        $this->assertSame('web', $snapshot->search_type);
        $this->assertSame($snapshot->period_start->toDateString(), $snapshot->coverage['from']);

        // One row per grain for the reported window and the window before it.
        foreach (['date', 'query', 'page', 'device', 'country'] as $dimension) {
            $this->assertTrue(
                GoogleSearchConsoleFact::query()
                    ->where('google_search_console_site_id', $site->id)
                    ->where('dimension', $dimension)
                    ->where('period_end', $snapshot->period_end->toDateString())
                    ->exists(),
                'Missing '.$dimension.' facts for the reported window.'
            );
        }
        $this->assertTrue(
            GoogleSearchConsoleFact::query()
                ->where('google_search_console_site_id', $site->id)
                ->where('dimension', 'query')
                ->where('period_end', $snapshot->period_end->toDateString())
                ->where('period_start', '!=', $snapshot->period_start->toDateString())
                ->doesntExist()
        );
        $this->assertSame(4, GoogleSearchConsoleFact::query()
            ->where('google_search_console_site_id', $site->id)
            ->where('dimension', 'query')
            ->count());

        // The window before it is stored as its own window so a per-row change can be shown.
        $this->assertSame(2, GoogleSearchConsoleFact::query()
            ->where('google_search_console_site_id', $site->id)
            ->where('dimension', 'query')
            ->where('period_end', '!=', $snapshot->period_end->toDateString())
            ->count());

        $this->assertNotNull($site->refresh()->last_synced_at);
        $this->assertSame(2, GoogleSearchConsoleSitemap::query()->where('google_search_console_site_id', $site->id)->count());
    }

    public function test_a_capped_query_table_is_stored_as_limited_and_says_so(): void
    {
        config(['erp.search_console.query_row_limit' => 25]);
        $this->settings();
        $site = $this->site();
        $this->fakeProvider(fillQueryPage: true);

        $this->actingAsVerified($this->seoManager)
            ->post(route('marketing.search.sync'), ['site' => $site->id])
            ->assertSessionHas('success');

        // P3-03: the row cap was reached, so the stored window is marked as limited rather than exact.
        $snapshot = GoogleSearchConsoleSnapshot::query()->where('google_search_console_site_id', $site->id)->firstOrFail();
        $this->assertTrue($snapshot->incomplete['queries']);
        $this->assertFalse($snapshot->incomplete['pages']);
        // The aggregate total stays the provider's own figure even though the rows are capped.
        $this->assertSame(100, $snapshot->totals['clicks']);

        $this->actingAsVerified($this->seoManager)
            ->get(route('marketing.search.index', ['site' => $site->id, 'report' => 'queries']))
            ->assertOk()
            ->assertSee('Search queries')
            ->assertSee('rows the provider returned', false);
    }

    public function test_inspecting_a_url_outside_the_property_is_refused_before_any_provider_call(): void
    {
        $this->settings();
        $site = $this->site();
        Http::fake();

        // P3-02: the URL does not belong to sc-domain:example.com, so Google is never contacted.
        $this->actingAsVerified($this->seoManager)
            ->from(route('marketing.search.index', ['site' => $site->id, 'report' => 'inspection']))
            ->post(route('marketing.search.inspect'), ['site' => $site->id, 'url' => 'https://not-example.test/pricing'])
            ->assertSessionHasErrors('url');

        Http::assertNothingSent();
        $this->assertSame(0, GoogleSearchConsoleInspection::query()->count());
    }

    public function test_a_subdomain_of_a_domain_property_is_accepted(): void
    {
        $this->settings();
        $site = $this->site();
        Http::fake(['https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'gsc-token'])]);
        Queue::fake();

        $this->actingAsVerified($this->seoManager)
            ->post(route('marketing.search.inspect'), ['site' => $site->id, 'url' => 'https://shop.example.com/pricing'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertSame('queued', GoogleSearchConsoleInspection::query()->sole()->status);
        Queue::assertPushed(InspectSearchConsoleUrl::class);
    }

    public function test_an_exhausted_inspection_allowance_defers_without_a_verdict(): void
    {
        config(['erp.search_console.inspection_daily_quota' => 1]);
        $this->settings();
        $site = $this->site();
        GoogleSearchConsoleInspection::query()->create([
            'organization_id' => $this->organization->id,
            'google_search_console_site_id' => $site->id,
            'url' => 'https://example.com/earlier',
            'url_hash' => sha1('https://example.com/earlier'),
            'status' => 'completed',
            'verdict' => 'PASS',
            'inspected_at' => now(),
        ]);
        Http::fake();
        Queue::fake();

        // P3-04: the allowance is spent, so nothing is asked and no verdict is invented.
        $this->actingAsVerified($this->seoManager)
            ->post(route('marketing.search.inspect'), ['site' => $site->id, 'url' => 'https://example.com/pricing'])
            ->assertSessionHas('warning');

        Http::assertNothingSent();
        Queue::assertNotPushed(InspectSearchConsoleUrl::class);

        $deferred = GoogleSearchConsoleInspection::query()->where('url', 'https://example.com/pricing')->sole();
        $this->assertSame('deferred', $deferred->status);
        $this->assertNull($deferred->verdict);
        $this->assertStringContainsString('allowance', (string) $deferred->error);
    }

    public function test_a_queued_inspection_stores_the_verdict_coverage_canonical_and_crawl_time(): void
    {
        $this->settings();
        $site = $this->site();
        $inspection = GoogleSearchConsoleInspection::query()->create([
            'organization_id' => $this->organization->id,
            'google_search_console_site_id' => $site->id,
            'url' => 'https://example.com/pricing',
            'url_hash' => sha1('https://example.com/pricing'),
            'requested_by' => $this->seoManager->id,
            'status' => 'queued',
        ]);
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'gsc-token']),
            'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect' => Http::response([
                'inspectionResult' => ['indexStatusResult' => [
                    'verdict' => 'PASS',
                    'coverageState' => 'Submitted and indexed',
                    'indexingState' => 'INDEXING_ALLOWED',
                    'robotsTxtState' => 'ALLOWED',
                    'pageFetchState' => 'SUCCESSFUL',
                    'googleCanonical' => 'https://example.com/pricing',
                    'lastCrawlTime' => '2026-12-01T08:30:00Z',
                ]],
            ]),
        ]);

        app(SearchConsoleInspectionService::class)->run($inspection);

        $inspection->refresh();
        $this->assertSame('completed', $inspection->status);
        $this->assertSame('PASS', $inspection->verdict);
        $this->assertSame('Submitted and indexed', $inspection->coverage_state);
        $this->assertSame('https://example.com/pricing', $inspection->canonical_url);
        $this->assertSame('2026-12-01', $inspection->crawled_at?->toDateString());
        $this->assertNotNull($inspection->inspected_at);
        $this->assertNull($inspection->error);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'urlInspection/index:inspect')
            && $request['siteUrl'] === 'sc-domain:example.com'
            && $request['inspectionUrl'] === 'https://example.com/pricing');
    }

    public function test_a_provider_failure_is_recorded_as_failed_and_never_as_a_verdict(): void
    {
        $this->settings();
        $site = $this->site();
        $inspection = GoogleSearchConsoleInspection::query()->create([
            'organization_id' => $this->organization->id,
            'google_search_console_site_id' => $site->id,
            'url' => 'https://example.com/pricing',
            'url_hash' => sha1('https://example.com/pricing'),
            'status' => 'queued',
        ]);
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'gsc-token']),
            'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect' => Http::response(['error' => ['code' => 403]], 403),
        ]);

        try {
            app(SearchConsoleInspectionService::class)->run($inspection);
            $this->fail('A provider failure should be raised for the queue to decide about.');
        } catch (ProviderRequestException $exception) {
            $this->assertSame(403, $exception->httpStatus);
        }

        $inspection->refresh();
        $this->assertSame('failed', $inspection->status);
        $this->assertNull($inspection->verdict);
        $this->assertStringContainsString('403', (string) $inspection->error);
    }

    public function test_sitemaps_are_stored_and_listed_read_only(): void
    {
        $this->settings();
        $site = $this->site();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'gsc-token']),
            'https://www.googleapis.com/webmasters/v3/sites/*/sitemaps' => Http::response(['sitemap' => [
                ['path' => 'https://example.com/sitemap.xml', 'type' => 'sitemap', 'lastSubmitted' => '2026-11-01T10:00:00Z', 'lastDownloaded' => '2026-11-02T03:00:00Z', 'errors' => 2, 'warnings' => 1, 'contents' => [['type' => 'web', 'submitted' => 120, 'indexed' => 100]]],
                ['path' => 'https://example.com/news.xml', 'type' => 'sitemap', 'isPending' => true],
            ]]),
        ]);

        $this->actingAsVerified($this->seoManager)
            ->post(route('marketing.search.sitemaps.refresh'), ['site' => $site->id])
            ->assertSessionHas('success');

        $sitemap = GoogleSearchConsoleSitemap::query()->where('path', 'https://example.com/sitemap.xml')->sole();
        $this->assertSame(2, $sitemap->errors);
        $this->assertSame(1, $sitemap->warnings);
        $this->assertSame(120, $sitemap->contents[0]['submitted']);
        $this->assertNotNull($site->refresh()->sitemaps_checked_at);

        // Listing a sitemap never writes to Google: only the token exchange and the GET are sent.
        Http::assertNotSent(fn ($request) => $request->method() !== 'GET'
            && ! str_contains($request->url(), 'oauth2.googleapis.com'));

        $this->actingAsVerified($this->seoManager)
            ->get(route('marketing.search.index', ['site' => $site->id, 'report' => 'sitemaps']))
            ->assertOk()
            ->assertSee('https://example.com/sitemap.xml')
            ->assertSee('Pending')
            ->assertSee('Submitted sitemaps');
    }

    public function test_declining_clicks_are_flagged_only_above_the_impression_floor(): void
    {
        $site = $this->site();
        $period = $this->seedWindows($site);

        $this->actingAsVerified($this->seoManager)
            ->get(route('marketing.search.index', ['site' => $site->id]))
            ->assertOk()
            ->assertSee('Declining clicks')
            ->assertSee('/pricing')
            ->assertDontSee('/rare-page');

        // The alert compares two stored windows for the same grain, not two unrelated rows.
        $this->assertSame($period['end'], (string) GoogleSearchConsoleFact::query()
            ->where('google_search_console_site_id', $site->id)
            ->where('dimension', 'page')
            ->where('dimension_value', '/pricing')
            ->max('period_end'));
    }

    public function test_row_level_reports_compare_the_reported_window_with_the_one_before_it(): void
    {
        $site = $this->site();
        $this->seedWindows($site);

        $this->actingAsVerified($this->seoManager)
            ->get(route('marketing.search.index', ['site' => $site->id, 'report' => 'pages']))
            ->assertOk()
            ->assertSee('Landing pages')
            ->assertSee('/pricing')
            ->assertSee('-80.0 %')
            ->assertSee('50 before');

        $this->actingAsVerified($this->seoManager)
            ->get(route('marketing.search.index', ['site' => $site->id, 'report' => 'devices']))
            ->assertOk()
            ->assertSee('Devices')
            ->assertSee('MOBILE');
    }

    public function test_reports_need_a_search_console_permission_and_the_row_reports_follow_the_flag(): void
    {
        $site = $this->site();
        $campaignPlanner = $this->userFor($this->organization, 'Campaign Planner', ['marketing.view']);

        $this->actingAsVerified($campaignPlanner)
            ->get(route('marketing.search.index'))
            ->assertForbidden();

        $seoViewer = $this->userFor($this->organization, 'SEO Viewer', ['seo.view']);
        $this->actingAsVerified($seoViewer)
            ->get(route('marketing.search.index', ['site' => $site->id, 'report' => 'queries']))
            ->assertOk();

        // Without the inspection permission the endpoint is refused before anything is queued.
        $this->actingAsVerified($seoViewer)
            ->post(route('marketing.search.inspect'), ['site' => $site->id, 'url' => 'https://example.com/pricing'])
            ->assertForbidden();

        config(['erp.features.marketing_search_console_seo' => false]);
        $this->actingAsVerified($seoViewer)
            ->get(route('marketing.search.index', ['site' => $site->id, 'report' => 'queries']))
            ->assertNotFound();
        $this->actingAsVerified($seoViewer)
            ->get(route('marketing.search.index', ['site' => $site->id]))
            ->assertOk()
            ->assertDontSee('URL inspection');
    }

    public function test_another_organizations_property_cannot_be_synced_inspected_or_listed(): void
    {
        $this->settings();
        $other = Organization::create(['name' => 'Other Co', 'code' => 'OTH']);
        $foreign = GoogleSearchConsoleSite::create([
            'organization_id' => $other->id,
            'site_url' => 'sc-domain:other.example',
            'refresh_token' => 'other-refresh-token-test',
        ]);
        $this->site();
        Http::fake();

        $this->actingAsVerified($this->seoManager)
            ->post(route('marketing.search.sync'), ['site' => $foreign->id])
            ->assertNotFound();
        $this->actingAsVerified($this->seoManager)
            ->post(route('marketing.search.sitemaps.refresh'), ['site' => $foreign->id])
            ->assertNotFound();
        $this->actingAsVerified($this->seoManager)
            ->post(route('marketing.search.inspect'), ['site' => $foreign->id, 'url' => 'https://other.example/pricing'])
            ->assertNotFound();

        Http::assertNothingSent();
        $this->assertSame(0, GoogleSearchConsoleInspection::query()->count());
    }

    public function test_the_console_command_can_queue_one_sync_per_property(): void
    {
        $this->settings();
        $site = $this->site();
        Queue::fake();

        $this->artisan('analytics:sync-search-console', ['--queue' => true])
            ->expectsOutputToContain('Queued 1 Search Console property sync(s).')
            ->assertSuccessful();

        Queue::assertPushed(SyncSearchConsoleSiteJob::class, fn ($job) => $job->siteId === (int) $site->id);
    }

    /** A property with no submitted sitemap answers an empty document, which is not a failed listing. */
    public function test_a_property_without_sitemaps_is_stored_as_an_empty_list(): void
    {
        $this->settings();
        $site = $this->site();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'gsc-token']),
            'https://www.googleapis.com/webmasters/v3/sites/*/sitemaps' => Http::response('{}'),
        ]);

        $this->actingAsVerified($this->seoManager)
            ->post(route('marketing.search.sitemaps.refresh'), ['site' => $site->id])
            ->assertSessionHas('success');

        $this->assertSame(0, GoogleSearchConsoleSitemap::query()->where('google_search_console_site_id', $site->id)->count());
        $this->assertNotNull($site->refresh()->sitemaps_checked_at);
    }

    /** An account that can read no property is a verification failure, not a broken site listing. */
    public function test_an_account_without_a_verified_property_is_reported_as_no_access(): void
    {
        $settings = $this->settings();
        $site = $this->site();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'gsc-token']),
            'https://www.googleapis.com/webmasters/v3/sites' => Http::response('{}'),
        ]);
        $reporter = app(GoogleSearchConsoleReporter::class);

        $this->assertSame([], $reporter->listVerifiedSites($settings, $site));

        try {
            $reporter->verifySite($settings, $site);
            $this->fail('An account that cannot read the property must not verify.');
        } catch (ProviderRequestException $exception) {
            $this->assertSame(403, $exception->httpStatus);
            $this->assertStringContainsString('site access verification', $exception->getMessage());
        }
    }

    private function site(): GoogleSearchConsoleSite
    {
        return GoogleSearchConsoleSite::create([
            'organization_id' => $this->organization->id,
            'site_url' => 'sc-domain:example.com',
            'product_name' => 'mCini',
            'is_active' => true,
            'refresh_token' => 'refresh-token-test',
            'connected_at' => now(),
        ]);
    }

    private function settings(): GoogleAnalyticsAppSettings
    {
        return GoogleAnalyticsAppSettings::create([
            'id' => 1,
            'client_id' => 'shared-google-client-id',
            'client_secret' => 'shared-google-client-secret',
        ]);
    }

    /**
     * Seed one reported window and the window before it, so a change can be read from storage.
     *
     * @return array{start: string, end: string}
     */
    private function seedWindows(GoogleSearchConsoleSite $site): array
    {
        $end = now()->subDays(3)->startOfDay();
        $start = $end->copy()->subDays(27);
        $previousEnd = $start->copy()->subDay();
        $previousStart = $previousEnd->copy()->subDays(27);

        $rows = [
            // A page that lost most of its clicks while it was still visible: this one is an alert.
            ['page', '/pricing', $start, $end, 10, 200, 4.0],
            ['page', '/pricing', $previousStart, $previousEnd, 50, 1000, 5.0],
            // The same relative drop on a quiet page is noise and must not be flagged.
            ['page', '/rare-page', $start, $end, 1, 5, 12.0],
            ['page', '/rare-page', $previousStart, $previousEnd, 5, 10, 11.0],
            ['device', 'MOBILE', $start, $end, 60, 900, 4.5],
            ['device', 'MOBILE', $previousStart, $previousEnd, 70, 950, 4.8],
            ['query', 'erp crm', $start, $end, 20, 400, 3.2],
            ['query', 'erp crm', $previousStart, $previousEnd, 10, 300, 4.1],
        ];

        foreach ($rows as [$dimension, $value, $from, $to, $clicks, $impressions, $position]) {
            GoogleSearchConsoleFact::query()->create([
                'organization_id' => $this->organization->id,
                'google_search_console_site_id' => $site->id,
                'dimension' => $dimension,
                'search_type' => 'web',
                'value_hash' => sha1($dimension.'|'.$value),
                'dimension_value' => $value,
                'period_start' => $from->toDateString(),
                'period_end' => $to->toDateString(),
                'clicks' => $clicks,
                'impressions' => $impressions,
                'ctr' => round($clicks / $impressions * 100, 2),
                'position' => $position,
                'captured_at' => now(),
            ]);
        }

        return ['start' => $start->toDateString(), 'end' => $end->toDateString()];
    }

    /**
     * A provider that answers every call the sync makes, with a different figure per window.
     */
    private function fakeProvider(bool $fillQueryPage = false): void
    {
        $currentStart = now()->subDays(30)->toDateString();

        Http::fake(function ($request) use ($currentStart, $fillQueryPage) {
            $url = $request->url();
            if (str_contains($url, 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'gsc-token', 'expires_in' => 3600]);
            }
            if (str_ends_with($url, '/sites')) {
                return Http::response(['siteEntry' => [['siteUrl' => 'sc-domain:example.com', 'permissionLevel' => 'siteOwner']]]);
            }
            if (str_ends_with($url, '/sitemaps')) {
                return Http::response(['sitemap' => [
                    ['path' => 'https://example.com/sitemap.xml', 'type' => 'sitemap', 'lastDownloaded' => '2026-12-01T03:00:00Z', 'errors' => 0, 'warnings' => 0],
                    ['path' => 'https://example.com/news.xml', 'type' => 'sitemap', 'isPending' => true],
                ]]);
            }

            $data = (array) $request->data();
            $dimensions = $data['dimensions'] ?? [];
            $current = ($data['startDate'] ?? '') === $currentStart;

            if ($dimensions === []) {
                return Http::response(['rows' => [
                    $current
                        ? ['clicks' => 100, 'impressions' => 1000, 'ctr' => 0.1, 'position' => 5.0]
                        : ['clicks' => 50, 'impressions' => 900, 'ctr' => 0.055, 'position' => 6.0],
                ]]);
            }
            if ($dimensions === ['date']) {
                return Http::response(['rows' => [
                    ['keys' => [(string) $data['startDate']], 'clicks' => 40, 'impressions' => 500, 'ctr' => 0.08, 'position' => 5.5],
                ]]);
            }
            if ($dimensions === ['query']) {
                if ($fillQueryPage) {
                    $rows = [];
                    for ($index = 0; $index < 25; $index++) {
                        $rows[] = ['keys' => ['query-'.$index], 'clicks' => 5, 'impressions' => 50, 'ctr' => 0.1, 'position' => 4.0];
                    }

                    return Http::response(['rows' => $rows]);
                }

                return Http::response(['rows' => [
                    ['keys' => ['erp crm'], 'clicks' => $current ? 30 : 20, 'impressions' => 300, 'ctr' => 0.1, 'position' => 3.4],
                    ['keys' => ['invoicing software'], 'clicks' => $current ? 8 : 10, 'impressions' => 120, 'ctr' => 0.066, 'position' => 8.1],
                ]]);
            }
            if ($dimensions === ['page']) {
                return Http::response(['rows' => [
                    ['keys' => ['/pricing'], 'clicks' => $current ? 25 : 50, 'impressions' => 600, 'ctr' => 0.04, 'position' => 4.1],
                ]]);
            }
            if ($dimensions === ['device']) {
                return Http::response(['rows' => [
                    ['keys' => ['MOBILE'], 'clicks' => $current ? 70 : 60, 'impressions' => 800, 'ctr' => 0.0875, 'position' => 4.9],
                ]]);
            }
            if ($dimensions === ['country']) {
                return Http::response(['rows' => [
                    ['keys' => ['zaf'], 'clicks' => $current ? 60 : 40, 'impressions' => 700, 'ctr' => 0.085, 'position' => 5.2],
                ]]);
            }

            return Http::response(['rows' => []]);
        });
    }

    private function userFor(Organization $organization, string $roleName, array $permissions = []): User
    {
        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        if ($permissions) {
            $role->givePermissionTo($permissions);
        }

        $user = User::factory()->create([
            'status' => 'active',
            'active_organization_id' => $organization->id,
        ]);
        $user->organizations()->attach($organization->id, ['scope' => 'organization']);
        $user->assignRole($role);

        return $user;
    }
}
