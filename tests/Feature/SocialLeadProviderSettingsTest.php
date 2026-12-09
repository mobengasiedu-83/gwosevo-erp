<?php

namespace Tests\Feature;

use App\Models\LinkedInLeadAppSettings;
use App\Models\LinkedInLeadSettings;
use App\Models\GoogleAdsLeadSettings;
use App\Models\Organization;
use App\Models\SnapchatLeadSettings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SocialLeadProviderSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $socialManager;

    protected function setUp(): void
    {
        parent::setUp();
        URL::forceScheme('https');

        Permission::create(['name' => 'social.settings.manage', 'guard_name' => 'web']);
        Permission::create(['name' => 'social.view', 'guard_name' => 'web']);
        Permission::create(['name' => 'integrations.view', 'guard_name' => 'web']);

        $this->organization = Organization::create(['name' => 'GWO SEVO', 'code' => 'GWO']);
        $role = Role::create(['name' => 'Social Media Manager', 'guard_name' => 'web']);
        $role->givePermissionTo(['social.settings.manage', 'social.view']);

        $this->socialManager = User::factory()->create([
            'status' => 'active',
            'active_organization_id' => $this->organization->id,
        ]);
        $this->socialManager->organizations()->attach($this->organization->id, ['scope' => 'organization']);
        $this->socialManager->assignRole($role);
    }

    public function test_linkedin_settings_create_a_signed_lead_notification_subscription(): void
    {
        LinkedInLeadAppSettings::create(['id' => 1, 'app_secret' => 'linkedin-client-secret-test']);
        Http::fake([
            'https://api.linkedin.com/rest/leadNotifications' => Http::response([], 201, ['x-restli-id' => 'subscription-987']),
        ]);

        $this->actingAsVerified($this->socialManager)->put(route('social.settings.linkedin-leads.update'), [
            'access_token' => 'linkedin-access-token-test',
            'owner_urn' => 'urn:li:sponsoredAccount:123456',
        ])->assertRedirect();

        $settings = LinkedInLeadSettings::query()->where('organization_id', $this->organization->id)->firstOrFail();
        $this->assertSame('subscription-987', $settings->subscription_id);
        $this->assertSame('linkedin-access-token-test', $settings->access_token);
        $this->assertNotSame('linkedin-access-token-test', DB::table('linkedin_lead_settings')->where('id', $settings->id)->value('access_token'));
        $this->assertNotSame('linkedin-client-secret-test', DB::table('linkedin_lead_app_settings')->where('id', 1)->value('app_secret'));
        $this->assertNotSame($settings->webhook_key, DB::table('linkedin_lead_settings')->where('id', $settings->id)->value('webhook_key'));

        Http::assertSent(fn ($request) => $request->url() === 'https://api.linkedin.com/rest/leadNotifications'
            && $request->hasHeader('Authorization', 'Bearer linkedin-access-token-test')
            && $request['owner']['sponsoredAccount'] === 'urn:li:sponsoredAccount:123456'
            && $request['leadType'] === 'SPONSORED'
            && str_contains($request['webhook'], $settings->webhook_id));

        $this->actingAsVerified($this->socialManager)->put(route('social.settings.linkedin-leads.update'), [
            'access_token' => 'linkedin-access-token-second',
            'owner_urn' => 'urn:li:sponsoredAccount:654321',
        ])->assertRedirect();
        $this->assertSame(2, LinkedInLeadSettings::query()->where('organization_id', $this->organization->id)->count());
    }

    public function test_snapchat_settings_create_a_provider_webhook_and_store_its_hmac_secret_encrypted(): void
    {
        Http::fake([
            'https://adsapi.snapchat.com/v1/lead_gen/integrations/public_webhook' => Http::response([
                'webhookIntegrations' => [[
                    'subRequestStatus' => '200',
                    'webhookIntegration' => [
                        'integrationId' => 'snap-integration-123',
                        'hmacSecret' => 'snap-hmac-secret-test',
                        'formId' => 'form-456',
                        'adAccountId' => 'account-123',
                    ],
                ]],
            ]),
        ]);

        $this->actingAsVerified($this->socialManager)->put(route('social.settings.snapchat-leads.update'), [
            'access_token' => 'snapchat-access-token-test',
            'ad_account_id' => 'account-123',
            'form_id' => 'form-456',
            'form_name' => 'GWO Lead Form',
        ])->assertRedirect();

        $settings = SnapchatLeadSettings::query()->where('organization_id', $this->organization->id)->firstOrFail();
        $this->assertSame('snap-integration-123', $settings->integration_id);
        $this->assertSame('snap-hmac-secret-test', $settings->webhook_secret);
        $this->assertNotSame('snapchat-access-token-test', DB::table('snapchat_lead_settings')->where('id', $settings->id)->value('access_token'));
        $this->assertNotSame('snap-hmac-secret-test', DB::table('snapchat_lead_settings')->where('id', $settings->id)->value('webhook_secret'));

        Http::assertSent(fn ($request) => $request->url() === 'https://adsapi.snapchat.com/v1/lead_gen/integrations/public_webhook'
            && $request->hasHeader('Authorization', 'Bearer snapchat-access-token-test')
            && $request['webhook_integrations'][0]['form_id'] === 'form-456'
            && str_contains($request['webhook_integrations'][0]['webhook_url'], $settings->webhook_id));
    }

    public function test_snapchat_can_create_multiple_form_connections(): void
    {
        Http::fake(function ($request) {
            $form = $request['webhook_integrations'][0];

            return Http::response([
                'webhookIntegrations' => [[
                    'subRequestStatus' => '200',
                    'webhookIntegration' => [
                        'integrationId' => 'snap-integration-'.$form['form_id'],
                        'hmacSecret' => 'snap-secret-'.$form['form_id'],
                        'formId' => $form['form_id'],
                        'adAccountId' => str_contains($form['form_id'], 'two') ? 'account-two' : 'account-one',
                    ],
                ]],
            ]);
        });

        foreach ([
            ['access_token' => 'snap-token-one', 'ad_account_id' => 'account-one', 'form_id' => 'form-one', 'form_name' => 'First form'],
            ['access_token' => 'snap-token-two', 'ad_account_id' => 'account-two', 'form_id' => 'form-two', 'form_name' => 'Second form'],
        ] as $connection) {
            $this->actingAsVerified($this->socialManager)
                ->put(route('social.settings.snapchat-leads.update'), $connection)
                ->assertRedirect();
        }

        $this->assertSame(2, SnapchatLeadSettings::query()->where('organization_id', $this->organization->id)->count());
    }

    public function test_social_managers_can_configure_all_lead_connectors_from_integrations(): void
    {
        LinkedInLeadAppSettings::create(['id' => 1, 'app_secret' => 'linkedin-client-secret-test']);

        $this->actingAsVerified($this->socialManager)
            ->get(route('integrations.sections', ['section' => 'connectors']))
            ->assertOk()
            ->assertSee('Facebook Lead Ads')
            ->assertSee('data-connector-open="facebook-connector-dialog"', false)
            ->assertSee('data-connector-open="google-ads-connector-dialog"', false)
            ->assertSee('data-connector-open="whatsapp-connector-dialog"', false)
            ->assertSee('data-connector-open="linkedin-connector-dialog"', false)
            ->assertSee('data-connector-open="snapchat-connector-dialog"', false)
            ->assertSee('id="facebook-connector-dialog"', false)
            ->assertSee('id="google-ads-connector-dialog"', false)
            ->assertSee('id="whatsapp-connector-dialog"', false)
            ->assertSee('id="linkedin-connector-dialog"', false)
            ->assertSee('id="snapchat-connector-dialog"', false)
            ->assertSee('Facebook Page ID')
            ->assertSee('Google Ads webhook key')
            ->assertSee('Phone Number ID')
            ->assertSee('LinkedIn Lead Sync access token')
            ->assertSee('Snapchat Ad Account ID');

        $this->get(route('social.settings'))->assertRedirect(route('integrations.sections', ['section' => 'connectors']));
    }

    public function test_linkedin_and_snapchat_status_cards_show_configured_state(): void
    {
        LinkedInLeadAppSettings::create(['id' => 1, 'app_secret' => 'linkedin-client-secret-test']);
        LinkedInLeadSettings::create([
            'organization_id' => $this->organization->id,
            'access_token' => 'linkedin-access-token-test',
            'owner_urn' => 'urn:li:sponsoredAccount:123456',
            'webhook_id' => '6189a6a9-6d51-49cd-bf06-84261d650801',
            'webhook_key' => 'linkedin-webhook-key-test',
            'subscription_id' => 'subscription-987',
        ]);
        SnapchatLeadSettings::create([
            'organization_id' => $this->organization->id,
            'access_token' => 'snapchat-access-token-test',
            'ad_account_id' => 'account-123',
            'form_id' => 'form-456',
            'form_name' => 'GWO Lead Form',
            'webhook_id' => '94c6d6bd-5938-46a2-88fa-e37df4e00131',
            'integration_id' => 'snap-integration-123',
            'webhook_secret' => 'snap-hmac-secret-test',
        ]);

        $this->actingAsVerified($this->socialManager)
            ->get(route('integrations.sections', ['section' => 'connectors']))
            ->assertOk()
            ->assertSee('LinkedIn Lead Gen Forms')
            ->assertSee('Snapchat Lead Ads')
            ->assertSee('Configured')
            ->assertSee('urn:li:sponsoredAccount:123456')
            ->assertSee('GWO Lead Form (form-456)')
            ->assertSee('Webhook configured');
    }

    public function test_multiple_google_ads_webhooks_can_be_managed_independently(): void
    {
        $this->actingAsVerified($this->socialManager)->put(route('social.settings.google-ads.update'), [
            'name' => 'Spring Campaign',
            'webhook_key' => 'google-ads-key-one',
        ])->assertRedirect();
        $this->actingAsVerified($this->socialManager)->put(route('social.settings.google-ads.update'), [
            'name' => 'Autumn Campaign',
            'webhook_key' => 'google-ads-key-two',
        ])->assertRedirect();

        $connections = GoogleAdsLeadSettings::query()->where('organization_id', $this->organization->id)->orderBy('name')->get();
        $this->assertCount(2, $connections);
        $this->assertNotSame($connections[0]->webhook_id, $connections[1]->webhook_id);
        $spring = $connections->firstWhere('name', 'Spring Campaign');
        $autumn = $connections->firstWhere('name', 'Autumn Campaign');
        $this->assertSame('google-ads-key-one', $spring->webhook_key);
        $this->assertSame('google-ads-key-two', $autumn->webhook_key);
        $this->actingAsVerified($this->socialManager)
            ->get(route('integrations.sections', ['section' => 'connectors']))
            ->assertOk()
            ->assertSee('Spring Campaign')
            ->assertSee('Autumn Campaign');

        $this->actingAsVerified($this->socialManager)
            ->delete(route('social.settings.google-ads.destroy', $spring->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('google_ads_lead_settings', ['id' => $spring->id]);
        $this->assertDatabaseHas('google_ads_lead_settings', ['id' => $autumn->id]);
    }

    public function test_multiple_linkedin_and_snapchat_connections_are_removed_by_connection_id(): void
    {
        $linkedinOne = LinkedInLeadSettings::create([
            'organization_id' => $this->organization->id,
            'access_token' => 'linkedin-token-one',
            'owner_urn' => 'urn:li:sponsoredAccount:111',
            'webhook_id' => '6189a6a9-6d51-49cd-bf06-84261d650801',
            'webhook_key' => 'linkedin-webhook-key-one',
        ]);
        $linkedinTwo = LinkedInLeadSettings::create([
            'organization_id' => $this->organization->id,
            'access_token' => 'linkedin-token-two',
            'owner_urn' => 'urn:li:sponsoredAccount:222',
            'webhook_id' => '6189a6a9-6d51-49cd-bf06-84261d650802',
            'webhook_key' => 'linkedin-webhook-key-two',
        ]);
        $snapchatOne = SnapchatLeadSettings::create([
            'organization_id' => $this->organization->id,
            'access_token' => 'snapchat-token-one',
            'ad_account_id' => 'account-111',
            'form_id' => 'form-111',
            'form_name' => 'First form',
            'webhook_id' => '94c6d6bd-5938-46a2-88fa-e37df4e00131',
        ]);
        $snapchatTwo = SnapchatLeadSettings::create([
            'organization_id' => $this->organization->id,
            'access_token' => 'snapchat-token-two',
            'ad_account_id' => 'account-222',
            'form_id' => 'form-222',
            'form_name' => 'Second form',
            'webhook_id' => '94c6d6bd-5938-46a2-88fa-e37df4e00132',
        ]);

        $this->actingAsVerified($this->socialManager)
            ->delete(route('social.settings.linkedin-leads.destroy', $linkedinOne->id))
            ->assertRedirect();
        $this->actingAsVerified($this->socialManager)
            ->delete(route('social.settings.snapchat-leads.destroy', $snapchatOne->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('linkedin_lead_settings', ['id' => $linkedinOne->id]);
        $this->assertDatabaseHas('linkedin_lead_settings', ['id' => $linkedinTwo->id]);
        $this->assertDatabaseMissing('snapchat_lead_settings', ['id' => $snapchatOne->id]);
        $this->assertDatabaseHas('snapchat_lead_settings', ['id' => $snapchatTwo->id]);
    }

    public function test_lead_capture_connections_can_be_disabled_and_reenabled_without_deleting_them(): void
    {
        $googleAds = GoogleAdsLeadSettings::create([
            'organization_id' => $this->organization->id,
            'name' => 'Spring Campaign',
            'webhook_id' => '0f5f5ee4-6a63-4a0e-9f47-9d5f2f5f0b11',
            'webhook_key' => 'google-ads-key-one',
        ]);
        $snapchat = SnapchatLeadSettings::create([
            'organization_id' => $this->organization->id,
            'access_token' => 'snapchat-access-token-test',
            'ad_account_id' => 'account-123',
            'form_id' => 'form-456',
            'form_name' => 'GWO Lead Form',
            'webhook_id' => '94c6d6bd-5938-46a2-88fa-e37df4e00131',
        ]);
        $googleAdsStatus = route('integrations.connections.status', ['provider' => 'google_ads_lead_forms', 'connectionId' => $googleAds->id]);
        $snapchatStatus = route('integrations.connections.status', ['provider' => 'snapchat_lead_ads', 'connectionId' => $snapchat->id]);

        $this->actingAsVerified($this->socialManager)->put($googleAdsStatus)->assertRedirect();
        $this->actingAsVerified($this->socialManager)->put($snapchatStatus)->assertRedirect();

        $this->assertFalse($googleAds->fresh()->is_active);
        $this->assertFalse($snapchat->fresh()->is_active);
        $this->assertDatabaseHas('google_ads_lead_settings', ['id' => $googleAds->id, 'name' => 'Spring Campaign']);
        $this->assertDatabaseHas('snapchat_lead_settings', ['id' => $snapchat->id, 'form_id' => 'form-456']);
        $this->assertSame('google-ads-key-one', $googleAds->fresh()->webhook_key);

        $this->actingAsVerified($this->socialManager)
            ->get(route('integrations.sections', ['section' => 'connectors']))
            ->assertOk()
            ->assertSee('Spring Campaign')
            ->assertSee('Disabled')
            ->assertSee('Enable connection');

        $this->actingAsVerified($this->socialManager)->put($googleAdsStatus)->assertRedirect();
        $this->actingAsVerified($this->socialManager)->put($snapchatStatus)->assertRedirect();

        $this->assertTrue($googleAds->fresh()->is_active);
        $this->assertTrue($snapchat->fresh()->is_active);
    }

    public function test_roles_without_manage_access_cannot_disable_a_lead_capture_connection(): void
    {
        $googleAds = GoogleAdsLeadSettings::create([
            'organization_id' => $this->organization->id,
            'name' => 'Autumn Campaign',
            'webhook_id' => '2a7f5ee4-6a63-4a0e-9f47-9d5f2f5f0b22',
            'webhook_key' => 'google-ads-key-two',
        ]);
        $viewerRole = Role::create(['name' => 'Integration Viewer', 'guard_name' => 'web']);
        $viewerRole->givePermissionTo('integrations.view');
        $viewer = User::factory()->create([
            'status' => 'active',
            'active_organization_id' => $this->organization->id,
        ]);
        $viewer->organizations()->attach($this->organization->id, ['scope' => 'organization']);
        $viewer->assignRole($viewerRole);

        $this->actingAsVerified($viewer)
            ->put(route('integrations.connections.status', ['provider' => 'google_ads_lead_forms', 'connectionId' => $googleAds->id]))
            ->assertForbidden();

        $this->assertTrue($googleAds->fresh()->is_active);
    }
}
