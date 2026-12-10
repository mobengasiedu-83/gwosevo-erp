<?php

namespace Tests\Feature;

use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleSearchConsoleFact;
use App\Models\GoogleSearchConsoleSite;
use App\Models\GoogleSearchConsoleSnapshot;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Search performance reads a stored snapshot, so the screen tests seed one and only the load action
 * calls the faked Search Analytics API.
 */
class SearchPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $analyst;

    protected function setUp(): void
    {
        parent::setUp();
        URL::forceScheme('https');

        foreach (['marketing.view', 'marketing.analytics.view', 'marketing.analytics.manage'] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->organization = Organization::create(['name' => 'GWO SEVO', 'code' => 'GWO']);
        $this->analyst = $this->userFor($this->organization, 'Search Analyst', [
            'marketing.view',
            'marketing.analytics.view',
        ]);
    }

    public function test_search_performance_requires_the_digital_analytics_permission(): void
    {
        $withoutAnalytics = $this->userFor($this->organization, 'Campaign Planner', ['marketing.view']);

        $this->actingAsVerified($withoutAnalytics)
            ->get(route('marketing.search-performance.index'))
            ->assertForbidden();

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.search-performance.index'))
            ->assertOk()
            ->assertSee('Search performance')
            ->assertSee('No Search Console property is connected yet');
    }

    public function test_stored_snapshot_renders_totals_daily_series_top_queries_and_pages(): void
    {
        $site = $this->site();
        GoogleSearchConsoleSnapshot::create([
            'organization_id' => $this->organization->id,
            'google_search_console_site_id' => $site->id,
            'period_start' => now()->subDays(30)->toDateString(),
            'period_end' => now()->subDays(3)->toDateString(),
            'captured_at' => now(),
            'totals' => ['clicks' => 120, 'impressions' => 4000, 'ctr' => 3.0, 'position' => 8.4],
            'previous_totals' => ['clicks' => 100, 'impressions' => 3800, 'ctr' => 2.63, 'position' => 9.1],
            'daily' => [
                ['key' => '2026-11-30', 'clicks' => 4, 'impressions' => 100, 'ctr' => 4.0, 'position' => 8.5],
                ['key' => '2026-12-01', 'clicks' => 7, 'impressions' => 140, 'ctr' => 5.0, 'position' => 7.2],
            ],
            'queries' => [['key' => 'erp crm', 'clicks' => 9, 'impressions' => 60, 'ctr' => 15.0, 'position' => 3.4]],
            'pages' => [['key' => 'https://example.com/pricing', 'clicks' => 5, 'impressions' => 40, 'ctr' => 12.5, 'position' => 4.1]],
        ]);

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.search-performance.index', ['site' => $site->id]))
            ->assertOk()
            ->assertSee('120')
            ->assertSee('+20.0% vs previous window')
            ->assertSee('Daily clicks')
            ->assertSee('data-value-label="clicks"', false)
            ->assertSee('erp crm')
            ->assertSee('https://example.com/pricing')
            ->assertSee('Top search queries')
            ->assertSee('Top landing pages');
    }

    public function test_load_requires_the_manage_permission(): void
    {
        $this->site();
        Http::fake();

        $this->actingAsVerified($this->analyst)
            ->post(route('marketing.search-performance.load'))
            ->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_load_stores_a_snapshot_from_the_faked_provider_window(): void
    {
        $manager = $this->userFor($this->organization, 'Analytics Manager', [
            'marketing.view',
            'marketing.analytics.view',
            'marketing.analytics.manage',
        ]);
        GoogleAnalyticsAppSettings::create([
            'id' => 1,
            'client_id' => 'shared-google-client-id',
            'client_secret' => 'shared-google-client-secret',
        ]);
        $site = $this->site();
        $totalsCalls = 0;

        Http::fake(function ($request) use (&$totalsCalls) {
            $url = $request->url();
            if (str_contains($url, 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'gsc-access-token-test']);
            }
            if (str_ends_with($url, '/sites')) {
                return Http::response(['siteEntry' => [['siteUrl' => 'sc-domain:example.com', 'permissionLevel' => 'siteOwner']]]);
            }
            if (str_ends_with($url, '/sitemaps')) {
                return Http::response(['sitemap' => []]);
            }

            $dimensions = $request->data()['dimensions'] ?? [];
            if ($dimensions === ['date']) {
                // Deliberately unsorted: the reporter stores the daily series in date order.
                return Http::response(['rows' => [
                    ['keys' => ['2026-12-01'], 'clicks' => 7, 'impressions' => 140, 'ctr' => 0.05, 'position' => 7.2],
                    ['keys' => ['2026-11-30'], 'clicks' => 4, 'impressions' => 100, 'ctr' => 0.04, 'position' => 8.5],
                ]]);
            }
            if ($dimensions === ['query']) {
                return Http::response(['rows' => [['keys' => ['erp crm'], 'clicks' => 9, 'impressions' => 60, 'ctr' => 0.15, 'position' => 3.4]]]);
            }
            if ($dimensions === ['page']) {
                return Http::response(['rows' => [['keys' => ['https://example.com/pricing'], 'clicks' => 5, 'impressions' => 40, 'ctr' => 0.125, 'position' => 4.1]]]);
            }
            if ($dimensions === ['device']) {
                return Http::response(['rows' => [['keys' => ['DESKTOP'], 'clicks' => 8, 'impressions' => 160, 'ctr' => 0.05, 'position' => 6.8]]]);
            }
            if ($dimensions === ['country']) {
                return Http::response(['rows' => [['keys' => ['zaf'], 'clicks' => 11, 'impressions' => 240, 'ctr' => 0.0458, 'position' => 7.0]]]);
            }

            $totalsCalls++;

            return $totalsCalls === 1
                ? Http::response(['rows' => [['clicks' => 11, 'impressions' => 240, 'ctr' => 0.0458, 'position' => 7.0]]])
                : Http::response(['rows' => [['clicks' => 8, 'impressions' => 200, 'ctr' => 0.04, 'position' => 7.6]]]);
        });

        $this->actingAsVerified($manager)
            ->from(route('marketing.search-performance.index'))
            ->post(route('marketing.search-performance.load'))
            ->assertRedirect(route('marketing.search-performance.index'))
            ->assertSessionHas('success');

        $snapshot = GoogleSearchConsoleSnapshot::query()->where('google_search_console_site_id', $site->id)->firstOrFail();
        $this->assertSame(11, $snapshot->totals['clicks']);
        $this->assertSame(8, $snapshot->previous_totals['clicks']);
        $this->assertCount(2, $snapshot->daily);
        $this->assertSame('2026-11-30', $snapshot->daily[0]['key']);
        $this->assertSame('2026-12-01', $snapshot->daily[1]['key']);
        $this->assertSame('erp crm', $snapshot->queries[0]['key']);
        $this->assertSame(
            'zaf',
            GoogleSearchConsoleFact::query()
                ->where('google_search_console_site_id', $site->id)
                ->where('dimension', 'country')
                ->firstOrFail()
                ->dimension_value
        );
        $this->assertNotNull($site->refresh()->last_checked_at);
        $this->assertNotNull($site->last_synced_at);
        $this->assertNull($site->last_error);

        $this->actingAsVerified($manager)
            ->get(route('marketing.search-performance.index', ['site' => $site->id]))
            ->assertOk()
            ->assertSee('erp crm')
            ->assertSee('Daily clicks');
    }

    public function test_load_is_scoped_to_the_users_organization(): void
    {
        $manager = $this->userFor($this->organization, 'Analytics Manager', [
            'marketing.view',
            'marketing.analytics.view',
            'marketing.analytics.manage',
        ]);
        GoogleAnalyticsAppSettings::create([
            'id' => 1,
            'client_id' => 'shared-google-client-id',
            'client_secret' => 'shared-google-client-secret',
        ]);
        $other = Organization::create(['name' => 'Other Co', 'code' => 'OTH']);
        $foreign = GoogleSearchConsoleSite::create([
            'organization_id' => $other->id,
            'site_url' => 'sc-domain:other.example',
            'refresh_token' => 'other-refresh-token-test',
        ]);
        Http::fake();

        $this->actingAsVerified($manager)
            ->post(route('marketing.search-performance.load'), ['site' => $foreign->id])
            ->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_disabled_property_is_rejected_before_any_provider_call(): void
    {
        $manager = $this->userFor($this->organization, 'Analytics Manager', [
            'marketing.view',
            'marketing.analytics.view',
            'marketing.analytics.manage',
        ]);
        $site = $this->site(false);
        Http::fake();

        $this->actingAsVerified($manager)
            ->post(route('marketing.search-performance.load'), ['site' => $site->id])
            ->assertSessionHasErrors('search');

        Http::assertNothingSent();
    }

    /**
     * A property with no impressions still answers: Google returns a zero totals row and omits the
     * `rows` key from every dimension query. That is an empty window, not a broken connection, so the
     * load stores zero figures instead of failing the whole property.
     */
    public function test_load_stores_an_empty_window_as_zero_figures_instead_of_an_error(): void
    {
        $manager = $this->userFor($this->organization, 'Analytics Manager', [
            'marketing.view',
            'marketing.analytics.view',
            'marketing.analytics.manage',
        ]);
        GoogleAnalyticsAppSettings::create([
            'id' => 1,
            'client_id' => 'shared-google-client-id',
            'client_secret' => 'shared-google-client-secret',
        ]);
        $site = $this->site();

        Http::fake(function ($request) {
            $url = $request->url();
            if (str_contains($url, 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'gsc-access-token-test']);
            }
            if (str_ends_with($url, '/sites')) {
                return Http::response(['siteEntry' => [['siteUrl' => 'sc-domain:example.com', 'permissionLevel' => 'siteOwner']]]);
            }
            if (str_ends_with($url, '/sitemaps')) {
                return Http::response(['sitemap' => []]);
            }
            if (($request->data()['dimensions'] ?? []) === []) {
                // Exactly what Search Console answers for a property with no impressions at all.
                return Http::response([
                    'rows' => [['clicks' => 0, 'impressions' => 0, 'ctr' => 0, 'position' => 0]],
                    'responseAggregationType' => 'byProperty',
                ]);
            }

            // Dimension queries for an empty window carry no rows key, only the aggregation type.
            return Http::response(['responseAggregationType' => 'byPage']);
        });

        $this->actingAsVerified($manager)
            ->from(route('marketing.search-performance.index'))
            ->post(route('marketing.search-performance.load'))
            ->assertRedirect(route('marketing.search-performance.index'))
            ->assertSessionHas('success');

        $snapshot = GoogleSearchConsoleSnapshot::query()->where('google_search_console_site_id', $site->id)->firstOrFail();
        $this->assertSame(0, $snapshot->totals['clicks']);
        $this->assertSame(0, $snapshot->totals['impressions']);
        $this->assertSame(0, $snapshot->previous_totals['clicks']);
        $this->assertSame([], $snapshot->daily);
        $this->assertSame([], $snapshot->queries);
        $this->assertSame([], $snapshot->pages);
        $this->assertNotNull($site->refresh()->last_checked_at);
        $this->assertNotNull($site->last_synced_at);
        $this->assertNull($site->last_error);

        $this->actingAsVerified($manager)
            ->get(route('marketing.search-performance.index', ['site' => $site->id]))
            ->assertOk()
            ->assertDontSee('read failed');
    }

    /** A rejected read is still a failure: the property keeps the reason and no snapshot is invented. */
    public function test_a_rejected_read_is_recorded_against_the_property(): void
    {
        $manager = $this->userFor($this->organization, 'Analytics Manager', [
            'marketing.view',
            'marketing.analytics.view',
            'marketing.analytics.manage',
        ]);
        GoogleAnalyticsAppSettings::create([
            'id' => 1,
            'client_id' => 'shared-google-client-id',
            'client_secret' => 'shared-google-client-secret',
        ]);
        $site = $this->site();

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'gsc-access-token-test']),
            'https://www.googleapis.com/webmasters/v3/sites' => Http::response(['siteEntry' => [['siteUrl' => 'sc-domain:example.com', 'permissionLevel' => 'siteOwner']]]),
            'https://www.googleapis.com/webmasters/v3/sites/*/searchAnalytics/query' => Http::response([
                'error' => ['code' => 403, 'message' => 'User does not have sufficient permission for site'],
            ], 403),
        ]);

        $this->actingAsVerified($manager)
            ->from(route('marketing.search-performance.index'))
            ->post(route('marketing.search-performance.load'))
            ->assertRedirect(route('marketing.search-performance.index'))
            ->assertSessionHas('warning', fn ($message) => str_contains((string) $message, 'HTTP 403'));

        $this->assertSame(0, GoogleSearchConsoleSnapshot::query()->where('google_search_console_site_id', $site->id)->count());
        $site->refresh();
        $this->assertStringContainsString('HTTP 403', (string) $site->last_error);
        $this->assertStringContainsString('sufficient permission', (string) $site->last_error);
    }

    /** A body whose `rows` is not a list is unreadable, so it stays a failure rather than becoming zeros. */
    public function test_a_malformed_row_list_is_still_a_failed_read(): void
    {
        $manager = $this->userFor($this->organization, 'Analytics Manager', [
            'marketing.view',
            'marketing.analytics.view',
            'marketing.analytics.manage',
        ]);
        GoogleAnalyticsAppSettings::create([
            'id' => 1,
            'client_id' => 'shared-google-client-id',
            'client_secret' => 'shared-google-client-secret',
        ]);
        $site = $this->site();

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'gsc-access-token-test']),
            'https://www.googleapis.com/webmasters/v3/sites' => Http::response(['siteEntry' => [['siteUrl' => 'sc-domain:example.com', 'permissionLevel' => 'siteOwner']]]),
            'https://www.googleapis.com/webmasters/v3/sites/*/searchAnalytics/query' => Http::response(['rows' => 'not-a-list']),
        ]);

        $this->actingAsVerified($manager)
            ->from(route('marketing.search-performance.index'))
            ->post(route('marketing.search-performance.load'))
            ->assertSessionHas('warning', fn ($message) => str_contains((string) $message, 'search performance read failed'));

        $this->assertSame(0, GoogleSearchConsoleSnapshot::query()->where('google_search_console_site_id', $site->id)->count());
        $this->assertSame('Google Search Console search performance read failed.', $site->refresh()->last_error);
    }

    private function site(bool $active = true): GoogleSearchConsoleSite
    {
        return GoogleSearchConsoleSite::create([
            'organization_id' => $this->organization->id,
            'site_url' => 'sc-domain:example.com',
            'product_name' => 'mCini',
            'is_active' => $active,
            'refresh_token' => 'refresh-token-test',
            'connected_at' => now(),
        ]);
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
