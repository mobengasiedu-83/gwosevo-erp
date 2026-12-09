<?php

namespace Tests\Feature;

use App\Models\ConnectorSnapshot;
use App\Models\FacebookLeadPage;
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

/**
 * Connector reporting reads the stored readings, so these tests seed snapshots instead of calling
 * providers, except for the refresh path which fakes the documented read-only endpoint.
 */
class ConnectorReportingTest extends TestCase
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
            'integrations.category.seo_insights.view',
            'integrations.category.seo_insights.manage',
        ] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->organization = Organization::create(['name' => 'GWO SEVO', 'code' => 'GWO']);
        $this->analyst = $this->userFor($this->organization, 'Reporting Analyst', [
            'marketing.view',
            'marketing.analytics.view',
            'integrations.category.seo_insights.view',
        ]);
    }

    public function test_connector_reporting_requires_the_digital_analytics_permission(): void
    {
        $withoutAnalytics = $this->userFor($this->organization, 'Campaign Planner', ['marketing.view']);

        $this->actingAsVerified($withoutAnalytics)->get(route('marketing.connectors.index'))->assertForbidden();

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.connectors.index'))
            ->assertOk()
            ->assertSee('Connector reporting')
            ->assertSee('How the readings are built');
    }

    public function test_lead_capture_connectors_report_the_leads_they_delivered(): void
    {
        Permission::firstOrCreate(['name' => 'leads.view', 'guard_name' => 'web']);
        Permission::firstOrCreate(['name' => 'integrations.category.lead_capture.view', 'guard_name' => 'web']);
        $marketer = $this->userFor($this->organization, 'Lead Marketer', [
            'marketing.view',
            'marketing.analytics.view',
            'integrations.category.lead_capture.view',
            'leads.view',
        ]);

        FacebookLeadPage::create([
            'organization_id' => $this->organization->id,
            'is_active' => true,
            'page_id' => '123456789012345',
            'page_name' => 'GWO SEVO',
            'access_token' => 'facebook-page-token-test',
        ]);
        DB::table('leads')->insert([
            ['organization_id' => $this->organization->id, 'reference' => 'LEAD-0001', 'first_name' => 'Amina', 'last_name' => 'Yusuf', 'source' => 'facebook', 'status' => 'new', 'created_at' => now()->subDays(2), 'updated_at' => now()],
            ['organization_id' => $this->organization->id, 'reference' => 'LEAD-0002', 'first_name' => 'Baraka', 'last_name' => 'Mwinyi', 'source' => 'facebook', 'status' => 'new', 'created_at' => now()->subDays(90), 'updated_at' => now()],
        ]);

        $this->actingAsVerified($marketer)
            ->get(route('marketing.connectors.index'))
            ->assertOk()
            ->assertSee('Lead capture &amp; CRM import', false)
            ->assertSee('Facebook Lead Ads')
            ->assertSee('1 active / 1 configured')
            ->assertSeeInOrder(['Facebook Lead Ads', '1 active / 1 configured', '<td>1</td>', '<td>2</td>'], false);
    }

    public function test_dashboard_lists_each_connection_with_its_latest_reading_and_change(): void
    {
        $connection = $this->connection('bing_webmaster', 'https://example.com');
        $this->reading($connection, ['Clicks · last 7 reported days' => '1,200', 'Impressions · last 7 reported days' => '18,000'], now()->subDays(2));
        $this->reading($connection, ['Clicks · last 7 reported days' => '1,500', 'Impressions · last 7 reported days' => '19,500'], now()->subDay());

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.connectors.index'))
            ->assertOk()
            ->assertSee('Bing Webmaster Tools')
            ->assertSee('1,500')
            ->assertSee('+25.0%')
            ->assertSee('connector-report-grid', false)
            ->assertSee('connector-spark-line', false)
            ->assertSee(route('marketing.connectors.show', ['bing_webmaster', $connection->id]))
            ->assertDontSee('Instagram Insights');
    }

    public function test_report_page_shows_figures_history_and_the_stored_reading_time(): void
    {
        $connection = $this->connection('bing_webmaster', 'https://example.com');
        $this->reading($connection, ['Verified sites on this key' => 1, 'Clicks · last 7 reported days' => '900'], now()->subDays(3));
        $this->reading($connection, ['Verified sites on this key' => 1, 'Clicks · last 7 reported days' => '1,200'], now()->subDay(), 'Bing accepted the API key and lists this site for the account.');

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.connectors.show', ['bing_webmaster', $connection->id]))
            ->assertOk()
            ->assertSee('Bing Webmaster Tools')
            ->assertSee('1,200')
            ->assertSee('+33.3%')
            ->assertSee('Stored readings')
            ->assertSee('Bing accepted the API key and lists this site for the account.')
            ->assertSee('Where this report comes from')
            ->assertDontSee('Load a new reading');
    }

    public function test_report_page_is_forbidden_without_the_connector_category_permission(): void
    {
        $connection = $this->connection('bing_webmaster', 'https://example.com');
        $withoutCategory = $this->userFor($this->organization, 'Insights Reader', [
            'marketing.view',
            'marketing.analytics.view',
        ]);

        $this->actingAsVerified($withoutCategory)
            ->get(route('marketing.connectors.show', ['bing_webmaster', $connection->id]))
            ->assertForbidden();
    }

    public function test_report_page_rejects_a_connection_from_another_organization(): void
    {
        $other = Organization::create(['name' => 'Other Co', 'code' => 'OTH']);
        $foreign = MarketingPlatformConnection::create([
            'organization_id' => $other->id,
            'provider' => 'bing_webmaster',
            'account_identifier' => 'https://other.example.com',
            'credentials' => ['api_key' => 'other-key'],
            'is_active' => true,
            'connected_at' => now(),
        ]);

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.connectors.show', ['bing_webmaster', $foreign->id]))
            ->assertNotFound();

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.connectors.show', ['not_a_provider', $foreign->id]))
            ->assertNotFound();
    }

    public function test_refresh_stores_a_reading_and_does_not_duplicate_an_unchanged_one(): void
    {
        $manager = $this->userFor($this->organization, 'Connector Manager', [
            'marketing.view',
            'marketing.analytics.view',
            'integrations.category.seo_insights.view',
            'integrations.category.seo_insights.manage',
        ]);
        $connection = $this->connection('bing_webmaster', 'https://example.com');

        Http::fake(fn ($request) => str_contains($request->url(), 'GetUserSites')
            ? Http::response(['d' => [['Url' => 'https://example.com']]])
            : Http::response(['d' => [['Clicks' => 5, 'Impressions' => 90]]]));

        $this->actingAsVerified($manager)
            ->from(route('marketing.connectors.show', ['bing_webmaster', $connection->id]))
            ->post(route('marketing.connectors.refresh', ['bing_webmaster', $connection->id]))
            ->assertRedirect(route('marketing.connectors.show', ['bing_webmaster', $connection->id]))
            ->assertSessionHas('success');

        $this->assertSame(1, ConnectorSnapshot::query()->where('marketing_platform_connection_id', $connection->id)->count());
        $snapshot = ConnectorSnapshot::query()->where('marketing_platform_connection_id', $connection->id)->firstOrFail();
        $this->assertSame('report', $snapshot->source);
        $this->assertSame('5', $snapshot->figures['Clicks · last 7 reported days']);
        $this->assertNull($connection->refresh()->last_error);

        $this->actingAsVerified($manager)
            ->from(route('marketing.connectors.show', ['bing_webmaster', $connection->id]))
            ->post(route('marketing.connectors.refresh', ['bing_webmaster', $connection->id]))
            ->assertSessionHas('success');

        $this->assertSame(1, ConnectorSnapshot::query()->where('marketing_platform_connection_id', $connection->id)->count());
    }

    public function test_refresh_requires_the_connector_manage_permission(): void
    {
        $connection = $this->connection('bing_webmaster', 'https://example.com');
        Http::fake();

        $this->actingAsVerified($this->analyst)
            ->post(route('marketing.connectors.refresh', ['bing_webmaster', $connection->id]))
            ->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_a_connection_checked_before_history_existed_still_reports_its_stored_figures(): void
    {
        $connection = $this->connection('bing_webmaster', 'https://example.com');
        $connection->forceFill([
            'last_checked_at' => now()->subDay(),
            'last_summary' => ['summary' => 'Bing accepted the API key.', 'figures' => ['Clicks · last 7 reported days' => '640']],
        ])->save();

        $this->assertSame(0, ConnectorSnapshot::query()->count());

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.connectors.show', ['bing_webmaster', $connection->id]))
            ->assertOk()
            ->assertSee('640')
            ->assertSee('Bing accepted the API key.');
    }

    private function connection(string $provider, string $identifier): MarketingPlatformConnection
    {
        return MarketingPlatformConnection::create([
            'organization_id' => $this->organization->id,
            'provider' => $provider,
            'account_identifier' => $identifier,
            'credentials' => ['api_key' => 'test-key'],
            'is_active' => true,
            'connected_at' => now(),
        ]);
    }

    /** @param array<string, string|int|float> $figures */
    private function reading(MarketingPlatformConnection $connection, array $figures, mixed $capturedAt, ?string $summary = null): ConnectorSnapshot
    {
        return ConnectorSnapshot::create([
            'organization_id' => $this->organization->id,
            'provider' => (string) $connection->provider,
            'marketing_platform_connection_id' => $connection->id,
            'source' => 'check',
            'captured_at' => $capturedAt,
            'summary' => $summary,
            'figures' => $figures,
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
