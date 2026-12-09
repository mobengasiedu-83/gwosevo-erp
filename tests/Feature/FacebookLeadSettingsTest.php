<?php

namespace Tests\Feature;

use App\Models\FacebookLeadPage;
use App\Models\FacebookLeadSettings;
use App\Models\GoogleAdsLeadSettings;
use App\Models\Organization;
use App\Models\User;
use App\Models\WhatsAppBusinessNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FacebookLeadSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private Organization $otherOrganization;

    private User $administrator;

    private User $socialManager;

    protected function setUp(): void
    {
        parent::setUp();

        Permission::create(['name' => 'social.settings.manage', 'guard_name' => 'web']);
        Permission::create(['name' => 'social.view', 'guard_name' => 'web']);

        $this->organization = Organization::create(['name' => 'GWO SEVO', 'code' => 'GWO']);
        $this->otherOrganization = Organization::create(['name' => 'Other Organization', 'code' => 'OTHER']);
        $this->administrator = $this->userFor($this->organization, 'Administrator');
        $this->socialManager = $this->userFor($this->organization, 'Social Media Manager', [
            'social.settings.manage',
            'social.view',
        ]);
    }

    public function test_administrator_saves_shared_meta_credentials_encrypted(): void
    {
        $this->actingAsVerified($this->administrator)->put(route('social.settings.facebook-app.update'), [
            'app_id' => '1234567890',
            'app_secret' => 'meta-app-secret-test',
            'webhook_verify_token' => 'verify-token-test',
            'graph_api_version' => 'v25.0',
        ])->assertRedirect();

        $stored = DB::table('facebook_lead_settings')->where('id', 1)->first();
        $this->assertSame('1234567890', $stored->app_id);
        $this->assertNotSame('meta-app-secret-test', $stored->app_secret);
        $this->assertNotSame('verify-token-test', $stored->webhook_verify_token);
        $this->assertSame('meta-app-secret-test', FacebookLeadSettings::findOrFail(1)->app_secret);

        $this->get(route('social.settings'))->assertRedirect(route('integrations.sections', ['section' => 'connectors']));
        $this->get(route('integrations.sections', ['section' => 'connectors']))->assertOk()
            ->assertSee('Connect Facebook and fetch Pages')
            ->assertSee('Google Ads Lead Forms')
            ->assertSee('WhatsApp Business')
            ->assertDontSee('meta-app-secret-test')
            ->assertDontSee('verify-token-test');
    }

    public function test_social_manager_stores_an_encrypted_page_only_for_the_active_organization(): void
    {
        FacebookLeadSettings::create([
            'id' => 1,
            'app_secret' => 'meta-app-secret-test',
            'webhook_verify_token' => 'verify-token-test',
            'graph_api_version' => 'v25.0',
        ]);

        $this->actingAsVerified($this->socialManager)->post(route('social.settings.facebook-pages.store'), [
            'page_id' => '123456789',
            'page_name' => 'GWO SEVO Facebook',
            'access_token' => 'page-access-secret-test',
        ])->assertRedirect();

        $page = FacebookLeadPage::where('page_id', '123456789')->firstOrFail();
        $this->assertSame($this->organization->id, $page->organization_id);
        $this->assertNotSame('page-access-secret-test', DB::table('facebook_lead_pages')->where('id', $page->id)->value('access_token'));

        $this->get(route('social.settings'))->assertRedirect(route('integrations.sections', ['section' => 'connectors']));
        $this->get(route('integrations.sections', ['section' => 'connectors']))->assertOk()
            ->assertDontSee('meta-app-secret-test')
            ->assertDontSee('verify-token-test')
            ->assertDontSee('page-access-secret-test');
    }

    public function test_social_manager_can_fetch_and_select_a_facebook_page_via_oauth(): void
    {
        FacebookLeadSettings::create([
            'id' => 1,
            'app_id' => '1234567890',
            'app_secret' => 'meta-app-secret-test',
            'webhook_verify_token' => 'verify-token-test',
            'graph_api_version' => 'v25.0',
        ]);
        Http::fake([
            'https://graph.facebook.com/v25.0/oauth/access_token' => Http::response(['access_token' => 'user-token-test']),
            'https://graph.facebook.com/v25.0/me/accounts*' => Http::response([
                'data' => [['id' => '445566', 'name' => 'GWO SEVO Page', 'access_token' => 'page-token-test']],
            ]),
        ]);

        $connect = $this->actingAsVerified($this->socialManager)
            ->get(route('social.settings.facebook-pages.oauth-start'));
        $connect->assertRedirect();
        $this->assertStringContainsString('pages_show_list%2Cleads_retrieval', $connect->headers->get('Location'));
        $state = session('social.facebook_oauth.state');
        $this->assertIsString($state);

        $this->get(route('social.settings.facebook-pages.oauth-callback', ['state' => $state, 'code' => 'oauth-code']))
            ->assertRedirect(route('integrations.sections', ['section' => 'connectors']));
        $this->get(route('integrations.sections', ['section' => 'connectors']))->assertOk()
            ->assertSee('GWO SEVO Page (445566)')
            ->assertDontSee('page-token-test');

        $this->post(route('social.settings.facebook-pages.oauth-store'), ['page_id' => '445566'])
            ->assertRedirect(route('integrations.sections', ['section' => 'connectors']));

        $page = FacebookLeadPage::where('page_id', '445566')->firstOrFail();
        $this->assertSame($this->organization->id, $page->organization_id);
        $this->assertSame('GWO SEVO Page', $page->page_name);
        $this->assertSame('page-token-test', $page->access_token);
        $this->assertNotSame('page-token-test', DB::table('facebook_lead_pages')->where('id', $page->id)->value('access_token'));
        Http::assertSent(fn ($request) => $request->url() === 'https://graph.facebook.com/v25.0/oauth/access_token'
            && $request['client_secret'] === 'meta-app-secret-test');
        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://graph.facebook.com/v25.0/me/accounts?')
            && $request->hasHeader('Authorization', 'Bearer user-token-test'));
    }

    public function test_page_access_credential_is_not_flashed_after_validation_failure(): void
    {
        $this->actingAsVerified($this->socialManager)
            ->from(route('social.settings'))
            ->post(route('social.settings.facebook-pages.store'), [
                'page_id' => 'not-a-page-id',
                'page_name' => 'GWO SEVO Facebook',
                'access_token' => 'page-access-secret-test',
            ])
            ->assertRedirect(route('social.settings'))
            ->assertSessionHasErrors('page_id');

        $this->assertArrayNotHasKey('access_token', session()->get('_old_input', []));
    }

    public function test_social_manager_cannot_change_shared_credentials_or_remove_another_organizations_page(): void
    {
        FacebookLeadSettings::create([
            'id' => 1,
            'app_secret' => 'meta-app-secret-test',
            'webhook_verify_token' => 'verify-token-test',
            'graph_api_version' => 'v25.0',
        ]);
        $page = FacebookLeadPage::create([
            'organization_id' => $this->otherOrganization->id,
            'page_id' => '987654321',
            'page_name' => 'Other Page',
            'access_token' => 'other-page-secret-test',
        ]);

        $this->actingAsVerified($this->socialManager)->put(route('social.settings.facebook-app.update'), [
            'app_secret' => 'replacement-secret',
            'webhook_verify_token' => 'replacement-verify',
            'graph_api_version' => 'v25.0',
        ])->assertForbidden();

        $this->delete(route('social.settings.facebook-pages.destroy', $page->id))->assertNotFound();
        $this->assertSame('meta-app-secret-test', FacebookLeadSettings::findOrFail(1)->app_secret);
        $this->assertDatabaseHas('facebook_lead_pages', ['id' => $page->id]);
    }

    public function test_social_manager_can_configure_organization_google_ads_and_whatsapp_lead_capture(): void
    {
        $this->actingAsVerified($this->socialManager)
            ->put(route('social.settings.google-ads.update'), [
                'webhook_key' => 'google-ads-key-test',
            ])->assertRedirect();

        $googleSettings = GoogleAdsLeadSettings::query()->where('organization_id', $this->organization->id)->firstOrFail();
        $this->assertSame('google-ads-key-test', $googleSettings->webhook_key);
        $this->assertNotSame('google-ads-key-test', DB::table('google_ads_lead_settings')->where('id', $googleSettings->id)->value('webhook_key'));

        $this->post(route('social.settings.whatsapp-business.numbers.store'), [
            'business_account_id' => '102290129340398',
            'phone_number_id' => '106540352242922',
            'display_phone_number' => '+15550783881',
        ])->assertRedirect();

        $number = WhatsAppBusinessNumber::query()->where('phone_number_id', '106540352242922')->firstOrFail();
        $this->assertSame($this->organization->id, $number->organization_id);
        $this->get(route('integrations.sections', ['section' => 'connectors']))->assertOk()
            ->assertSee(route('api.webhooks.google-ads.leads.receive', ['webhookId' => $googleSettings->webhook_id]))
            ->assertSee('106540352242922')
            ->assertDontSee('google-ads-key-test');
    }

    public function test_facebook_lead_ads_appears_in_integrations_and_supports_a_read_only_status_check(): void
    {
        FacebookLeadSettings::create([
            'id' => 1,
            'app_secret' => 'meta-app-secret-test',
            'webhook_verify_token' => 'verify-token-test',
            'graph_api_version' => 'v25.0',
        ]);
        FacebookLeadPage::create([
            'organization_id' => $this->organization->id,
            'page_id' => '123456789',
            'page_name' => 'GWO SEVO Facebook',
            'access_token' => 'page-access-secret-test',
        ]);
        GoogleAdsLeadSettings::create([
            'organization_id' => $this->organization->id,
            'webhook_id' => '7f0f1129-fd1f-4729-a3a6-c0b6d2666b6d',
            'webhook_key' => 'google-webhook-key-test',
        ]);
        WhatsAppBusinessNumber::create([
            'organization_id' => $this->organization->id,
            'phone_number_id' => '106540352242922',
        ]);
        Http::fake([
            'https://graph.facebook.com/v25.0/me*' => Http::response(['id' => '123456789', 'name' => 'GWO SEVO Facebook']),
        ]);

        $this->actingAsVerified($this->administrator)
            ->get(route('integrations.index'))
            ->assertOk()
            ->assertSee('Facebook Lead Ads')
            ->assertSee('Google Ads Lead Forms')
            ->assertSee('WhatsApp Business')
            ->assertSee('1 active Page mapping(s) for this organization');

        $this->post(route('integrations.health'), ['provider' => 'facebook_lead_ads'])->assertRedirect();

        $this->assertDatabaseHas('integration_health_logs', [
            'organization_id' => $this->organization->id,
            'provider' => 'facebook_lead_ads',
            'outcome' => 'available',
        ]);
        Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://graph.facebook.com/v25.0/me?')
            && $request->hasHeader('Authorization', 'Bearer page-access-secret-test'));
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
