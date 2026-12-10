<?php

namespace Tests\Feature;

use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleAnalyticsConnection;
use App\Models\GoogleAnalyticsReportSnapshot;
use App\Models\Organization;
use App\Models\User;
use App\Support\WorkspaceNavigation;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DigitalAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $administrator;

    private User $analyst;

    protected function setUp(): void
    {
        parent::setUp();
        URL::forceScheme('https');

        foreach (['marketing.view', 'marketing.analytics.view', 'marketing.analytics.manage'] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->organization = Organization::create(['name' => 'GWO SEVO', 'code' => 'GWO']);
        $this->administrator = $this->userFor($this->organization, 'Administrator', [
            'marketing.view',
            'marketing.analytics.view',
            'marketing.analytics.manage',
        ]);
        $this->analyst = $this->userFor($this->organization, 'Marketing Analyst', [
            'marketing.view',
            'marketing.analytics.view',
        ]);
    }

    public function test_dashboard_requires_the_digital_analytics_permission(): void
    {
        $withoutAnalytics = $this->userFor($this->organization, 'Campaign Planner', ['marketing.view']);

        $this->actingAsVerified($withoutAnalytics)->get(route('marketing.analytics.index'))->assertForbidden();
        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.analytics.index'))
            ->assertOk()
            ->assertSee('Website &amp; app analytics', false)
            ->assertSee('Marketing &amp; Digital Analytics', false)
            ->assertSee('Website &amp; App Analytics', false);
    }

    public function test_loading_the_overview_stores_the_blocks_and_the_dashboard_renders_them(): void
    {
        $this->configureProvider();
        $connection = $this->connection('554579060', 'mCini');
        $this->fakeReports();

        $to = CarbonImmutable::now()->subDay()->startOfDay();
        $from = $to->subDay();

        $this->actingAsVerified($this->administrator)
            ->post(route('marketing.analytics.load'), [
                'tab' => 'overview',
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $snapshot = GoogleAnalyticsReportSnapshot::query()
            ->where('google_analytics_connection_id', $connection->id)
            ->where('report', 'overview')
            ->where('block', 'totals')
            ->firstOrFail();

        $this->assertSame('complete', $snapshot->status);
        $this->assertSame(200, $snapshot->totals['sessions']);
        $this->assertSame(100, $snapshot->previous_totals['sessions']);
        $this->assertEqualsWithDelta(100.0, $snapshot->totals['engagementRate'], 0.001);
        // 1,200 seconds of engagement time across 150 active users, against 450 over 75 previously.
        $this->assertSame(8, $snapshot->totals['averageEngagementTime']);
        $this->assertSame(6, $snapshot->previous_totals['averageEngagementTime']);
        $this->assertCount(2, $snapshot->trend);
        $this->assertNotNull($connection->fresh()->last_reported_at);

        $response = $this->actingAsVerified($this->administrator)
            ->get(route('marketing.analytics.index', [
                'tab' => 'overview',
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ]));
        $response->assertOk()
            ->assertSee('mCini')
            ->assertSee('+100.0%', false)
            ->assertSee('data-countup="200"', false)
            ->assertSee('data-chart-toggle="line"', false)
            ->assertSee('Average engagement time')
            ->assertSee('8s')
            ->assertSee($from->toDateString())
            ->assertSee($to->toDateString())
            ->assertSee('Load Overview for '.$from->toDateString().' to '.$to->toDateString())
            ->assertSee('Export Overview (CSV)')
            ->assertDontSee('No GA4 property is connected yet');

        Http::assertSent(fn ($request) => str_contains($request->url(), ':runReport')
            && ($request['metrics'][0]['name'] ?? null) === 'activeUsers'
            && ($request['dateRanges'][0]['startDate'] ?? null) === $from->toDateString()
            && ($request['dateRanges'][0]['endDate'] ?? null) === $to->toDateString());
    }

    public function test_loading_requires_manage_access_and_a_configured_oauth_application(): void
    {
        $this->actingAsVerified($this->analyst)->post(route('marketing.analytics.load'), ['tab' => 'overview'])->assertForbidden();

        $this->connection('412160375', 'TXTConnect');

        $this->actingAsVerified($this->administrator)
            ->post(route('marketing.analytics.load'), ['tab' => 'overview'])
            ->assertSessionHasErrors('analytics');

        $this->assertSame(0, GoogleAnalyticsReportSnapshot::query()->count());
    }

    public function test_a_report_menu_built_from_stored_figures_cannot_be_loaded(): void
    {
        $this->configureProvider();
        $this->connection('412160375', 'TXTConnect');
        Http::fake();

        $this->actingAsVerified($this->administrator)
            ->post(route('marketing.analytics.load'), ['tab' => 'comparison'])
            ->assertSessionHasErrors('analytics');

        $this->assertSame(0, GoogleAnalyticsReportSnapshot::query()->count());
        Http::assertNothingSent();
    }

    public function test_property_mapping_is_validated_and_scoped_to_the_active_organization(): void
    {
        $connection = GoogleAnalyticsConnection::create([
            'organization_id' => $this->organization->id,
            'property_id' => '412160375',
        ]);
        $foreign = Organization::create(['name' => 'Other Org', 'code' => 'OTH']);
        $foreignConnection = GoogleAnalyticsConnection::create([
            'organization_id' => $foreign->id,
            'property_id' => '999999999',
        ]);

        $this->actingAsVerified($this->analyst)
            ->put(route('marketing.analytics.mapping', $connection->id), ['sync_frequency' => 'hourly'])
            ->assertForbidden();

        $this->actingAsVerified($this->administrator)
            ->put(route('marketing.analytics.mapping', $connection->id), [
                'product_name' => 'TXTConnect',
                'display_name' => 'TXTConnect website',
                'platform' => 'mobile_app',
                'business_owner' => 'Marketing',
                'technical_owner' => 'Commercial Technical',
                'sync_frequency' => 'hourly',
            ])->assertRedirect()->assertSessionHas('success');

        $connection->refresh();
        $this->assertSame('TXTConnect', $connection->product_name);
        $this->assertSame('TXTConnect website', $connection->display_name);
        $this->assertSame('mobile_app', $connection->platform);
        $this->assertSame('hourly', $connection->sync_frequency);

        $this->actingAsVerified($this->administrator)
            ->put(route('marketing.analytics.mapping', $connection->id), ['sync_frequency' => 'weekly'])
            ->assertSessionHasErrors('sync_frequency');

        $this->actingAsVerified($this->administrator)
            ->put(route('marketing.analytics.mapping', $foreignConnection->id), ['sync_frequency' => 'daily'])
            ->assertNotFound();
    }

    public function test_scheduled_load_only_requests_connections_that_are_due(): void
    {
        $this->configureProvider();
        $due = $this->connection('111111111');
        $notDue = $this->connection('222222222', null, ['last_reported_at' => now()]);
        $manual = $this->connection('333333333', null, ['sync_frequency' => 'manual']);
        $disabled = $this->connection('444444444', null, ['is_active' => false]);
        $this->fakeReports();

        $this->artisan('analytics:sync-google')->assertExitCode(0);

        $this->assertTrue(GoogleAnalyticsReportSnapshot::query()->where('google_analytics_connection_id', $due->id)->exists());
        $this->assertSame(0, GoogleAnalyticsReportSnapshot::query()->where('google_analytics_connection_id', $notDue->id)->count());
        $this->assertSame(0, GoogleAnalyticsReportSnapshot::query()->where('google_analytics_connection_id', $manual->id)->count());
        $this->assertSame(0, GoogleAnalyticsReportSnapshot::query()->where('google_analytics_connection_id', $disabled->id)->count());
        $this->assertNotNull($due->fresh()->last_reported_at);
    }

    public function test_dashboard_never_shows_another_organizations_property(): void
    {
        $foreign = Organization::create(['name' => 'Other Org', 'code' => 'OTH']);
        GoogleAnalyticsConnection::create([
            'organization_id' => $foreign->id,
            'property_id' => '888888888',
            'product_name' => 'Foreign Product',
        ]);

        $this->actingAsVerified($this->administrator)
            ->get(route('marketing.analytics.index'))
            ->assertOk()
            ->assertDontSee('Foreign Product')
            ->assertSee('No GA4 property is connected yet');
    }

    public function test_connector_settings_are_listed_only_under_integration_and_api_management(): void
    {
        foreach (['integrations.view', 'integrations.category.analytics.manage'] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $connectorManager = $this->userFor($this->organization, 'Analytics Connector Manager', [
            'marketing.view',
            'marketing.analytics.view',
            'marketing.analytics.manage',
            'integrations.view',
            'integrations.category.analytics.manage',
        ]);

        $groups = app(WorkspaceNavigation::class)->groups($connectorManager);

        $marketing = collect($groups['Marketing & Digital Analytics'] ?? [])->pluck('label')->all();
        $integration = collect($groups['Integration & API Management'] ?? [])->pluck('label')->all();

        $this->assertSame([
            'Marketing Dashboard',
            'Campaigns',
            'Landing pages',
            'Affiliates & referrals',
            'Contact preferences',
            'Website & App Analytics',
            'Reports & sync health',
            'Search & SEO',
            'Connector Insights',
            'Connector Reporting',
        ], $marketing);
        $this->assertContains('Connector settings', $integration);
        $this->assertNotContains('Connector settings', $marketing);

        $analyticsOnly = $this->userFor($this->organization, 'Reporting Viewer', ['marketing.analytics.view']);
        $analyticsOnlyGroups = app(WorkspaceNavigation::class)->groups($analyticsOnly);
        $this->assertSame(
            ['Website & App Analytics', 'Reports & sync health', 'Search & SEO', 'Connector Reporting'],
            collect($analyticsOnlyGroups['Marketing & Digital Analytics'] ?? [])->pluck('label')->all()
        );

        $response = $this->actingAsVerified($connectorManager)->get(route('marketing.analytics.index'))->assertOk();
        $this->assertSame(1, substr_count($response->getContent(), 'data-navigation-label="Connector settings"'));
    }

    public function test_disabled_property_connections_are_excluded_from_figures_and_cannot_be_loaded(): void
    {
        Http::fake();
        $this->configureProvider();
        $this->connection('111222333', 'Active Product');
        $disabled = $this->connection('222333444', 'Paused Product', ['is_active' => false]);

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.analytics.index'))
            ->assertOk()
            ->assertSee('Paused Product')
            ->assertSee('are disabled and excluded from the figures on this page');

        $this->actingAsVerified($this->administrator)
            ->from(route('marketing.analytics.index'))
            ->post(route('marketing.analytics.load'), ['connection' => $disabled->id])
            ->assertRedirect(route('marketing.analytics.index'))
            ->assertSessionHasErrors('analytics');

        $this->assertSame(0, GoogleAnalyticsReportSnapshot::query()->count());
        Http::assertNothingSent();
    }

    public function test_realtime_activity_is_read_live_and_never_stored(): void
    {
        $this->configureProvider();
        $connection = $this->connection('664422110', 'mCini');
        $this->fakeReports();

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.analytics.index', ['tab' => 'realtime', 'connection' => $connection->id]))
            ->assertOk()
            ->assertSee('Realtime activity')
            ->assertSee('Reading live activity needs the Analytics &amp; Reporting realtime permission', false);

        $this->actingAsVerified($this->administrator)
            ->get(route('marketing.analytics.index', ['tab' => 'realtime', 'connection' => $connection->id]))
            ->assertOk()
            ->assertSee('Realtime activity')
            ->assertSee('Checkout')
            ->assertSee('Refresh realtime figures');

        $this->assertSame(0, GoogleAnalyticsReportSnapshot::query()->count());
        Http::assertSent(fn ($request) => str_contains($request->url(), ':runRealtimeReport')
            && ($request['dimensions'][0]['name'] ?? null) === 'unifiedScreenName');
    }

    public function test_audience_menu_requests_each_demographic_breakdown_as_its_own_report(): void
    {
        $this->configureProvider();
        $connection = $this->connection('554579060', 'mCini');
        $this->fakeReports();

        [$from, $to] = $this->recentPeriod();

        $this->actingAsVerified($this->administrator)
            ->post(route('marketing.analytics.load'), [
                'tab' => 'audience',
                'from' => $from,
                'to' => $to,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $blocks = GoogleAnalyticsReportSnapshot::query()
            ->where('google_analytics_connection_id', $connection->id)
            ->where('report', 'audience')
            ->orderBy('block')
            ->pluck('block')
            ->all();

        $this->assertSame(['audience-country', 'audience-device', 'audience-platform', 'audience-system'], $blocks);

        foreach (['country', 'deviceCategory', 'operatingSystem', 'platform'] as $dimension) {
            Http::assertSent(fn ($request) => ($request['dimensions'][0]['name'] ?? null) === $dimension);
        }

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.analytics.index', ['tab' => 'audience', 'from' => $from, 'to' => $to]))
            ->assertOk()
            ->assertSee('Audience')
            ->assertSee('Users by country')
            ->assertSee('Users by device category')
            ->assertSee('Users by operating system')
            ->assertSee('Users by platform')
            ->assertSee('privacy threshold')
            ->assertSee('Export Audience (CSV)');
    }

    public function test_platform_filter_narrows_the_properties_that_are_loaded(): void
    {
        $this->configureProvider();
        $website = $this->connection('554579060', 'mCini');
        $app = $this->connection('412160375', 'TXTConnect', ['platform' => 'mobile_app']);
        $this->fakeReports();

        [$from, $to] = $this->recentPeriod();

        $this->actingAsVerified($this->administrator)
            ->post(route('marketing.analytics.load'), [
                'tab' => 'overview',
                'platform' => 'mobile_app',
                'from' => $from,
                'to' => $to,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(0, GoogleAnalyticsReportSnapshot::query()->where('google_analytics_connection_id', $website->id)->count());
        $this->assertGreaterThan(0, GoogleAnalyticsReportSnapshot::query()->where('google_analytics_connection_id', $app->id)->count());

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.analytics.index', ['tab' => 'overview', 'platform' => 'mobile_app', 'from' => $from, 'to' => $to]))
            ->assertOk()
            ->assertSee('1 property in scope')
            ->assertSee('Showing mobile app');
    }

    public function test_a_channel_filter_is_sent_to_google_and_stored_under_its_own_key(): void
    {
        $this->configureProvider();
        $connection = $this->connection('554579060', 'mCini');
        $this->fakeReports();

        [$from, $to] = $this->recentPeriod();

        $this->actingAsVerified($this->administrator)
            ->post(route('marketing.analytics.load'), [
                'tab' => 'overview',
                'channel' => 'Organic Search',
                'from' => $from,
                'to' => $to,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $snapshot = GoogleAnalyticsReportSnapshot::query()
            ->where('google_analytics_connection_id', $connection->id)
            ->where('filter_key', 'Organic Search')
            ->where('report', 'overview')
            ->firstOrFail();

        $this->assertSame(200, $snapshot->totals['sessions']);
        $this->assertSame(0, GoogleAnalyticsReportSnapshot::query()->where('filter_key', '')->count());
        Http::assertSent(fn ($request) => ($request['dimensionFilters'][0]['stringFilter']['value'] ?? null) === 'Organic Search');

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.analytics.index', ['tab' => 'overview', 'channel' => 'Organic Search', 'from' => $from, 'to' => $to]))
            ->assertOk()
            ->assertSee('Showing every platform and the Organic Search channel');
    }

    public function test_requesting_a_product_from_another_organization_is_forbidden(): void
    {
        $other = Organization::create(['name' => 'Other', 'code' => 'OTH']);
        $foreign = GoogleAnalyticsConnection::create([
            'organization_id' => $other->id,
            'property_id' => '999999999',
            'platform' => 'website',
            'sync_frequency' => 'manual',
            'refresh_token' => 'other-refresh-token',
        ]);

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.analytics.index', ['connection' => $foreign->id]))
            ->assertForbidden();

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.analytics.index', ['product_id' => $foreign->id]))
            ->assertForbidden();
    }

    public function test_the_documented_report_and_product_id_aliases_open_the_same_menu(): void
    {
        $this->configureProvider();
        $connection = $this->connection('554579060', 'mCini');
        $this->fakeReports();

        [$from, $to] = $this->recentPeriod();

        $this->actingAsVerified($this->administrator)
            ->post(route('marketing.analytics.load'), [
                'tab' => 'acquisition',
                'from' => $from,
                'to' => $to,
            ])
            ->assertSessionHas('success');

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.analytics.index', [
                'report' => 'channels',
                'product_id' => $connection->id,
                'from' => $from,
                'to' => $to,
            ]))
            ->assertOk()
            ->assertSee('Sessions by default channel group')
            ->assertSee('Sessions by source / medium');
    }

    public function test_a_stored_menu_can_be_exported_as_csv_and_exporting_requires_the_view_permission(): void
    {
        $this->configureProvider();
        $this->connection('554579060', 'mCini');
        $this->fakeReports();

        [$from, $to] = $this->recentPeriod();

        $this->actingAsVerified($this->administrator)
            ->post(route('marketing.analytics.load'), [
                'tab' => 'overview',
                'from' => $from,
                'to' => $to,
            ])
            ->assertSessionHas('success');

        $withoutAnalytics = $this->userFor($this->organization, 'Campaign Planner', ['marketing.view']);
        $this->actingAsVerified($withoutAnalytics)
            ->get(route('marketing.analytics.export', ['tab' => 'overview']))
            ->assertForbidden();

        $response = $this->actingAsVerified($this->analyst)
            ->get(route('marketing.analytics.export', ['tab' => 'overview', 'from' => $from, 'to' => $to]))
            ->assertOk();

        $csv = $response->streamedContent();
        $this->assertStringContainsString('Report,Overview', $csv);
        $this->assertStringContainsString('All rows in scope', $csv);
        $this->assertStringContainsString('Engagement rate', $csv);

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.analytics.export', ['tab' => 'realtime']))
            ->assertStatus(422);
    }

    private function recentPeriod(): array
    {
        $to = CarbonImmutable::now()->subDay()->startOfDay();

        return [$to->subDay()->toDateString(), $to->toDateString()];
    }

    private function configureProvider(): void
    {
        GoogleAnalyticsAppSettings::create([
            'id' => 1,
            'client_id' => 'ga-client-id-test',
            'client_secret' => 'ga-client-secret-test',
        ]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function connection(string $propertyId, ?string $product = null, array $attributes = []): GoogleAnalyticsConnection
    {
        return GoogleAnalyticsConnection::create(array_merge([
            'organization_id' => $this->organization->id,
            'property_id' => $propertyId,
            'product_name' => $product,
            'platform' => 'website',
            'business_owner' => 'Marketing',
            'technical_owner' => 'Commercial Technical',
            'sync_frequency' => 'daily',
            'refresh_token' => 'ga-refresh-token-test',
        ], $attributes));
    }

    /**
     * Answer the GA4 Data API the way the reports ask for it.
     *
     * The two exact-period totals requests are indistinguishable except for their date range, so the
     * first answer is the current window and the second the previous window of the same length.
     */
    private function fakeReports(): void
    {
        $firstTotals = true;

        Http::fake(function ($request) use (&$firstTotals) {
            if (str_contains($request->url(), 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'ga-access-token-test']);
            }

            $payload = $request->data();
            $dimension = $payload['dimensions'][0]['name'] ?? null;

            if (str_contains($request->url(), ':runRealtimeReport')) {
                return Http::response([
                    'totals' => [['metricValues' => [['value' => '7'], ['value' => '19'], ['value' => '2']]]],
                    'rows' => [
                        ['dimensionValues' => [['value' => 'Checkout']], 'metricValues' => [['value' => '7'], ['value' => '19'], ['value' => '2']]],
                    ],
                ]);
            }

            if ($dimension === 'date') {
                $start = CarbonImmutable::parse((string) ($payload['dateRanges'][0]['startDate'] ?? now()->toDateString()));

                return Http::response(['rows' => [
                    ['dimensionValues' => [['value' => $start->format('Ymd')]], 'metricValues' => [['value' => '30'], ['value' => '40']]],
                    ['dimensionValues' => [['value' => $start->addDay()->format('Ymd')]], 'metricValues' => [['value' => '50'], ['value' => '60']]],
                ]]);
            }

            if ($dimension === null && count((array) ($payload['metrics'] ?? [])) === 8) {
                $values = $firstTotals
                    ? ['150', '100', '200', '300', '120', '10', '1', '1200']
                    : ['75', '50', '100', '150', '60', '5', '0.5', '450'];
                $firstTotals = false;

                return Http::response([
                    'totals' => [['metricValues' => array_map(fn (string $value) => ['value' => $value], $values)]],
                ]);
            }

            return Http::response([
                'totals' => [['metricValues' => [['value' => '120'], ['value' => '90'], ['value' => '8'], ['value' => '5']]]],
                'rows' => [
                    ['dimensionValues' => [['value' => 'Organic Search']], 'metricValues' => [['value' => '120'], ['value' => '90'], ['value' => '8'], ['value' => '5']]],
                    ['dimensionValues' => [['value' => 'Direct']], 'metricValues' => [['value' => '80'], ['value' => '60'], ['value' => '2'], ['value' => '1']]],
                ],
            ]);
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
