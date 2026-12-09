<?php

namespace Tests\Feature;

use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleAnalyticsConnection;
use App\Models\GoogleAnalyticsSnapshot;
use App\Models\Organization;
use App\Models\User;
use App\Support\WorkspaceNavigation;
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

    public function test_sync_stores_a_read_only_snapshot_and_the_dashboard_renders_it(): void
    {
        $this->configureProvider();
        $connection = GoogleAnalyticsConnection::create([
            'organization_id' => $this->organization->id,
            'property_id' => '554579060',
            'product_name' => 'mCini',
            'platform' => 'website',
            'business_owner' => 'Marketing',
            'technical_owner' => 'Commercial Technical',
            'sync_frequency' => 'daily',
            'refresh_token' => 'ga-refresh-token-test',
        ]);
        $this->fakeReports();

        $this->actingAsVerified($this->administrator)
            ->post(route('marketing.analytics.sync'))
            ->assertRedirect()
            ->assertSessionHas('success');

        $snapshot = GoogleAnalyticsSnapshot::query()->where('google_analytics_connection_id', $connection->id)->firstOrFail();
        $this->assertSame('200', $snapshot->totals['sessions']);
        $this->assertSame('100', $snapshot->previous_totals['sessions']);
        $this->assertCount(2, $snapshot->channels);
        $this->assertCount(2, $snapshot->trend);
        $this->assertNotNull($connection->fresh()->last_synced_at);

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.analytics.index'))
            ->assertOk()
            ->assertSee('mCini')
            ->assertSee('Organic Search')
            ->assertSee('+100%', false)
            ->assertSee('Show the daily numbers')
            ->assertSee('01 Dec')
            ->assertSee('2026-12-01: 40 sessions, 30 active users')
            ->assertSee('2026-12-02: 60 sessions, 50 active users')
            ->assertSee('data-line-chart', false)
            ->assertSee('data-chart-toggle="line"', false)
            ->assertSee('data-point data-index="0"', false)
            ->assertSee('data-donut="channels"', false)
            ->assertSee('data-channel-index="0"', false)
            ->assertSee('data-countup="200"', false)
            ->assertDontSee('Load latest 28-day figures');

        Http::assertSent(fn ($request) => str_contains($request->url(), ':runReport')
            && ($request['metrics'][0]['name'] ?? null) === 'sessions'
            && ($request['dateRanges'][0]['startDate'] ?? null) === '28daysAgo');
    }

    public function test_sync_requires_manage_access_and_a_configured_oauth_application(): void
    {
        $this->actingAsVerified($this->analyst)->post(route('marketing.analytics.sync'))->assertForbidden();

        GoogleAnalyticsConnection::create([
            'organization_id' => $this->organization->id,
            'property_id' => '412160375',
            'refresh_token' => 'ga-refresh-token-test',
        ]);

        $this->actingAsVerified($this->administrator)
            ->post(route('marketing.analytics.sync'))
            ->assertSessionHasErrors('analytics');

        $this->assertSame(0, GoogleAnalyticsSnapshot::query()->count());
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
                'platform' => 'mobile_app',
                'business_owner' => 'Marketing',
                'technical_owner' => 'Commercial Technical',
                'sync_frequency' => 'hourly',
            ])->assertRedirect()->assertSessionHas('success');

        $connection->refresh();
        $this->assertSame('TXTConnect', $connection->product_name);
        $this->assertSame('mobile_app', $connection->platform);
        $this->assertSame('hourly', $connection->sync_frequency);

        $this->actingAsVerified($this->administrator)
            ->put(route('marketing.analytics.mapping', $connection->id), ['sync_frequency' => 'weekly'])
            ->assertSessionHasErrors('sync_frequency');

        $this->actingAsVerified($this->administrator)
            ->put(route('marketing.analytics.mapping', $foreignConnection->id), ['sync_frequency' => 'daily'])
            ->assertNotFound();
    }

    public function test_scheduled_sync_only_requests_connections_that_are_due(): void
    {
        $this->configureProvider();
        $due = GoogleAnalyticsConnection::create([
            'organization_id' => $this->organization->id,
            'property_id' => '111111111',
            'sync_frequency' => 'daily',
            'refresh_token' => 'ga-refresh-token-test',
        ]);
        $notDue = GoogleAnalyticsConnection::create([
            'organization_id' => $this->organization->id,
            'property_id' => '222222222',
            'sync_frequency' => 'daily',
            'refresh_token' => 'ga-refresh-token-test',
            'last_synced_at' => now(),
        ]);
        $manual = GoogleAnalyticsConnection::create([
            'organization_id' => $this->organization->id,
            'property_id' => '333333333',
            'sync_frequency' => 'manual',
            'refresh_token' => 'ga-refresh-token-test',
        ]);
        $this->fakeReports();

        $this->artisan('analytics:sync-google')->assertExitCode(0);

        $this->assertSame(1, GoogleAnalyticsSnapshot::query()->where('google_analytics_connection_id', $due->id)->count());
        $this->assertSame(0, GoogleAnalyticsSnapshot::query()->where('google_analytics_connection_id', $notDue->id)->count());
        $this->assertSame(0, GoogleAnalyticsSnapshot::query()->where('google_analytics_connection_id', $manual->id)->count());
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
            'Search Performance',
            'Connector Insights',
            'Connector Reporting',
        ], $marketing);
        $this->assertContains('Connector settings', $integration);
        $this->assertNotContains('Connector settings', $marketing);

        $analyticsOnly = $this->userFor($this->organization, 'Reporting Viewer', ['marketing.analytics.view']);
        $analyticsOnlyGroups = app(WorkspaceNavigation::class)->groups($analyticsOnly);
        $this->assertSame(
            ['Website & App Analytics', 'Search Performance', 'Connector Reporting'],
            collect($analyticsOnlyGroups['Marketing & Digital Analytics'] ?? [])->pluck('label')->all()
        );

        $response = $this->actingAsVerified($connectorManager)->get(route('marketing.analytics.index'))->assertOk();
        $this->assertSame(1, substr_count($response->getContent(), 'data-navigation-label="Connector settings"'));
    }

    public function test_disabled_property_connections_are_excluded_from_figures_and_cannot_be_synced(): void
    {
        Http::fake();
        $this->configureProvider();
        GoogleAnalyticsConnection::create([
            'organization_id' => $this->organization->id,
            'property_id' => '111222333',
            'product_name' => 'Active Product',
            'refresh_token' => 'ga-refresh-token-test',
        ]);
        $disabled = GoogleAnalyticsConnection::create([
            'organization_id' => $this->organization->id,
            'property_id' => '222333444',
            'product_name' => 'Paused Product',
            'refresh_token' => 'ga-refresh-token-test',
            'is_active' => false,
        ]);

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.analytics.index'))
            ->assertOk()
            ->assertSee('Paused Product')
            ->assertSee('are disabled and excluded from the figures on this page');

        $this->actingAsVerified($this->administrator)
            ->from(route('marketing.analytics.index'))
            ->post(route('marketing.analytics.sync'), ['connection' => $disabled->id])
            ->assertRedirect(route('marketing.analytics.index'))
            ->assertSessionHasErrors('analytics');

        $this->assertSame(0, GoogleAnalyticsSnapshot::query()->count());
        Http::assertNothingSent();
    }

    private function configureProvider(): void
    {
        GoogleAnalyticsAppSettings::create([
            'id' => 1,
            'client_id' => 'ga-client-id-test',
            'client_secret' => 'ga-client-secret-test',
        ]);
    }

    private function fakeReports(): void
    {
        Http::fake(function ($request) {
            if (str_contains($request->url(), 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'ga-access-token-test']);
            }

            $payload = $request->data();
            if (($payload['dimensions'][0]['name'] ?? null) === 'date') {
                return Http::response(['rows' => [
                    ['dimensionValues' => [['value' => '20261201']], 'metricValues' => [['value' => '40'], ['value' => '30']]],
                    ['dimensionValues' => [['value' => '20261202']], 'metricValues' => [['value' => '60'], ['value' => '50']]],
                ]]);
            }
            if (($payload['dateRanges'][0]['startDate'] ?? null) === '56daysAgo') {
                return Http::response(['totals' => [['metricValues' => [['value' => '100'], ['value' => '90'], ['value' => '4']]]]]);
            }

            return Http::response([
                'totals' => [['metricValues' => [['value' => '200'], ['value' => '150'], ['value' => '10']]]],
                'rows' => [
                    ['dimensionValues' => [['value' => 'Organic Search']], 'metricValues' => [['value' => '120'], ['value' => '90'], ['value' => '8']]],
                    ['dimensionValues' => [['value' => 'Direct']], 'metricValues' => [['value' => '80'], ['value' => '60'], ['value' => '2']]],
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
