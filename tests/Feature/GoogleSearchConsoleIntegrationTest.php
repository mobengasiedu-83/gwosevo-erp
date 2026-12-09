<?php

namespace Tests\Feature;

use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleSearchConsoleSite;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class GoogleSearchConsoleIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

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
        ] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->organization = Organization::create(['name' => 'GWO SEVO', 'code' => 'GWO']);
        $this->integrationManager = $this->userFor($this->organization, 'Integration Manager', [
            'integrations.view',
            'integrations.manage',
        ]);
    }

    public function test_search_console_properties_are_validated_scoped_to_the_organization_and_never_expose_tokens(): void
    {
        $connectorsUrl = route('integrations.sections', ['section' => 'connectors']);

        $this->actingAsVerified($this->integrationManager)
            ->from($connectorsUrl)
            ->put(route('integrations.google-search-console.site.store'), ['site_url' => 'sc-domain:example.com', 'product_name' => 'Corporate website'])
            ->assertRedirect($connectorsUrl)
            ->assertSessionHasNoErrors();

        $this->actingAsVerified($this->integrationManager)
            ->from($connectorsUrl)
            ->put(route('integrations.google-search-console.site.store'), ['site_url' => 'https://www.example.com/'])
            ->assertRedirect($connectorsUrl)
            ->assertSessionHasNoErrors();

        $this->assertSame(
            ['https://www.example.com/', 'sc-domain:example.com'],
            GoogleSearchConsoleSite::query()->where('organization_id', $this->organization->id)->orderBy('site_url')->pluck('site_url')->all()
        );

        $this->actingAsVerified($this->integrationManager)
            ->from($connectorsUrl)
            ->put(route('integrations.google-search-console.site.store'), ['site_url' => 'sc-domain:example.com'])
            ->assertRedirect($connectorsUrl);
        $this->assertSame(2, GoogleSearchConsoleSite::query()->where('organization_id', $this->organization->id)->count());

        $this->actingAsVerified($this->integrationManager)
            ->from($connectorsUrl)
            ->put(route('integrations.google-search-console.site.store'), ['site_url' => 'example.com'])
            ->assertRedirect($connectorsUrl)
            ->assertSessionHasErrors('site_url');
        $this->assertSame(2, GoogleSearchConsoleSite::query()->where('organization_id', $this->organization->id)->count());

        $analyticsViewer = $this->userFor($this->organization, 'Analytics Viewer', ['integrations.category.analytics.view']);
        $this->actingAsVerified($analyticsViewer)
            ->put(route('integrations.google-search-console.site.store'), ['site_url' => 'sc-domain:viewer.example'])
            ->assertForbidden();

        $site = GoogleSearchConsoleSite::query()->where('site_url', 'sc-domain:example.com')->firstOrFail();
        $site->forceFill(['refresh_token' => 'gsc-refresh-token-test'])->save();

        $this->actingAsVerified($analyticsViewer)
            ->get($connectorsUrl)
            ->assertOk()
            ->assertSee('Google Search Console')
            ->assertSee('data-connector-open="google-search-console-dialog"', false)
            ->assertSee('sc-domain:example.com')
            ->assertSee('Access has not been verified yet.')
            ->assertDontSee('gsc-refresh-token-test')
            ->assertDontSee('Add a Search Console property');

        $otherOrganization = Organization::create(['name' => 'Other Organization', 'code' => 'OTHER']);
        $foreignSite = GoogleSearchConsoleSite::create([
            'organization_id' => $otherOrganization->id,
            'site_url' => 'sc-domain:other.example',
            'refresh_token' => 'other-refresh-token-test',
        ]);
        $this->actingAsVerified($this->integrationManager)
            ->delete(route('integrations.google-search-console.disconnect', $foreignSite->id))
            ->assertNotFound();
        $this->assertDatabaseHas('google_search_console_sites', ['id' => $foreignSite->id]);
        $this->assertDatabaseMissing('google_search_console_sites', ['organization_id' => $this->organization->id, 'site_url' => 'sc-domain:viewer.example']);
    }

    public function test_oauth_callback_stores_an_encrypted_refresh_token_and_verifies_property_access(): void
    {
        GoogleAnalyticsAppSettings::create([
            'id' => 1,
            'client_id' => 'shared-google-client-id',
            'client_secret' => 'shared-google-client-secret',
        ]);
        $site = GoogleSearchConsoleSite::create([
            'organization_id' => $this->organization->id,
            'site_url' => 'sc-domain:example.com',
        ]);
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'gsc-access-token-test', 'refresh_token' => 'gsc-refresh-token-test']),
            'https://www.googleapis.com/webmasters/v3/sites/*' => Http::response(['rows' => [['clicks' => 4.0, 'impressions' => 120.0]]]),
            'https://www.googleapis.com/webmasters/v3/sites' => Http::response(['siteEntry' => [['siteUrl' => 'sc-domain:example.com', 'permissionLevel' => 'siteFullUser']]]),
        ]);

        $this->actingAsVerified($this->integrationManager)
            ->post(route('integrations.google-search-console.connect'), ['site_id' => $site->id])
            ->assertRedirect()
            ->assertRedirectContains('accounts.google.com');
        $state = session('integrations.google_search_console.oauth.state');
        $this->assertIsString($state);

        $this->get(route('integrations.google-search-console.callback', ['state' => $state, 'code' => 'gsc-oauth-code']))
            ->assertRedirect(route('integrations.sections', ['section' => 'connectors']))
            ->assertSessionHas('success');

        $site->refresh();
        $this->assertSame('gsc-refresh-token-test', $site->refresh_token);
        $this->assertNotSame('gsc-refresh-token-test', DB::table('google_search_console_sites')->where('id', $site->id)->value('refresh_token'));
        $this->assertNotNull($site->connected_at);
        $this->assertNotNull($site->last_checked_at);
        $this->assertNull($site->last_error);

        Http::assertSent(fn ($request) => $request->url() === 'https://oauth2.googleapis.com/token'
            && $request['grant_type'] === 'authorization_code'
            && $request['redirect_uri'] === route('integrations.google-search-console.callback'));
        Http::assertSent(fn ($request) => $request->method() === 'GET'
            && $request->url() === 'https://www.googleapis.com/webmasters/v3/sites'
            && $request->hasHeader('Authorization', 'Bearer gsc-access-token-test'));
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_contains($request->url(), '/searchAnalytics/query')
            && $request->hasHeader('Authorization', 'Bearer gsc-access-token-test'));

        $this->actingAsVerified($this->integrationManager)
            ->get(route('integrations.sections', ['section' => 'connectors']))
            ->assertOk()
            ->assertSee('Google account connected')
            ->assertSee('Access verified');
    }

    public function test_connect_and_verify_guard_shared_app_settings_and_record_provider_failures(): void
    {
        $site = GoogleSearchConsoleSite::create([
            'organization_id' => $this->organization->id,
            'site_url' => 'https://www.example.com/',
        ]);

        $this->actingAsVerified($this->integrationManager)
            ->post(route('integrations.google-search-console.connect'), ['site_id' => $site->id])
            ->assertStatus(422);

        GoogleAnalyticsAppSettings::create([
            'id' => 1,
            'client_id' => 'shared-google-client-id',
            'client_secret' => 'shared-google-client-secret',
        ]);

        $this->actingAsVerified($this->integrationManager)
            ->post(route('integrations.google-search-console.verify', $site->id))
            ->assertStatus(422);

        $site->forceFill(['refresh_token' => 'gsc-refresh-token-test', 'is_active' => false])->save();
        $this->actingAsVerified($this->integrationManager)
            ->post(route('integrations.google-search-console.verify', $site->id))
            ->assertStatus(422);

        $site->forceFill(['is_active' => true])->save();
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'gsc-access-token-test']),
            'https://www.googleapis.com/webmasters/v3/sites' => Http::response(['error' => ['code' => 403, 'message' => 'Forbidden']], 403),
        ]);
        $connectorsUrl = route('integrations.sections', ['section' => 'connectors']);

        $this->actingAsVerified($this->integrationManager)
            ->from($connectorsUrl)
            ->post(route('integrations.google-search-console.verify', $site->id))
            ->assertRedirect($connectorsUrl)
            ->assertSessionHasErrors('google_search_console');

        $site->refresh();
        $this->assertSame('Google Search Console site listing failed (HTTP 403).', $site->last_error);
        $this->assertNotNull($site->last_checked_at);

        $this->actingAsVerified($this->integrationManager)
            ->get($connectorsUrl)
            ->assertOk()
            ->assertSee('Access could not be verified')
            ->assertDontSee('gsc-refresh-token-test');
    }

    public function test_search_console_connection_can_be_disabled_and_reenabled_without_deleting_it(): void
    {
        $site = GoogleSearchConsoleSite::create([
            'organization_id' => $this->organization->id,
            'site_url' => 'sc-domain:example.com',
            'refresh_token' => 'gsc-refresh-token-test',
        ]);
        $statusUrl = route('integrations.connections.status', ['provider' => 'google_search_console', 'connectionId' => $site->id]);

        $this->actingAsVerified($this->integrationManager)->put($statusUrl)->assertRedirect();
        $this->assertFalse($site->fresh()->is_active);
        $this->assertDatabaseHas('google_search_console_sites', ['id' => $site->id, 'site_url' => 'sc-domain:example.com']);
        $this->assertSame('gsc-refresh-token-test', $site->fresh()->refresh_token);

        $this->actingAsVerified($this->integrationManager)
            ->get(route('integrations.sections', ['section' => 'connectors']))
            ->assertOk()
            ->assertSee('sc-domain:example.com')
            ->assertSee('Disabled')
            ->assertSee('Enable connection');

        $this->actingAsVerified($this->integrationManager)->put($statusUrl)->assertRedirect();
        $this->assertTrue($site->fresh()->is_active);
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
