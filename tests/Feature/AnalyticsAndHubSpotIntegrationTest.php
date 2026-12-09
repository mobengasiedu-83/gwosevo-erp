<?php

namespace Tests\Feature;

use App\Domain\Integrations\GoogleAnalyticsSyncService;
use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleAnalyticsConnection;
use App\Models\HubSpotAppSettings;
use App\Models\HubSpotConnection;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AnalyticsAndHubSpotIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $administrator;

    private User $integrationManager;

    protected function setUp(): void
    {
        parent::setUp();
        URL::forceScheme('https');

        foreach ([
            'integrations.view',
            'integrations.manage',
            'integrations.category.analytics.view',
            'integrations.category.analytics.manage',
            'integrations.category.crm_import.view',
            'integrations.category.crm_import.manage',
            'integrations.category.lead_capture.view',
            'integrations.category.platform_api.view',
            'leads.create',
        ] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->organization = Organization::create(['name' => 'GWO SEVO', 'code' => 'GWO']);
        $this->administrator = $this->userFor($this->organization, 'Administrator');
        $this->integrationManager = $this->userFor($this->organization, 'Integration Manager', [
            'integrations.view',
            'integrations.manage',
            'leads.create',
        ]);
    }

    public function test_oauth_application_secrets_are_encrypted_and_admin_only(): void
    {
        $this->actingAsVerified($this->administrator)->put(route('integrations.google-analytics.application.update'), [
            'client_id' => 'ga-client-id-test',
            'client_secret' => 'ga-client-secret-test',
        ])->assertRedirect();

        $stored = DB::table('google_analytics_app_settings')->where('id', 1)->first();
        $this->assertNotSame('ga-client-secret-test', $stored->client_secret);
        $this->assertSame('ga-client-secret-test', GoogleAnalyticsAppSettings::findOrFail(1)->client_secret);

        $this->actingAsVerified($this->administrator)->put(route('integrations.hubspot.application.update'), [
            'client_id' => 'hubspot-client-id-test',
            'client_secret' => 'hubspot-client-secret-test',
        ])->assertRedirect();
        $this->assertNotSame('hubspot-client-secret-test', DB::table('hubspot_app_settings')->where('id', 1)->value('client_secret'));
        $this->assertSame('hubspot-client-secret-test', HubSpotAppSettings::findOrFail(1)->client_secret);

        $this->actingAsVerified($this->integrationManager)->put(route('integrations.hubspot.application.update'), [
            'client_id' => 'hubspot-client-id-test',
            'client_secret' => 'hubspot-client-secret-test',
        ])->assertForbidden();

        $this->actingAsVerified($this->administrator)
            ->from(route('integrations.index'))
            ->put(route('integrations.hubspot.application.update'), [
                'client_id' => '',
                'client_secret' => 'hubspot-client-secret-test',
            ])->assertRedirect(route('integrations.index'))
            ->assertSessionHasErrors('client_id');

        $this->assertArrayNotHasKey('client_secret', session()->get('_old_input', []));
    }

    public function test_google_analytics_oauth_callback_is_state_checked_and_stores_an_encrypted_refresh_token(): void
    {
        GoogleAnalyticsAppSettings::create([
            'id' => 1,
            'client_id' => 'ga-client-id-test',
            'client_secret' => 'ga-client-secret-test',
        ]);
        GoogleAnalyticsConnection::create([
            'organization_id' => $this->organization->id,
            'property_id' => '123456789',
        ]);
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'ga-access-token-test',
                'refresh_token' => 'ga-refresh-token-test',
                'expires_in' => 3600,
            ]),
        ]);

        $this->actingAsVerified($this->integrationManager)
            ->post(route('integrations.google-analytics.connect'), [
                'connection_id' => GoogleAnalyticsConnection::query()->where('organization_id', $this->organization->id)->value('id'),
            ])
            ->assertRedirect();
        $state = session('integrations.google_analytics.oauth.state');
        $this->assertIsString($state);

        $this->get(route('integrations.google-analytics.callback', ['state' => $state, 'code' => 'oauth-code-test']))
            ->assertRedirect(route('integrations.sections', ['section' => 'connectors']));

        $connection = GoogleAnalyticsConnection::where('organization_id', $this->organization->id)->firstOrFail();
        $this->assertSame('ga-refresh-token-test', $connection->refresh_token);
        $this->assertNotSame('ga-refresh-token-test', DB::table('google_analytics_connections')->where('id', $connection->id)->value('refresh_token'));
        $this->assertDatabaseMissing('google_analytics_connections', ['refresh_token' => 'ga-access-token-test']);
        Http::assertSent(fn ($request) => $request->url() === 'https://oauth2.googleapis.com/token'
            && $request['client_secret'] === 'ga-client-secret-test'
            && $request['redirect_uri'] === route('integrations.google-analytics.callback'));
    }

    public function test_hubspot_oauth_callback_requires_the_contact_read_scope_and_encrypts_its_refresh_token(): void
    {
        HubSpotAppSettings::create([
            'id' => 1,
            'client_id' => 'hubspot-client-id-test',
            'client_secret' => 'hubspot-client-secret-test',
        ]);
        Http::fake([
            'https://api.hubapi.com/oauth/v3/token' => Http::response([
                'access_token' => 'hubspot-access-token-test',
                'refresh_token' => 'hubspot-refresh-token-test',
                'hub_id' => 1234567,
                'scopes' => ['oauth', 'crm.objects.contacts.read'],
                'expires_in' => 1800,
            ]),
        ]);

        $this->actingAsVerified($this->integrationManager)
            ->post(route('integrations.hubspot.connect'))
            ->assertRedirect();
        $state = session('integrations.hubspot.oauth.state');
        $this->assertIsString($state);

        $this->get(route('integrations.hubspot.callback', ['state' => $state, 'code' => 'hubspot-oauth-code']))
            ->assertRedirect(route('integrations.sections', ['section' => 'connectors']));

        $connection = HubSpotConnection::where('organization_id', $this->organization->id)->firstOrFail();
        $this->assertSame('1234567', $connection->portal_id);
        $this->assertSame('hubspot-refresh-token-test', $connection->refresh_token);
        $this->assertNotSame('hubspot-refresh-token-test', DB::table('hubspot_connections')->where('id', $connection->id)->value('refresh_token'));
        Http::assertSent(fn ($request) => $request->url() === 'https://api.hubapi.com/oauth/v3/token'
            && $request['client_secret'] === 'hubspot-client-secret-test'
            && $request['redirect_uri'] === route('integrations.hubspot.callback'));
    }

    public function test_hubspot_oauth_callback_rejects_an_invalid_account_id(): void
    {
        HubSpotAppSettings::create([
            'id' => 1,
            'client_id' => 'hubspot-client-id-test',
            'client_secret' => 'hubspot-client-secret-test',
        ]);
        Http::fake([
            'https://api.hubapi.com/oauth/v3/token' => Http::response([
                'access_token' => 'hubspot-access-token-test',
                'refresh_token' => 'hubspot-refresh-token-test',
                'hub_id' => 'not-a-portal-id',
                'scopes' => ['oauth', 'crm.objects.contacts.read'],
            ]),
        ]);

        $this->actingAsVerified($this->integrationManager)
            ->post(route('integrations.hubspot.connect'))
            ->assertRedirect();
        $state = session('integrations.hubspot.oauth.state');

        $this->get(route('integrations.hubspot.callback', ['state' => $state, 'code' => 'hubspot-oauth-code']))
            ->assertRedirect()
            ->assertSessionHasErrors('hubspot');

        $this->assertDatabaseMissing('hubspot_connections', ['organization_id' => $this->organization->id]);
    }

    public function test_hubspot_oauth_can_connect_multiple_portals_for_one_organization(): void
    {
        HubSpotAppSettings::create([
            'id' => 1,
            'client_id' => 'hubspot-client-id-test',
            'client_secret' => 'hubspot-client-secret-test',
        ]);
        Http::fake([
            'https://api.hubapi.com/oauth/v3/token' => Http::sequence()
                ->push([
                    'access_token' => 'hubspot-access-one',
                    'refresh_token' => 'hubspot-refresh-one',
                    'hub_id' => 1234567,
                    'scopes' => ['oauth', 'crm.objects.contacts.read'],
                ])
                ->push([
                    'access_token' => 'hubspot-access-two',
                    'refresh_token' => 'hubspot-refresh-two',
                    'hub_id' => 7654321,
                    'scopes' => ['oauth', 'crm.objects.contacts.read'],
                ]),
        ]);

        foreach (['one', 'two'] as $attempt) {
            $this->actingAsVerified($this->integrationManager)
                ->post(route('integrations.hubspot.connect'))
                ->assertRedirect();
            $state = session('integrations.hubspot.oauth.state');
            $this->get(route('integrations.hubspot.callback', ['state' => $state, 'code' => 'hubspot-code-'.$attempt]))
                ->assertRedirect(route('integrations.sections', ['section' => 'connectors']));
        }

        $connections = HubSpotConnection::query()->where('organization_id', $this->organization->id)->orderBy('portal_id')->get();
        $this->assertCount(2, $connections);
        $this->assertSame(['1234567', '7654321'], $connections->pluck('portal_id')->all());
        $this->assertSame(['hubspot-refresh-one', 'hubspot-refresh-two'], $connections->pluck('refresh_token')->all());
    }

    public function test_google_analytics_report_is_read_only_and_returns_channel_totals(): void
    {
        GoogleAnalyticsAppSettings::create([
            'id' => 1,
            'client_id' => 'ga-client-id-test',
            'client_secret' => 'ga-client-secret-test',
        ]);
        GoogleAnalyticsConnection::create([
            'organization_id' => $this->organization->id,
            'property_id' => '123456789',
            'refresh_token' => 'ga-refresh-token-test',
        ]);
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'ga-access-token-test']),
            'https://analyticsdata.googleapis.com/v1beta/properties/123456789:runReport' => Http::response([
                'totals' => [['metricValues' => [['value' => '210'], ['value' => '180'], ['value' => '12']]]],
                'rows' => [[
                    'dimensionValues' => [['value' => 'Organic Search']],
                    'metricValues' => [['value' => '120'], ['value' => '100'], ['value' => '8']],
                ]],
            ]),
        ]);

        $this->actingAsVerified($this->integrationManager)
            ->post(route('integrations.google-analytics.report', GoogleAnalyticsConnection::query()->where('organization_id', $this->organization->id)->value('id')))
            ->assertRedirect()
            ->assertSessionHas('google_analytics_report.totals.sessions', '210')
            ->assertSessionHas('google_analytics_report.rows.0.channel', 'Organic Search');

        Http::assertSent(fn ($request) => str_contains($request->url(), ':runReport')
            && $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Bearer ga-access-token-test')
            && $request['metrics'][0]['name'] === 'sessions'
            && $request['dateRanges'][0]['startDate'] === '28daysAgo');
    }

    public function test_hubspot_import_is_read_only_bounded_repeatable_and_org_scoped(): void
    {
        HubSpotAppSettings::create([
            'id' => 1,
            'client_id' => 'hubspot-client-id-test',
            'client_secret' => 'hubspot-client-secret-test',
        ]);
        HubSpotConnection::create([
            'organization_id' => $this->organization->id,
            'portal_id' => '1234567',
            'refresh_token' => 'hubspot-refresh-token-test',
        ]);

        $contactPage = 0;
        Http::fake(function ($request) use (&$contactPage) {
            if ($request->url() === 'https://api.hubapi.com/oauth/v3/token') {
                return Http::response(['access_token' => 'hubspot-access-token-test']);
            }

            if (str_starts_with($request->url(), 'https://api.hubapi.com/crm/v3/objects/contacts')) {
                $contactPage++;
                if ($contactPage % 2 === 1) {
                    return Http::response([
                        'results' => [
                            ['id' => '1001', 'properties' => ['email' => 'one@example.com', 'firstname' => 'One', 'lastname' => 'Person']],
                            ['id' => '1002', 'properties' => ['firstname' => '', 'lastname' => '']],
                        ],
                        'paging' => ['next' => ['after' => 'cursor-100']],
                    ]);
                }

                return Http::response([
                    'results' => [
                        ['id' => '1001', 'properties' => ['email' => 'one@example.com', 'firstname' => 'One', 'lastname' => 'Person']],
                        ['id' => '1003', 'properties' => ['email' => 'three@example.com', 'firstname' => 'Three', 'lastname' => 'Person', 'company' => 'Example Inc']],
                    ],
                ]);
            }

            return Http::response([], 404);
        });

        $this->actingAsVerified($this->integrationManager)
            ->post(route('integrations.hubspot.import', HubSpotConnection::query()->where('organization_id', $this->organization->id)->value('id')))
            ->assertRedirect()
            ->assertSessionHas('hubspot_import.imported', 2)
            ->assertSessionHas('hubspot_import.skipped', 2)
            ->assertSessionHas('hubspot_import.more_available', false);

        $this->assertSame(2, Lead::where('organization_id', $this->organization->id)->where('source', 'hubspot')->count());
        $this->assertDatabaseHas('leads', [
            'organization_id' => $this->organization->id,
            'email' => 'three@example.com',
            'company_name' => 'Example Inc',
            'created_by' => $this->integrationManager->id,
        ]);
        $this->assertSame('hubspot:1234567:1003', DB::table('lead_capture_keys')->where('lead_id', Lead::where('email', 'three@example.com')->value('id'))->value('key'));

        $this->actingAsVerified($this->integrationManager)
            ->post(route('integrations.hubspot.import', HubSpotConnection::query()->where('organization_id', $this->organization->id)->value('id')), ['restart' => 1])
            ->assertRedirect()
            ->assertSessionHas('hubspot_import.imported', 0);
        $this->assertSame(2, Lead::where('organization_id', $this->organization->id)->where('source', 'hubspot')->count());

        Http::assertSent(fn ($request) => $request->url() === 'https://api.hubapi.com/oauth/v3/token'
            && $request['grant_type'] === 'refresh_token'
            && $request['client_secret'] === 'hubspot-client-secret-test');
        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://api.hubapi.com/crm/v3/objects/contacts')
            && $request->method() === 'GET'
            && $request->hasHeader('Authorization', 'Bearer hubspot-access-token-test'));

        $otherOrganization = Organization::create(['name' => 'Other Organization', 'code' => 'OTHER']);
        $otherManager = $this->userFor($otherOrganization, 'Other Integration Manager', ['integrations.view', 'integrations.manage', 'leads.create']);
        $this->actingAsVerified($otherManager)
            ->delete(route('integrations.hubspot.disconnect', HubSpotConnection::query()->where('organization_id', $this->organization->id)->value('id')))
            ->assertNotFound();
        $this->assertDatabaseHas('hubspot_connections', ['organization_id' => $this->organization->id]);
    }

    public function test_integrations_dashboard_displays_ga4_and_hubspot_cards_without_credentials(): void
    {
        GoogleAnalyticsAppSettings::create([
            'id' => 1,
            'client_id' => 'ga-client-id-test',
            'client_secret' => 'ga-client-secret-test',
        ]);
        GoogleAnalyticsConnection::create([
            'organization_id' => $this->organization->id,
            'property_id' => '123456789',
            'refresh_token' => 'ga-refresh-token-test',
        ]);
        HubSpotAppSettings::create([
            'id' => 1,
            'client_id' => 'hubspot-client-id-test',
            'client_secret' => 'hubspot-client-secret-test',
        ]);
        HubSpotConnection::create([
            'organization_id' => $this->organization->id,
            'portal_id' => '1234567',
            'refresh_token' => 'hubspot-refresh-token-test',
        ]);

        $this->actingAsVerified($this->integrationManager)
            ->get(route('integrations.sections', ['section' => 'connectors']))
            ->assertOk()
            ->assertSee('Connector settings')
            ->assertSee('Google Analytics 4')
            ->assertSee('HubSpot CRM')
            ->assertSee('Google Calendar')
            ->assertSee('Calendar sync setup')
            ->assertSee('data-connector-open="google-analytics-dialog"', false)
            ->assertSee('data-connector-open="hubspot-dialog"', false)
            ->assertSee('data-nav-group="Integration &amp; API Management"', false)
            ->assertSee('data-navigation-label="Status overview"', false)
            ->assertSee('data-navigation-label="Connector settings"', false)
            ->assertSee('data-navigation-label="Integration registry"', false)
            ->assertSee('data-navigation-label="API tokens"', false)
            ->assertSee('data-navigation-label="Health history"', false)
            ->assertSee('Configured')
            ->assertDontSee('ga-client-secret-test')
            ->assertDontSee('ga-refresh-token-test')
            ->assertDontSee('hubspot-client-secret-test')
            ->assertDontSee('hubspot-refresh-token-test')
            ->assertDontSee('Microsoft Webmaster');

        $statusUrl = route('integrations.sections', ['section' => 'status']);
        $this->actingAsVerified($this->integrationManager)
            ->get($statusUrl)
            ->assertOk()
            ->assertSee('Connector status')
            ->assertDontSee('data-connector-open="google-analytics-dialog"', false);

        $registryUrl = route('integrations.sections', ['section' => 'registry']);
        $this->actingAsVerified($this->integrationManager)
            ->get($registryUrl)
            ->assertOk()
            ->assertSee('Add registry entry')
            ->assertDontSee('Scoped API tokens')
            ->assertDontSee('Connectivity and API activity');

        $apiTokensUrl = route('integrations.sections', ['section' => 'api-tokens']);
        $this->actingAsVerified($this->integrationManager)
            ->get($apiTokensUrl)
            ->assertOk()
            ->assertSee('Scoped API tokens')
            ->assertDontSee('Add registry entry')
            ->assertDontSee('Connectivity and API activity')
            ->assertSee('class="sidebar-link is-submenu-link is-active" href="'.$apiTokensUrl.'"', false);

        $healthUrl = route('integrations.sections', ['section' => 'health']);
        $this->actingAsVerified($this->integrationManager)
            ->get($healthUrl)
            ->assertOk()
            ->assertSee('Connectivity and API activity')
            ->assertDontSee('Scoped API tokens')
            ->assertDontSee('Add registry entry');
    }

    public function test_category_permissions_limit_connector_visibility_and_allow_multiple_properties(): void
    {
        $analyticsViewer = $this->userFor($this->organization, 'Analytics Viewer', ['integrations.category.analytics.view']);
        HubSpotConnection::create([
            'organization_id' => $this->organization->id,
            'portal_id' => '7654321',
            'refresh_token' => 'private-hubspot-refresh-token',
        ]);

        $this->actingAsVerified($analyticsViewer)
            ->get(route('integrations.index'))
            ->assertOk()
            ->assertSee('data-navigation-label="Connector settings"', false)
            ->assertDontSee('data-navigation-label="Integration registry"', false)
            ->assertDontSee('data-navigation-label="API tokens"', false)
            ->assertDontSee('data-navigation-label="Health history"', false);

        $this->actingAsVerified($analyticsViewer)
            ->get(route('integrations.sections', ['section' => 'registry']))
            ->assertForbidden();

        $this->actingAsVerified($analyticsViewer)
            ->get(route('integrations.index'))
            ->assertOk()
            ->assertSee('Analytics & Reporting')
            ->assertDontSee('Facebook Lead Ads')
            ->assertDontSee('HubSpot CRM')
            ->assertDontSee('private-hubspot-refresh-token');

        $this->actingAsVerified($analyticsViewer)
            ->put(route('integrations.google-analytics.connection.update'), ['property_id' => '111222333'])
            ->assertForbidden();
        $this->actingAsVerified($analyticsViewer)
            ->post(route('integrations.hubspot.connect'))
            ->assertForbidden();

        $this->actingAsVerified($this->integrationManager)
            ->put(route('integrations.google-analytics.connection.update'), ['property_id' => '111222333'])
            ->assertRedirect();
        $this->actingAsVerified($this->integrationManager)
            ->put(route('integrations.google-analytics.connection.update'), ['property_id' => '444555666'])
            ->assertRedirect();

        $this->assertSame(
            2,
            GoogleAnalyticsConnection::query()->where('organization_id', $this->organization->id)->count()
        );
    }

    public function test_a_google_analytics_property_cannot_be_mapped_by_two_organizations(): void
    {
        $other = Organization::create(['name' => 'Other Enterprise', 'code' => 'OTH']);
        GoogleAnalyticsConnection::create([
            'organization_id' => $other->id,
            'property_id' => '987654321',
        ]);

        $this->actingAsVerified($this->integrationManager)
            ->put(route('integrations.google-analytics.connection.update'), ['property_id' => '987654321'])
            ->assertSessionHasErrors('google_analytics');

        $this->assertSame(0, GoogleAnalyticsConnection::query()->where('organization_id', $this->organization->id)->count());
    }

    public function test_google_analytics_connection_can_be_disabled_and_reenabled_without_deleting_it(): void
    {
        Http::fake();
        GoogleAnalyticsAppSettings::create([
            'id' => 1,
            'client_id' => 'ga-client-id-test',
            'client_secret' => 'ga-client-secret-test',
        ]);
        $connection = GoogleAnalyticsConnection::create([
            'organization_id' => $this->organization->id,
            'property_id' => '123456789',
            'refresh_token' => 'ga-refresh-token-test',
        ]);
        $statusUrl = route('integrations.connections.status', ['provider' => 'google_analytics', 'connectionId' => $connection->id]);

        $this->actingAsVerified($this->integrationManager)->put($statusUrl)->assertRedirect();

        $this->assertFalse($connection->fresh()->is_active);
        $this->assertDatabaseHas('google_analytics_connections', ['id' => $connection->id, 'property_id' => '123456789']);
        $this->assertSame('ga-refresh-token-test', $connection->fresh()->refresh_token);

        $this->actingAsVerified($this->integrationManager)
            ->get(route('integrations.sections', ['section' => 'connectors']))
            ->assertOk()
            ->assertSee('GA4 Property 123456789')
            ->assertSee('Disabled')
            ->assertSee('Enable connection');

        $this->actingAsVerified($this->integrationManager)
            ->post(route('integrations.google-analytics.report', $connection->id))
            ->assertStatus(422);

        $result = app(GoogleAnalyticsSyncService::class)->syncOrganization($this->organization->id);
        $this->assertSame(0, $result['synced']);
        $this->assertSame([], $result['failed']);
        Http::assertNothingSent();

        $this->actingAsVerified($this->integrationManager)->put($statusUrl)->assertRedirect();
        $this->assertTrue($connection->fresh()->is_active);
    }

    public function test_hubspot_connection_can_be_disabled_without_deleting_it_and_blocks_imports(): void
    {
        Http::fake();
        HubSpotAppSettings::create([
            'id' => 1,
            'client_id' => 'hubspot-client-id-test',
            'client_secret' => 'hubspot-client-secret-test',
        ]);
        $connection = HubSpotConnection::create([
            'organization_id' => $this->organization->id,
            'portal_id' => '1234567',
            'refresh_token' => 'hubspot-refresh-token-test',
        ]);
        $statusUrl = route('integrations.connections.status', ['provider' => 'hubspot', 'connectionId' => $connection->id]);

        $this->actingAsVerified($this->integrationManager)->put($statusUrl)->assertRedirect();
        $this->assertFalse($connection->fresh()->is_active);
        $this->assertDatabaseHas('hubspot_connections', ['id' => $connection->id, 'portal_id' => '1234567']);

        $this->actingAsVerified($this->integrationManager)
            ->post(route('integrations.hubspot.import', $connection->id))
            ->assertStatus(422);

        $this->actingAsVerified($this->integrationManager)
            ->get(route('integrations.sections', ['section' => 'connectors']))
            ->assertOk()
            ->assertSee('HubSpot account 1234567')
            ->assertSee('Enable connection');

        $this->actingAsVerified($this->integrationManager)->put($statusUrl)->assertRedirect();
        $this->assertTrue($connection->fresh()->is_active);
    }

    public function test_view_only_permissions_and_other_organizations_cannot_change_a_connection_state(): void
    {
        $analyticsViewer = $this->userFor($this->organization, 'Analytics Viewer', ['integrations.category.analytics.view']);
        $connection = GoogleAnalyticsConnection::create([
            'organization_id' => $this->organization->id,
            'property_id' => '555666777',
            'refresh_token' => 'ga-refresh-token-test',
        ]);
        $statusUrl = route('integrations.connections.status', ['provider' => 'google_analytics', 'connectionId' => $connection->id]);

        $this->actingAsVerified($analyticsViewer)->put($statusUrl)->assertForbidden();
        $this->assertTrue($connection->fresh()->is_active);

        $otherOrganization = Organization::create(['name' => 'Other Organization', 'code' => 'OTHER']);
        $foreignConnection = GoogleAnalyticsConnection::create([
            'organization_id' => $otherOrganization->id,
            'property_id' => '888999000',
            'refresh_token' => 'other-refresh-token-test',
        ]);

        $this->actingAsVerified($this->integrationManager)
            ->put(route('integrations.connections.status', ['provider' => 'google_analytics', 'connectionId' => $foreignConnection->id]))
            ->assertNotFound();
        $this->assertTrue($foreignConnection->fresh()->is_active);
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
