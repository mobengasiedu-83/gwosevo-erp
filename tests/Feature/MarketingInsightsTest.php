<?php

namespace Tests\Feature;

use App\Models\MarketingPlatformConnection;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The connector insight dashboards read the figure snapshot stored by the access checks, so these
 * tests seed stored summaries instead of calling providers except for the refresh path.
 */
class MarketingInsightsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $analyst;

    protected function setUp(): void
    {
        parent::setUp();
        URL::forceScheme('https');

        foreach ([
            'marketing.view',
            'marketing.analytics.view',
            'integrations.view',
            'integrations.category.social_analytics.view',
            'integrations.category.social_analytics.manage',
            'integrations.category.seo_insights.view',
            'integrations.category.analytics.view',
            'integrations.category.advertising.view',
        ] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->organization = Organization::create(['name' => 'GWO SEVO', 'code' => 'GWO']);
        $this->analyst = $this->userFor($this->organization, 'Marketing Analyst', [
            'marketing.view',
            'marketing.analytics.view',
            'integrations.category.social_analytics.view',
        ]);
    }

    public function test_connector_insights_requires_the_digital_analytics_permission(): void
    {
        $withoutAnalytics = $this->userFor($this->organization, 'Campaign Planner', ['marketing.view']);

        $this->actingAsVerified($withoutAnalytics)->get(route('marketing.insights.index'))->assertForbidden();

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.insights.index'))
            ->assertOk()
            ->assertSee('Connector insights')
            ->assertSee('Connector Insights')
            ->assertSee('Social &amp; Media Analytics', false)
            ->assertSee('Where each figure comes from');
    }

    public function test_navigation_hides_connector_insights_without_a_connector_group_permission(): void
    {
        $viewerWithoutGroup = $this->userFor($this->organization, 'Analytics Viewer', [
            'marketing.view',
            'marketing.analytics.view',
        ]);

        $this->actingAsVerified($viewerWithoutGroup)
            ->get(route('marketing.analytics.index'))
            ->assertOk()
            ->assertDontSee('Connector Insights');

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.analytics.index'))
            ->assertOk()
            ->assertSee('Connector Insights');
    }

    public function test_board_totals_stored_figures_and_hides_groups_without_permission(): void
    {
        $this->connection('instagram_insights', '17841400000000001', [
            'summary' => 'Instagram accepted the token and returned this professional account\'s figures.',
            'figures' => [
                'Account' => '@gwosevo',
                'Followers' => '9,000',
                'Published posts' => '45',
                'Reach · last 7 complete days' => '21,000',
            ],
        ], ['access_token' => 'instagram-token-test']);
        $this->connection('instagram_insights', '17841400000000002', [
            'summary' => 'Instagram accepted the token and returned this professional account\'s figures.',
            'figures' => [
                'Account' => '@gwosevo_uk',
                'Followers' => '4,500',
                'Published posts' => '12',
                'Reach · last 7 complete days' => '8,400',
            ],
        ], ['access_token' => 'instagram-token-test']);
        $this->connection('bing_webmaster', 'https://example.com', [
            'summary' => 'Bing accepted the API key and lists this site for the account.',
            'figures' => ['Verified sites on this key' => 1, 'Clicks · last 7 reported days' => '12'],
        ], ['api_key' => 'bing-key-test']);

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.insights.category', 'social_analytics'))
            ->assertOk()
            ->assertSee('13,500')
            ->assertSee('Followers by account')
            ->assertSee('Reach · last 7 complete days')
            ->assertSee('@gwosevo_uk')
            ->assertSee('insight-provider', false)
            ->assertSee('data-countup="13500"', false)
            ->assertSee('--bar-index: 0', false)
            ->assertDontSee('Bing Webmaster Tools');

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.insights.category', 'seo_insights'))
            ->assertNotFound();
    }

    public function test_refresh_checks_every_managed_connection_and_stores_the_snapshot(): void
    {
        $manager = $this->userFor($this->organization, 'Social Insights Manager', [
            'marketing.view',
            'marketing.analytics.view',
            'integrations.category.social_analytics.view',
            'integrations.category.social_analytics.manage',
        ]);
        $connection = $this->connection('facebook_page_insights', '123456789012345', [], ['page_access_token' => 'facebook-page-token-test']);

        Http::fake([
            'https://graph.facebook.com/v21.0/123456789012345?fields=*' => Http::response([
                'name' => 'GWO SEVO',
                'followers_count' => 2500,
                'fan_count' => 2400,
            ]),
            'https://graph.facebook.com/v21.0/123456789012345/insights*' => Http::response(['data' => [[
                'name' => 'page_post_engagements',
                'values' => [['value' => 15]],
            ]]]),
        ]);

        $this->actingAsVerified($manager)
            ->from(route('marketing.insights.category', 'social_analytics'))
            ->post(route('marketing.insights.refresh'), ['category' => 'social_analytics'])
            ->assertRedirect(route('marketing.insights.category', 'social_analytics'))
            ->assertSessionHas('success');

        $connection->refresh();
        $this->assertSame('2,500', $connection->last_summary['figures']['Followers']);
        $this->assertSame('15', $connection->last_summary['figures']['Engagement · last 7 complete days']);
        $this->assertNull($connection->last_error);
        $this->assertNotNull($connection->last_checked_at);
        Http::assertSentCount(2);

        $this->actingAsVerified($manager)
            ->get(route('marketing.insights.category', 'social_analytics'))
            ->assertOk()
            ->assertSee('2,500');
    }

    public function test_refresh_requires_the_connector_manage_permission(): void
    {
        $this->connection('facebook_page_insights', '123456789012345', [], ['page_access_token' => 'facebook-page-token-test']);
        Http::fake();

        $this->actingAsVerified($this->analyst)
            ->post(route('marketing.insights.refresh'), ['category' => 'social_analytics'])
            ->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_failed_refresh_records_a_secret_free_error(): void
    {
        $manager = $this->userFor($this->organization, 'Social Insights Manager', [
            'marketing.view',
            'marketing.analytics.view',
            'integrations.category.social_analytics.view',
            'integrations.category.social_analytics.manage',
        ]);
        $connection = $this->connection('facebook_page_insights', '123456789012345', [], ['page_access_token' => 'facebook-page-token-secret']);

        Http::fake([
            'https://graph.facebook.com/v21.0/*' => Http::response(['error' => ['message' => 'Invalid OAuth access token']], 400),
        ]);

        $this->actingAsVerified($manager)
            ->from(route('marketing.insights.category', 'social_analytics'))
            ->post(route('marketing.insights.refresh'), ['category' => 'social_analytics'])
            ->assertRedirect(route('marketing.insights.category', 'social_analytics'))
            ->assertSessionHas('warning');

        $connection->refresh();
        $this->assertSame('Facebook Page Insights Page read failed (HTTP 400).', $connection->last_error);
        $this->assertStringNotContainsString('facebook-page-token-secret', (string) $connection->last_error);

        $this->actingAsVerified($manager)
            ->get(route('marketing.insights.category', 'social_analytics'))
            ->assertOk()
            ->assertSee('Facebook Page Insights Page read failed (HTTP 400).')
            ->assertDontSee('facebook-page-token-secret');
    }

    public function test_group_board_explains_missing_connections_instead_of_rendering_blank_cards(): void
    {
        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.insights.category', 'social_analytics'))
            ->assertOk()
            ->assertSee('No Social &amp; Media Analytics connection yet', false)
            ->assertDontSee('No Facebook Page Insights connection is registered');

        $this->connection('instagram_insights', '17841400000000001', [
            'summary' => 'Instagram accepted the token and returned this account\'s figures.',
            'figures' => ['Followers' => '9,000'],
        ], ['access_token' => 'instagram-token-test']);

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.insights.category', 'social_analytics'))
            ->assertOk()
            ->assertSee('Instagram accepted the token')
            ->assertSee('No Facebook Page Insights connection is registered');
    }

    public function test_all_groups_summary_lists_every_visible_platform_with_or_without_connections(): void
    {
        $reviewer = $this->userFor($this->organization, 'Marketing Insights Reviewer', [
            'marketing.view',
            'marketing.analytics.view',
            'integrations.category.social_analytics.view',
            'integrations.category.advertising.view',
        ]);
        $this->connection('instagram_insights', '17841400000000001', [
            'summary' => 'Instagram accepted the token and returned this account\'s figures.',
            'figures' => ['Followers' => '9,000', 'Reach · last 7 complete days' => '21,000'],
        ], ['access_token' => 'instagram-token-test']);
        $this->connection('x_ads', 'abc123', [], ['consumer_key' => 'x-consumer-test']);

        $this->actingAsVerified($reviewer)
            ->get(route('marketing.insights.index'))
            ->assertOk()
            ->assertSee('Instagram Insights')
            ->assertSee('Google Ads')
            ->assertSee('Not connected')
            ->assertSee('No snapshot stored')
            ->assertSee('Advertising')
            ->assertSee('Social &amp; Media Analytics', false)
            ->assertDontSee('Bing Webmaster Tools');
    }

    /** @param array<string, mixed> $summary */
    private function connection(string $provider, string $identifier, array $summary = [], array $credentials = ['api_key' => 'test-key'], bool $active = true): MarketingPlatformConnection
    {
        return MarketingPlatformConnection::create([
            'organization_id' => $this->organization->id,
            'provider' => $provider,
            'account_identifier' => $identifier,
            'credentials' => $credentials,
            'is_active' => $active,
            'connected_at' => now(),
            'last_checked_at' => $summary === [] ? null : now()->subDay(),
            'last_summary' => $summary === [] ? null : $summary,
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
