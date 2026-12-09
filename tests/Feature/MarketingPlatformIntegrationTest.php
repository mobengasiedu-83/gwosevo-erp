<?php

namespace Tests\Feature;

use App\Domain\Integrations\MarketingPlatformCatalog;
use App\Models\MarketingPlatformConnection;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MarketingPlatformIntegrationTest extends TestCase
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
            'integrations.category.seo_insights.view',
            'integrations.category.seo_insights.manage',
            'integrations.category.advertising.view',
            'integrations.category.advertising.manage',
            'integrations.category.analytics.view',
            'integrations.category.analytics.manage',
            'integrations.category.social_analytics.view',
            'integrations.category.social_analytics.manage',
        ] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->organization = Organization::create(['name' => 'GWO SEVO', 'code' => 'GWO']);
        $this->integrationManager = $this->userFor($this->organization, 'Integration Manager', [
            'integrations.view',
            'integrations.manage',
        ]);
    }

    public function test_platform_connections_are_validated_encrypted_and_never_rendered_back(): void
    {
        $connectorsUrl = route('integrations.sections', ['section' => 'connectors']);
        $storeUrl = route('integrations.marketing-platforms.store');

        $this->actingAsVerified($this->integrationManager)
            ->from($connectorsUrl)
            ->put($storeUrl, ['provider' => 'semrush', 'account_identifier' => 'https://example.com', 'credentials' => ['api_key' => 'semrush-secret-test']])
            ->assertRedirect($connectorsUrl)
            ->assertSessionHasErrors('account_identifier');

        $this->actingAsVerified($this->integrationManager)
            ->from($connectorsUrl)
            ->put($storeUrl, ['provider' => 'semrush', 'account_identifier' => 'example.com'])
            ->assertRedirect($connectorsUrl)
            ->assertSessionHasErrors('credentials.api_key');

        $this->actingAsVerified($this->integrationManager)
            ->from($connectorsUrl)
            ->put($storeUrl, ['provider' => 'semrush', 'account_identifier' => 'Example.COM', 'label' => 'Corporate site', 'credentials' => ['api_key' => 'semrush-secret-test']])
            ->assertRedirect($connectorsUrl)
            ->assertSessionHasNoErrors();

        $connection = MarketingPlatformConnection::query()->where('provider', 'semrush')->firstOrFail();
        $this->assertSame('example.com', $connection->account_identifier);
        $this->assertSame('semrush-secret-test', $connection->credentials['api_key']);
        $this->assertNotSame('semrush-secret-test', DB::table('marketing_platform_connections')->where('id', $connection->id)->value('credentials'));

        $this->actingAsVerified($this->integrationManager)
            ->from($connectorsUrl)
            ->put($storeUrl, ['provider' => 'semrush', 'account_identifier' => 'example.com', 'credentials' => ['api_key' => 'another-key-test']])
            ->assertRedirect($connectorsUrl);
        $this->assertSame(1, MarketingPlatformConnection::query()->where('provider', 'semrush')->count());

        $advertisingViewer = $this->userFor($this->organization, 'Advertising Viewer', ['integrations.category.advertising.view']);
        $this->actingAsVerified($advertisingViewer)
            ->put($storeUrl, ['provider' => 'semrush', 'account_identifier' => 'other.example', 'credentials' => ['api_key' => 'viewer-key-test']])
            ->assertForbidden();

        $this->actingAsVerified($advertisingViewer)
            ->get($connectorsUrl)
            ->assertOk()
            ->assertSee('data-connector-open="platform-google-ads-dialog"', false)
            ->assertSee('data-connector-open="platform-meta-ads-dialog"', false)
            ->assertDontSee('data-connector-open="platform-semrush-dialog"', false)
            ->assertDontSee('data-connector-open="platform-matomo-dialog"', false)
            ->assertDontSee('semrush-secret-test');

        $this->actingAsVerified($this->integrationManager)
            ->get($connectorsUrl)
            ->assertOk()
            ->assertSee('data-connector-open="platform-semrush-dialog"', false)
            ->assertSee('data-connector-open="platform-bing-webmaster-dialog"', false)
            ->assertSee('id="platform-semrush-dialog"', false)
            ->assertDontSee('seo-insights-dialog')
            ->assertSee('Bing Webmaster Tools')
            ->assertSee('Chrome UX Report')
            ->assertSee('example.com')
            ->assertSee('Add Semrush connection')
            ->assertDontSee('semrush-secret-test');
    }

    public function test_web_performance_checks_read_figures_and_record_provider_failures(): void
    {
        $bing = $this->connection('bing_webmaster', 'https://www.example.com/', ['api_key' => 'bing-key-test']);
        $semrush = $this->connection('semrush', 'example.com', ['api_key' => 'semrush-key-test']);
        $pagespeed = $this->connection('google_pagespeed', 'https://www.example.com/', ['api_key' => 'pagespeed-key-test']);

        Http::fake([
            'https://ssl.bing.com/webmaster/api.svc/json/GetUserSites*' => Http::response(['d' => [['Url' => 'https://www.example.com']]]),
            'https://ssl.bing.com/webmaster/api.svc/json/GetRankAndTrafficStats*' => Http::response(['d' => [['Clicks' => 5, 'Impressions' => 120]]]),
            'https://api.semrush.com/*' => Http::response("Rank;Organic Keywords;Organic Traffic;Organic Cost\n12345;678;910;1112"),
            'https://www.googleapis.com/pagespeedonline/v5/runPagespeed*' => Http::response([
                'lighthouseResult' => [
                    'categories' => ['performance' => ['score' => 0.87]],
                    'audits' => ['largest-contentful-paint' => ['displayValue' => '2.1 s']],
                ],
            ]),
        ]);

        foreach ([$bing, $semrush, $pagespeed] as $connection) {
            $this->actingAsVerified($this->integrationManager)
                ->post(route('integrations.marketing-platforms.check', $connection->id))
                ->assertRedirect()
                ->assertSessionHasNoErrors();
        }

        $bing->refresh();
        $this->assertNull($bing->last_error);
        $this->assertNotNull($bing->last_checked_at);
        $this->assertSame('5', $bing->last_summary['figures']['Clicks · last 7 reported days']);

        $semrush->refresh();
        $this->assertSame('12345', $semrush->last_summary['figures']['Domain rank']);

        $pagespeed->refresh();
        $this->assertSame(87, $pagespeed->last_summary['figures']['Mobile performance score']);
    }

    public function test_provider_failures_are_recorded_without_exposing_credentials(): void
    {
        $semrush = $this->connection('semrush', 'example.com', ['api_key' => 'semrush-key-test']);
        Http::fake(['https://api.semrush.com/*' => Http::response('ERROR 50 :: NOTHING FOUND')]);
        $connectorsUrl = route('integrations.sections', ['section' => 'connectors']);

        $this->actingAsVerified($this->integrationManager)
            ->from($connectorsUrl)
            ->post(route('integrations.marketing-platforms.check', $semrush->id))
            ->assertRedirect($connectorsUrl)
            ->assertSessionHasErrors('semrush');

        $semrush->refresh();
        $this->assertSame('Semrush domain report read (provider code 50) failed.', $semrush->last_error);
        $this->assertNotNull($semrush->last_checked_at);

        $this->actingAsVerified($this->integrationManager)
            ->get($connectorsUrl)
            ->assertOk()
            ->assertSee('Semrush domain report read (provider code 50) failed.')
            ->assertDontSee('semrush-key-test');
    }

    public function test_advertising_checks_read_account_figures_including_the_signed_x_request(): void
    {
        $googleAds = $this->connection('google_ads', '1234567890', [
            'developer_token' => 'google-developer-token-test',
            'client_id' => 'google-client-id-test',
            'client_secret' => 'google-client-secret-test',
            'refresh_token' => 'google-refresh-token-test',
        ]);
        $meta = $this->connection('meta_ads', 'act_1234567890', ['access_token' => 'meta-token-test']);
        $x = $this->connection('x_ads', '18ce54d4x5', [
            'consumer_key' => 'x-consumer-key-test',
            'consumer_secret' => 'x-consumer-secret-test',
            'access_token' => 'x-access-token-test',
            'access_token_secret' => 'x-access-token-secret-test',
        ]);
        $snapchat = $this->connection('snapchat_ads', '8f0a1b2c-3d4e-5f60-7a8b-9c0d1e2f3a4b', ['access_token' => 'snap-token-test']);

        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'google-access-token-test']),
            'https://googleads.googleapis.com/v18/customers:listAccessibleCustomers' => Http::response(['resourceNames' => ['customers/1234567890']]),
            'https://googleads.googleapis.com/v18/customers/1234567890/googleAds:searchStream' => Http::response([[
                'results' => [['metrics' => ['clicks' => '12', 'impressions' => '340', 'costMicros' => '2500000', 'conversions' => 3.0]]],
            ]]),
            'https://graph.facebook.com/v21.0/act_1234567890/insights*' => Http::response(['data' => [[
                'spend' => '18.50', 'impressions' => '640', 'clicks' => '21',
                'actions' => [['action_type' => 'lead', 'value' => '4'], ['action_type' => 'link_click', 'value' => '21']],
            ]]]),
            'https://graph.facebook.com/v21.0/act_1234567890*' => Http::response(['name' => 'Main ad account', 'account_status' => 1, 'currency' => 'GBP']),
            'https://ads-api.x.com/12/accounts*' => Http::response(['data' => [['id' => '18ce54d4x5', 'name' => 'X ad account']]]),
            'https://adsapi.snapchat.com/v1/adaccounts/*' => Http::response(['adaccounts' => [['adaccount' => ['name' => 'Snap account', 'status' => 'ACTIVE', 'currency' => 'GBP']]]]),
        ]);

        foreach ([$googleAds, $meta, $x, $snapchat] as $connection) {
            $this->actingAsVerified($this->integrationManager)
                ->post(route('integrations.marketing-platforms.check', $connection->id))
                ->assertRedirect()
                ->assertSessionHasNoErrors();
        }

        $googleAds->refresh();
        $this->assertNull($googleAds->last_error);
        $this->assertSame('12', $googleAds->last_summary['figures']['Clicks · last 7 days']);
        $this->assertSame('2.50', $googleAds->last_summary['figures']['Cost · last 7 days (account currency)']);

        $meta->refresh();
        $this->assertSame('Main ad account', $meta->last_summary['figures']['Ad account']);
        $this->assertSame(4, $meta->last_summary['figures']['Leads · last 7 days']);

        $x->refresh();
        $this->assertSame('X ad account', $x->last_summary['figures']['Ad account']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'ads-api.x.com/12/accounts')
            && str_starts_with((string) ($request->header('Authorization')[0] ?? ''), 'OAuth ')
            && str_contains((string) ($request->header('Authorization')[0] ?? ''), 'oauth_signature='));

        $snapchat->refresh();
        $this->assertSame('Snap account', $snapchat->last_summary['figures']['Ad account']);
    }

    public function test_credentials_can_be_rotated_disabled_checked_and_removed_only_inside_the_organization(): void
    {
        $connection = $this->connection('moz', 'example.com', ['access_id' => 'moz-access-test', 'secret_key' => 'moz-secret-test']);
        $connectorsUrl = route('integrations.sections', ['section' => 'connectors']);
        $credentialsUrl = route('integrations.marketing-platforms.credentials.update', $connection->id);

        $this->actingAsVerified($this->integrationManager)
            ->from($connectorsUrl)
            ->put($credentialsUrl, ['credentials' => ['access_id' => '', 'secret_key' => '']])
            ->assertRedirect($connectorsUrl)
            ->assertSessionHasErrors('credentials');
        $this->assertSame('moz-secret-test', $connection->fresh()->credentials['secret_key']);

        $this->actingAsVerified($this->integrationManager)
            ->from($connectorsUrl)
            ->put($credentialsUrl, ['credentials' => ['access_id' => '', 'secret_key' => 'moz-secret-rotated']])
            ->assertRedirect($connectorsUrl)
            ->assertSessionHasNoErrors();
        $this->assertSame('moz-access-test', $connection->fresh()->credentials['access_id']);
        $this->assertSame('moz-secret-rotated', $connection->fresh()->credentials['secret_key']);

        $statusUrl = route('integrations.connections.status', ['provider' => 'marketing_platform', 'connectionId' => $connection->id]);
        $this->actingAsVerified($this->integrationManager)->put($statusUrl)->assertRedirect();
        $this->assertFalse($connection->fresh()->is_active);

        $this->actingAsVerified($this->integrationManager)
            ->post(route('integrations.marketing-platforms.check', $connection->id))
            ->assertStatus(422);

        $this->actingAsVerified($this->integrationManager)->put($statusUrl)->assertRedirect();
        $this->assertTrue($connection->fresh()->is_active);

        $otherOrganization = Organization::create(['name' => 'Other Organization', 'code' => 'OTHER']);
        $foreign = MarketingPlatformConnection::create([
            'organization_id' => $otherOrganization->id,
            'provider' => 'moz',
            'account_identifier' => 'other.example',
            'credentials' => ['access_id' => 'other-access-test', 'secret_key' => 'other-secret-test'],
        ]);
        $this->actingAsVerified($this->integrationManager)
            ->delete(route('integrations.marketing-platforms.destroy', $foreign->id))
            ->assertNotFound();
        $this->assertDatabaseHas('marketing_platform_connections', ['id' => $foreign->id]);

        $this->actingAsVerified($this->integrationManager)
            ->delete(route('integrations.marketing-platforms.destroy', $connection->id))
            ->assertRedirect();
        $this->assertDatabaseMissing('marketing_platform_connections', ['id' => $connection->id]);
    }

    public function test_analytics_platforms_are_catalogued_with_their_identifier_formats(): void
    {
        $this->assertSame([
            'microsoft_clarity',
            'matomo',
            'hotjar',
            'plausible',
            'mixpanel',
            'amplitude',
            'posthog',
            'cloudflare',
        ], MarketingPlatformCatalog::providersFor('analytics'));

        foreach (MarketingPlatformCatalog::providersFor('analytics') as $provider) {
            $definition = MarketingPlatformCatalog::definition($provider);
            $this->assertSame('analytics', $definition['category'], $provider.' should belong to the analytics category.');
            $this->assertNotSame('', $definition['identifier']['label'], $provider.' should describe its identifier.');
            $this->assertNotEmpty($definition['fields'], $provider.' should declare at least one credential.');
            foreach ($definition['fields'] as $field => $config) {
                $this->assertArrayHasKey('label', $config, $provider.' field '.$field.' should have a label.');
            }
        }

        $this->assertTrue(MarketingPlatformCatalog::identifierMatches('zone_id', '023e105f4ecef8ad9ca31a8372d0c353'));
        $this->assertFalse(MarketingPlatformCatalog::identifierMatches('zone_id', '023e105f4ecef8ad9ca31a8372d0c35'));
        $this->assertTrue(MarketingPlatformCatalog::identifierMatches('digits', '1234567'));
        $this->assertTrue(MarketingPlatformCatalog::identifierMatches('domain', 'example.com'));
    }

    public function test_analytics_connections_are_validated_and_shown_only_to_the_analytics_group(): void
    {
        $connectorsUrl = route('integrations.sections', ['section' => 'connectors']);
        $storeUrl = route('integrations.marketing-platforms.store');

        $this->actingAsVerified($this->integrationManager)
            ->from($connectorsUrl)
            ->put($storeUrl, ['provider' => 'cloudflare', 'account_identifier' => 'not-a-zone-id', 'credentials' => ['api_token' => 'cloudflare-token-test']])
            ->assertRedirect($connectorsUrl)
            ->assertSessionHasErrors('account_identifier');

        $this->actingAsVerified($this->integrationManager)
            ->from($connectorsUrl)
            ->put($storeUrl, ['provider' => 'matomo', 'account_identifier' => '1', 'credentials' => ['token_auth' => 'matomo-token-test']])
            ->assertRedirect($connectorsUrl)
            ->assertSessionHasErrors('credentials.base_url');

        $this->actingAsVerified($this->integrationManager)
            ->from($connectorsUrl)
            ->put($storeUrl, ['provider' => 'mixpanel', 'account_identifier' => '1234567', 'credentials' => [
                'service_account' => 'mixpanel-service-account-test',
                'service_account_secret' => 'mixpanel-service-secret-test',
                'region' => 'eu',
            ]])
            ->assertRedirect($connectorsUrl)
            ->assertSessionHasNoErrors();

        $mixpanel = MarketingPlatformConnection::query()->where('provider', 'mixpanel')->firstOrFail();
        $this->assertSame('eu', $mixpanel->credentials['region']);
        $this->assertNotSame('mixpanel-service-secret-test', DB::table('marketing_platform_connections')->where('id', $mixpanel->id)->value('credentials'));

        $analyticsViewer = $this->userFor($this->organization, 'Analytics Viewer', ['integrations.category.analytics.view']);
        $this->actingAsVerified($analyticsViewer)
            ->put($storeUrl, ['provider' => 'plausible', 'account_identifier' => 'example.com', 'credentials' => ['api_key' => 'plausible-key-test']])
            ->assertForbidden();

        $this->actingAsVerified($analyticsViewer)
            ->get($connectorsUrl)
            ->assertOk()
            ->assertSee('data-connector-open="platform-matomo-dialog"', false)
            ->assertSee('data-connector-open="platform-cloudflare-dialog"', false)
            ->assertSee('Cloudflare')
            ->assertDontSee('data-connector-open="platform-semrush-dialog"', false)
            ->assertDontSee('data-connector-open="platform-google-ads-dialog"', false)
            ->assertDontSee('analytics-platforms-dialog')
            ->assertDontSee('mixpanel-service-secret-test');

        $this->actingAsVerified($this->integrationManager)
            ->get($connectorsUrl)
            ->assertOk()
            ->assertSee('id="platform-matomo-dialog"', false)
            ->assertSee('id="platform-posthog-dialog"', false)
            ->assertSee('Add Matomo connection')
            ->assertSee('Add PostHog connection')
            ->assertDontSee('mixpanel-service-secret-test');
    }

    public function test_analytics_checks_read_figures_for_each_platform(): void
    {
        $clarity = $this->connection('microsoft_clarity', 'abcd1234ef', ['api_token' => 'clarity-token-test']);
        $matomo = $this->connection('matomo', '7', ['base_url' => 'https://analytics.example.com', 'token_auth' => 'matomo-token-test']);
        $hotjar = $this->connection('hotjar', '1234567', ['api_key' => 'hotjar-key-test']);
        $plausible = $this->connection('plausible', 'example.com', ['api_key' => 'plausible-key-test']);
        $mixpanel = $this->connection('mixpanel', '1234567', [
            'service_account' => 'mixpanel-service-account-test',
            'service_account_secret' => 'mixpanel-service-secret-test',
            'region' => 'eu',
        ]);
        $amplitude = $this->connection('amplitude', '654321', [
            'api_key' => 'amplitude-key-test',
            'secret_key' => 'amplitude-secret-test',
            'region' => 'eu',
        ]);
        $posthog = $this->connection('posthog', '12345', ['personal_api_key' => 'posthog-key-test']);
        $cloudflare = $this->connection('cloudflare', '023e105f4ecef8ad9ca31a8372d0c353', ['api_token' => 'cloudflare-token-test']);

        Http::fake([
            'https://www.clarity.ms/export-data/api/v1/project-live-insights*' => Http::response([
                ['metricName' => 'Traffic', 'information' => [[
                    'totalSessionCount' => '40',
                    'totalBotSessionCount' => '2',
                    'distantUserCount' => '35',
                ]]],
                ['metricName' => 'Engagement Time', 'information' => [['totalTime' => '4m']]],
            ]),
            'https://analytics.example.com/index.php*' => Http::response([
                '2026-09-01' => ['nb_visits' => 20, 'nb_actions' => 50, 'bounce_count' => 8],
            ]),
            'https://api.hotjar.io/v1/sites/1234567/surveys' => Http::response(['surveys' => [['id' => 'a'], ['id' => 'b']]]),
            'https://plausible.io/api/v2/query' => Http::response(['results' => [['metrics' => [120, 340, 38.5, 95]]]]),
            'https://eu.mixpanel.com/api/query/events/top*' => Http::response(['events' => [
                ['event' => 'Signup', 'amount' => 5],
                ['event' => 'Page View', 'amount' => 9],
            ]]),
            'https://analytics.eu.amplitude.com/api/2/events/list' => Http::response(['data' => [
                ['value' => 'signup', 'display' => 'Sign Up', 'totals' => 12],
                ['value' => 'page_view', 'display' => 'Page View', 'totals' => 30],
                ['value' => 'legacy', 'display' => 'Legacy', 'totals' => 99, 'deleted' => true],
            ]]),
            'https://us.posthog.com/api/projects/12345/query/' => Http::response(['results' => [[4200]]]),
            'https://us.posthog.com/api/projects/12345/' => Http::response(['name' => 'ERP Product']),
            'https://api.cloudflare.com/client/v4/graphql' => Http::response(['data' => ['viewer' => ['zones' => [[
                'httpRequests1dGroups' => [
                    ['dimensions' => ['date' => '2026-09-01'], 'sum' => ['requests' => 100, 'pageViews' => 80, 'threats' => 3, 'bytes' => 2048]],
                    ['dimensions' => ['date' => '2026-09-02'], 'sum' => ['requests' => 100, 'pageViews' => 20, 'threats' => 2, 'bytes' => 1024]],
                ],
            ]]]]]),
        ]);

        foreach ([$clarity, $matomo, $hotjar, $plausible, $mixpanel, $amplitude, $posthog, $cloudflare] as $connection) {
            $this->actingAsVerified($this->integrationManager)
                ->post(route('integrations.marketing-platforms.check', $connection->id))
                ->assertRedirect()
                ->assertSessionHasNoErrors();
            $this->assertNull($connection->fresh()->last_error, (string) $connection->provider.' should not record an error.');
        }

        $clarityFigures = $clarity->fresh()->last_summary['figures'];
        $this->assertSame('40', $clarityFigures['Sessions · last 24 hours']);
        $this->assertSame('2', $clarityFigures['Bot sessions · last 24 hours']);
        $this->assertSame('35', $clarityFigures['Distinct users · last 24 hours']);

        $matomoFigures = $matomo->fresh()->last_summary['figures'];
        $this->assertSame('20', $matomoFigures['Visits · last 7 complete days']);
        $this->assertSame('50', $matomoFigures['Actions · last 7 complete days']);
        $this->assertSame(2.5, $matomoFigures['Average actions per visit']);
        $this->assertSame('40 %', $matomoFigures['Bounce rate · last 7 complete days']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'analytics.example.com/index.php')
            && str_contains($request->url(), 'method=VisitsSummary.get')
            && str_contains($request->url(), 'token_auth=matomo-token-test'));

        $this->assertSame(2, $hotjar->fresh()->last_summary['figures']['Surveys on this site']);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Hotjar hotjar-key-test'));

        $plausibleFigures = $plausible->fresh()->last_summary['figures'];
        $this->assertSame('120', $plausibleFigures['Visitors · last 7 complete days']);
        $this->assertSame('340', $plausibleFigures['Page views · last 7 complete days']);
        $this->assertSame('38.5 %', $plausibleFigures['Bounce rate · last 7 complete days']);
        $this->assertSame('1m 35s', $plausibleFigures['Average visit duration']);

        $mixpanelFigures = $mixpanel->fresh()->last_summary['figures'];
        $this->assertSame(2, $mixpanelFigures['Events with activity today']);
        $this->assertSame('Page View', $mixpanelFigures['Top event today']);
        $this->assertSame('9', $mixpanelFigures['Top event count today']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'eu.mixpanel.com/api/query/events/top')
            && str_contains($request->url(), 'project_id=1234567')
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('mixpanel-service-account-test:mixpanel-service-secret-test')));

        $amplitudeFigures = $amplitude->fresh()->last_summary['figures'];
        $this->assertSame(2, $amplitudeFigures['Tracked events']);
        $this->assertSame('Page View', $amplitudeFigures['Top event this week']);
        $this->assertSame('30', $amplitudeFigures['Top event volume this week']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'analytics.eu.amplitude.com/api/2/events/list')
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('amplitude-key-test:amplitude-secret-test')));

        $posthogFigures = $posthog->fresh()->last_summary['figures'];
        $this->assertSame('ERP Product', $posthogFigures['Project name']);
        $this->assertSame('4,200', $posthogFigures['Events · last 7 days']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'us.posthog.com/api/projects/12345/query/')
            && $request->hasHeader('Authorization', 'Bearer posthog-key-test'));

        $cloudflareFigures = $cloudflare->fresh()->last_summary['figures'];
        $this->assertSame('200', $cloudflareFigures['Requests · last 7 complete days']);
        $this->assertSame('100', $cloudflareFigures['Page views · last 7 complete days']);
        $this->assertSame('5', $cloudflareFigures['Threats · last 7 complete days']);
        $this->assertSame('3 KB', $cloudflareFigures['Bandwidth · last 7 complete days']);
    }

    public function test_analytics_checks_surface_provider_rejections_without_leaking_credentials(): void
    {
        $cloudflare = $this->connection('cloudflare', '023e105f4ecef8ad9ca31a8372d0c353', ['api_token' => 'cloudflare-token-test']);
        $matomo = $this->connection('matomo', '7', ['base_url' => 'http://analytics.example.com', 'token_auth' => 'matomo-token-test']);

        Http::fake([
            'https://api.cloudflare.com/client/v4/graphql' => Http::response(['data' => null, 'errors' => [['message' => 'not authorized']]]),
        ]);

        $this->actingAsVerified($this->integrationManager)
            ->post(route('integrations.marketing-platforms.check', $cloudflare->id))
            ->assertRedirect()
            ->assertSessionHasErrors('cloudflare');
        $this->assertStringContainsString('zone analytics read failed', (string) $cloudflare->fresh()->last_error);
        $this->assertStringNotContainsString('cloudflare-token-test', (string) $cloudflare->fresh()->last_error);
        $this->assertNull($cloudflare->fresh()->last_summary);

        // Matomo keeps its token in the query string, so plain HTTP is refused before any request is sent.
        $this->actingAsVerified($this->integrationManager)
            ->post(route('integrations.marketing-platforms.check', $matomo->id))
            ->assertRedirect()
            ->assertSessionHasErrors('matomo');
        $this->assertStringContainsString('installation URL check failed', (string) $matomo->fresh()->last_error);
        $this->assertStringNotContainsString('matomo-token-test', (string) $matomo->fresh()->last_error);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'analytics.example.com'));
    }

    public function test_social_and_media_platforms_are_catalogued_with_their_identifier_formats(): void
    {
        $this->assertSame([
            'facebook_page_insights',
            'instagram_insights',
            'linkedin_company_page',
            'youtube_analytics',
            'tiktok_display',
            'x_analytics',
            'pinterest_analytics',
            'whatsapp_business_analytics',
            'telegram_bot',
            'bunny_net',
        ], MarketingPlatformCatalog::providersFor('social_analytics'));

        foreach (MarketingPlatformCatalog::providersFor('social_analytics') as $provider) {
            $definition = MarketingPlatformCatalog::definition($provider);
            $this->assertSame('social_analytics', $definition['category'], $provider.' should belong to the social analytics category.');
            $this->assertContains($definition['priority'], ['Very high', 'High', 'Medium', 'Low'], $provider.' should declare a priority.');
            $this->assertNotSame('', $definition['identifier']['label'], $provider.' should describe its identifier.');
            $this->assertStringStartsWith('https://', $definition['docs'], $provider.' should link to provider documentation.');
            $this->assertNotEmpty($definition['fields'], $provider.' should declare at least one credential.');
            foreach ($definition['fields'] as $field => $config) {
                $this->assertArrayHasKey('label', $config, $provider.' field '.$field.' should have a label.');
            }
        }

        $this->assertSame('Social & Media Analytics', MarketingPlatformCatalog::CATEGORIES['social_analytics']);
        $this->assertTrue(MarketingPlatformCatalog::identifierMatches('youtube_channel', 'UC'.str_repeat('a', 22)));
        $this->assertFalse(MarketingPlatformCatalog::identifierMatches('youtube_channel', 'gwosevo'));
        $this->assertTrue(MarketingPlatformCatalog::identifierMatches('handle', '@GwoSevo'));
        $this->assertSame('gwosevo', MarketingPlatformCatalog::normalizeIdentifier('handle', '@GwoSevo'));
        $this->assertTrue(MarketingPlatformCatalog::identifierMatches('open_id', '723f24d7-e717-40f8-a2b6-cb8464cd23b4'));
        $this->assertFalse(MarketingPlatformCatalog::identifierMatches('open_id', 'short'));
    }

    public function test_social_analytics_connections_are_validated_and_shown_only_to_their_group(): void
    {
        $connectorsUrl = route('integrations.sections', ['section' => 'connectors']);
        $storeUrl = route('integrations.marketing-platforms.store');

        // YouTube accepts only the UC channel ID, and a handle must not be smuggled into it.
        $this->actingAsVerified($this->integrationManager)
            ->from($connectorsUrl)
            ->put($storeUrl, ['provider' => 'youtube_analytics', 'account_identifier' => '@gwosevo', 'credentials' => [
                'client_id' => 'youtube-client-test',
                'client_secret' => 'youtube-secret-test',
                'refresh_token' => 'youtube-refresh-test',
            ]])
            ->assertRedirect($connectorsUrl)
            ->assertSessionHasErrors('account_identifier');

        $this->actingAsVerified($this->integrationManager)
            ->from($connectorsUrl)
            ->put($storeUrl, ['provider' => 'telegram_bot', 'account_identifier' => '123456789'])
            ->assertRedirect($connectorsUrl)
            ->assertSessionHasErrors('credentials.bot_token');

        // Handles are stored without the @ prefix that users usually paste.
        $this->actingAsVerified($this->integrationManager)
            ->from($connectorsUrl)
            ->put($storeUrl, ['provider' => 'x_analytics', 'account_identifier' => '@GWOSevo', 'credentials' => ['bearer_token' => 'x-bearer-test']])
            ->assertRedirect($connectorsUrl)
            ->assertSessionHasNoErrors();

        $x = MarketingPlatformConnection::query()->where('provider', 'x_analytics')->firstOrFail();
        $this->assertSame('gwosevo', $x->account_identifier);
        $this->assertSame('x-bearer-test', $x->credentials['bearer_token']);
        $this->assertNotSame('x-bearer-test', DB::table('marketing_platform_connections')->where('id', $x->id)->value('credentials'));

        $socialViewer = $this->userFor($this->organization, 'Social Analytics Viewer', ['integrations.category.social_analytics.view']);
        $this->actingAsVerified($socialViewer)
            ->put($storeUrl, ['provider' => 'bunny_net', 'account_identifier' => '1234567', 'credentials' => ['api_key' => 'bunny-key-test']])
            ->assertForbidden();

        $this->actingAsVerified($socialViewer)
            ->get($connectorsUrl)
            ->assertOk()
            ->assertSee('data-connector-open="platform-facebook-page-insights-dialog"', false)
            ->assertSee('data-connector-open="platform-bunny-net-dialog"', false)
            ->assertSee('Facebook Page Insights')
            ->assertDontSee('data-connector-open="platform-matomo-dialog"', false)
            ->assertDontSee('data-connector-open="platform-google-ads-dialog"', false)
            ->assertDontSee('social-analytics-dialog')
            ->assertDontSee('x-bearer-test');

        $this->actingAsVerified($this->integrationManager)
            ->get($connectorsUrl)
            ->assertOk()
            ->assertSee('id="platform-youtube-analytics-dialog"', false)
            ->assertSee('Add YouTube Analytics connection')
            ->assertSee('Add Bunny.net connection')
            ->assertDontSee('x-bearer-test');
    }

    public function test_social_analytics_checks_read_figures_for_each_platform(): void
    {
        $facebook = $this->connection('facebook_page_insights', '123456789012345', ['page_access_token' => 'facebook-page-token-test']);
        $instagram = $this->connection('instagram_insights', '17841400000000000', ['access_token' => 'instagram-token-test']);
        $linkedin = $this->connection('linkedin_company_page', '12345678', ['access_token' => 'linkedin-token-test']);
        $youtube = $this->connection('youtube_analytics', 'UC'.str_repeat('a', 22), [
            'client_id' => 'youtube-client-test',
            'client_secret' => 'youtube-secret-test',
            'refresh_token' => 'youtube-refresh-test',
        ]);
        $tiktok = $this->connection('tiktok_display', '723f24d7-e717-40f8-a2b6-cb8464cd23b4', ['access_token' => 'tiktok-token-test']);
        $x = $this->connection('x_analytics', 'gwosevo', ['bearer_token' => 'x-bearer-test']);
        $pinterest = $this->connection('pinterest_analytics', 'gwosevo', ['access_token' => 'pinterest-token-test']);
        $whatsapp = $this->connection('whatsapp_business_analytics', '109259195336416', ['access_token' => 'whatsapp-token-test']);
        $telegram = $this->connection('telegram_bot', '123456789', ['bot_token' => '123456789:telegram-token-test']);
        $bunny = $this->connection('bunny_net', '1234567', ['api_key' => 'bunny-key-test']);

        Http::fake([
            'https://graph.facebook.com/v21.0/123456789012345?fields=*' => Http::response([
                'name' => 'GWO SEVO',
                'followers_count' => 1500,
                'fan_count' => 1200,
            ]),
            'https://graph.facebook.com/v21.0/123456789012345/insights*' => Http::response(['data' => [[
                'name' => 'page_post_engagements',
                'values' => [['value' => 12], ['value' => 8]],
            ]]]),
            'https://graph.facebook.com/v21.0/17841400000000000?fields=*' => Http::response([
                'username' => 'gwosevo',
                'followers_count' => 900,
                'media_count' => 45,
            ]),
            'https://graph.facebook.com/v21.0/17841400000000000/insights*' => Http::response(['data' => [[
                'name' => 'reach',
                'total_value' => ['value' => 3000],
            ]]]),
            'https://api.linkedin.com/v2/organizationalEntityShareStatistics*' => Http::response(['elements' => [[
                'totalShareStatistics' => [
                    'impressionCount' => 5000,
                    'uniqueImpressionsCount' => 3200,
                    'engagement' => 210,
                    'clickCount' => 140,
                ],
            ]]]),
            'https://api.linkedin.com/v2/organizationalEntityFollowerStatistics*' => Http::response(['elements' => [[
                'followerCounts' => ['organicFollowerCount' => 800, 'paidFollowerCount' => 50],
            ]]]),
            'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'youtube-access-test', 'expires_in' => 3600]),
            'https://youtubeanalytics.googleapis.com/v2/reports*' => Http::response([
                'columnHeaders' => [
                    ['name' => 'views'],
                    ['name' => 'estimatedMinutesWatched'],
                    ['name' => 'averageViewDuration'],
                    ['name' => 'subscribersGained'],
                ],
                'rows' => [[1200, 90, 115, 7]],
            ]),
            'https://www.googleapis.com/youtube/v3/channels*' => Http::response(['items' => [[
                'statistics' => ['subscriberCount' => '4500', 'viewCount' => '90000'],
            ]]]),
            'https://open.tiktokapis.com/v2/user/info/*' => Http::response([
                'data' => ['user' => [
                    'open_id' => '723f24d7-e717-40f8-a2b6-cb8464cd23b4',
                    'display_name' => 'GWO SEVO',
                    'follower_count' => 610,
                    'likes_count' => 8200,
                    'video_count' => 74,
                ]],
                'error' => ['code' => 'ok', 'message' => ''],
            ]),
            'https://api.x.com/2/users/by/username/gwosevo*' => Http::response(['data' => [
                'id' => '12345',
                'username' => 'gwosevo',
                'public_metrics' => ['followers_count' => 4300, 'following_count' => 120, 'tweet_count' => 980],
            ]]),
            'https://api.x.com/2/users/12345/tweets*' => Http::response(['data' => [
                ['id' => '1', 'public_metrics' => ['impression_count' => 500, 'like_count' => 40, 'retweet_count' => 5, 'reply_count' => 2]],
                ['id' => '2', 'public_metrics' => ['impression_count' => 250, 'like_count' => 10, 'retweet_count' => 1, 'reply_count' => 0]],
            ]]),
            'https://api.pinterest.com/v5/user_account' => Http::response([
                'username' => 'gwosevo',
                'follower_count' => 720,
                'following_count' => 30,
            ]),
            'https://api.pinterest.com/v5/user_account/analytics*' => Http::response(['all' => ['summary_metrics' => [
                'IMPRESSION' => 4100,
                'ENGAGEMENT' => 260,
                'OUTBOUND_CLICK' => 95,
            ]]]),
            'https://graph.facebook.com/v21.0/109259195336416?fields=*' => Http::response([
                'name' => 'GWO SEVO Messaging',
                'currency' => 'USD',
                'analytics' => ['data' => [[
                    'granularity' => 'DAILY',
                    'data_points' => [
                        ['start' => 1, 'end' => 2, 'sent' => 100, 'delivered' => 90, 'read' => 60],
                        ['start' => 2, 'end' => 3, 'sent' => 50, 'delivered' => 45, 'read' => 30],
                    ],
                ]]],
            ]),
            'https://api.telegram.org/bot123456789:telegram-token-test/getMe' => Http::response(['ok' => true, 'result' => [
                'id' => 123456789,
                'is_bot' => true,
                'first_name' => 'GWO Bot',
                'username' => 'gwosevo_bot',
            ]]),
            'https://api.telegram.org/bot123456789:telegram-token-test/getWebhookInfo' => Http::response(['ok' => true, 'result' => [
                'url' => 'https://erp.example.com/hooks/telegram',
                'pending_update_count' => 3,
            ]]),
            'https://api.bunny.net/statistics*' => Http::response([
                ['pullZoneId' => 1234567, 'requestsServed' => 5000, 'bandwidthUsed' => 1073741824, 'bandwidthCached' => 536870912],
                ['pullZoneId' => 1234567, 'requestsServed' => 1000, 'bandwidthUsed' => 1048576, 'bandwidthCached' => 524288],
            ]),
        ]);

        foreach ([$facebook, $instagram, $linkedin, $youtube, $tiktok, $x, $pinterest, $whatsapp, $telegram, $bunny] as $connection) {
            $this->actingAsVerified($this->integrationManager)
                ->post(route('integrations.marketing-platforms.check', $connection->id))
                ->assertRedirect()
                ->assertSessionHasNoErrors();
            $this->assertNull($connection->fresh()->last_error, (string) $connection->provider.' should not record an error.');
        }

        $facebookFigures = $facebook->fresh()->last_summary['figures'];
        $this->assertSame('GWO SEVO', $facebookFigures['Page']);
        $this->assertSame('1,500', $facebookFigures['Followers']);
        $this->assertSame('20', $facebookFigures['Engagement · last 7 complete days']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'metric=page_post_engagements')
            && str_contains($request->url(), 'access_token=facebook-page-token-test'));

        $instagramFigures = $instagram->fresh()->last_summary['figures'];
        $this->assertSame('@gwosevo', $instagramFigures['Account']);
        $this->assertSame('900', $instagramFigures['Followers']);
        $this->assertSame('45', $instagramFigures['Published posts']);
        $this->assertSame('3,000', $instagramFigures['Reach · last 7 complete days']);

        $linkedinFigures = $linkedin->fresh()->last_summary['figures'];
        $this->assertSame('5,000', $linkedinFigures['Page impressions']);
        $this->assertSame('3,200', $linkedinFigures['Members reached']);
        $this->assertSame('210', $linkedinFigures['Engagement actions']);
        $this->assertSame('850', $linkedinFigures['Page followers']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'organizationalEntityShareStatistics')
            && str_contains($request->url(), 'urn%3Ali%3Aorganization%3A12345678'));

        $youtubeFigures = $youtube->fresh()->last_summary['figures'];
        $this->assertSame('1,200', $youtubeFigures['Views · last 7 complete days']);
        $this->assertSame('90m 0s', $youtubeFigures['Watch time · last 7 complete days']);
        $this->assertSame('1m 55s', $youtubeFigures['Average view duration']);
        $this->assertSame('7', $youtubeFigures['Subscribers gained · last 7 complete days']);
        $this->assertSame('4,500', $youtubeFigures['Subscribers']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'youtubeanalytics.googleapis.com/v2/reports')
            && str_contains($request->url(), 'ids=channel%3D%3DUC')
            && $request->hasHeader('Authorization', 'Bearer youtube-access-test'));

        $tiktokFigures = $tiktok->fresh()->last_summary['figures'];
        $this->assertSame('GWO SEVO', $tiktokFigures['Account']);
        $this->assertSame('610', $tiktokFigures['Followers']);
        $this->assertSame('8,200', $tiktokFigures['Total likes']);
        $this->assertSame('74', $tiktokFigures['Published videos']);

        $xFigures = $x->fresh()->last_summary['figures'];
        $this->assertSame('@gwosevo', $xFigures['Account']);
        $this->assertSame('4,300', $xFigures['Followers']);
        $this->assertSame('980', $xFigures['Posts']);
        $this->assertSame('750', $xFigures['Impressions · 50 most recent posts']);
        $this->assertSame('50', $xFigures['Likes · 50 most recent posts']);
        $this->assertSame('6', $xFigures['Reposts · 50 most recent posts']);
        $this->assertSame('2', $xFigures['Replies · 50 most recent posts']);

        $pinterestFigures = $pinterest->fresh()->last_summary['figures'];
        $this->assertSame('@gwosevo', $pinterestFigures['Account']);
        $this->assertSame('720', $pinterestFigures['Followers']);
        $this->assertSame('4,100', $pinterestFigures['Impressions · last 7 complete days']);
        $this->assertSame('260', $pinterestFigures['Engagement · last 7 complete days']);
        $this->assertSame('95', $pinterestFigures['Outbound clicks · last 7 complete days']);

        $whatsappFigures = $whatsapp->fresh()->last_summary['figures'];
        $this->assertSame('GWO SEVO Messaging', $whatsappFigures['Messaging account']);
        $this->assertSame('150', $whatsappFigures['Messages sent · last 7 complete days']);
        $this->assertSame('135', $whatsappFigures['Messages delivered · last 7 complete days']);
        $this->assertSame('90', $whatsappFigures['Messages read · last 7 complete days']);
        $this->assertSame('66.7 %', $whatsappFigures['Read rate · last 7 complete days']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'analytics.start(')
            && str_contains($request->url(), 'granularity(DAY)'));

        $telegramFigures = $telegram->fresh()->last_summary['figures'];
        $this->assertSame('@gwosevo_bot', $telegramFigures['Bot']);
        $this->assertSame('Yes', $telegramFigures['Webhook configured']);
        $this->assertSame('3', $telegramFigures['Pending updates']);

        $bunnyFigures = $bunny->fresh()->last_summary['figures'];
        $this->assertSame('6,000', $bunnyFigures['Requests · last 7 complete days']);
        $this->assertSame('1 GB', $bunnyFigures['Bandwidth · last 7 complete days']);
        $this->assertSame('512.5 MB', $bunnyFigures['Served from cache · last 7 complete days']);
        $this->assertSame('50 %', $bunnyFigures['Cache hit rate · last 7 complete days']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'api.bunny.net/statistics')
            && str_contains($request->url(), 'pullZone=1234567')
            && $request->hasHeader('AccessKey', 'bunny-key-test'));
    }

    public function test_social_analytics_checks_reject_mismatched_accounts_without_leaking_credentials(): void
    {
        $tiktok = $this->connection('tiktok_display', '723f24d7-e717-40f8-a2b6-cb8464cd23b4', ['access_token' => 'tiktok-token-test']);
        $telegram = $this->connection('telegram_bot', '987654321', ['bot_token' => '123456789:telegram-token-test']);
        $youtube = $this->connection('youtube_analytics', 'UC'.str_repeat('a', 22), [
            'client_id' => 'youtube-client-test',
            'client_secret' => 'youtube-secret-test',
            'refresh_token' => 'youtube-refresh-test',
        ]);

        Http::fake([
            'https://open.tiktokapis.com/v2/user/info/*' => Http::response([
                'data' => ['user' => ['open_id' => 'different-open-id', 'display_name' => 'Other Account']],
                'error' => ['code' => 'ok', 'message' => ''],
            ]),
            'https://api.telegram.org/bot123456789:telegram-token-test/getMe' => Http::response(['ok' => true, 'result' => [
                'id' => 123456789,
                'is_bot' => true,
                'username' => 'other_bot',
            ]]),
            'https://oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 401),
        ]);

        $this->actingAsVerified($this->integrationManager)
            ->post(route('integrations.marketing-platforms.check', $tiktok->id))
            ->assertRedirect()
            ->assertSessionHasErrors('tiktok_display_api');
        $this->assertStringContainsString('account verification failed', (string) $tiktok->fresh()->last_error);
        $this->assertStringNotContainsString('tiktok-token-test', (string) $tiktok->fresh()->last_error);
        $this->assertNull($tiktok->fresh()->last_summary);

        $this->actingAsVerified($this->integrationManager)
            ->post(route('integrations.marketing-platforms.check', $telegram->id))
            ->assertRedirect()
            ->assertSessionHasErrors('telegram_bot_api');
        $this->assertStringContainsString('bot verification failed', (string) $telegram->fresh()->last_error);
        $this->assertStringNotContainsString('123456789:telegram-token-test', (string) $telegram->fresh()->last_error);

        $this->actingAsVerified($this->integrationManager)
            ->post(route('integrations.marketing-platforms.check', $youtube->id))
            ->assertRedirect()
            ->assertSessionHasErrors('youtube_analytics');
        $this->assertStringContainsString('OAuth token exchange failed (HTTP 401)', (string) $youtube->fresh()->last_error);
        $this->assertStringNotContainsString('youtube-secret-test', (string) $youtube->fresh()->last_error);
        $this->assertNull($youtube->fresh()->last_summary);
    }

    /** @param array<string, string> $credentials */
    private function connection(string $provider, string $identifier, array $credentials): MarketingPlatformConnection
    {
        return MarketingPlatformConnection::create([
            'organization_id' => $this->organization->id,
            'provider' => $provider,
            'account_identifier' => $identifier,
            'credentials' => $credentials,
            'is_active' => true,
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
