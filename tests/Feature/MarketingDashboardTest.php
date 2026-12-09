<?php

namespace Tests\Feature;

use App\Models\MarketingAffiliate;
use App\Models\MarketingCampaign;
use App\Models\MarketingLandingPage;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Covers the Marketing & Digital Analytics sidebar submenu and the sectioned dashboard:
 * every `?section=` value renders only its own panels, and the overview draws its charts
 * from the campaign register instead of a charting script.
 */
class MarketingDashboardTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $administrator;

    protected function setUp(): void
    {
        parent::setUp();
        URL::forceScheme('https');

        foreach ([
            'marketing.view',
            'marketing.manage',
            'marketing.landing_pages.manage',
            'marketing.affiliates.manage',
            'marketing.consent.manage',
        ] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->organization = Organization::create(['name' => 'GWO SEVO', 'code' => 'GWO']);
        $this->administrator = $this->userFor($this->organization, 'Marketing Manager', [
            'marketing.view',
            'marketing.manage',
            'marketing.landing_pages.manage',
            'marketing.affiliates.manage',
            'marketing.consent.manage',
        ]);
    }

    /**
     * @return array<string, array{0: string, 1: array<int, string>, 2: array<int, string>}>
     */
    public static function dashboardSections(): array
    {
        return [
            'overview' => [
                'overview',
                ['Campaign status mix', 'Planned budget compared with actual spend', 'Recent campaigns'],
                ['Campaign register', 'Landing pages by campaign', 'Referral partner register', 'Recorded preferences'],
            ],
            'campaigns' => [
                'campaigns',
                ['Campaign register', 'Save planned campaign'],
                ['Campaign status mix', 'Landing pages by campaign', 'Referral partner register', 'Recorded preferences'],
            ],
            'landing pages' => [
                'landing-pages',
                ['Publish a landing page', 'Landing pages by campaign'],
                ['Campaign status mix', 'Campaign register', 'Referral partner register', 'Recorded preferences'],
            ],
            'affiliates' => [
                'affiliates',
                ['Affiliate and referral partners', 'Referral partner register'],
                ['Campaign status mix', 'Campaign register', 'Landing pages by campaign', 'Recorded preferences'],
            ],
            'contact preferences' => [
                'consent',
                ['Marketing contact preferences', 'Recorded preferences'],
                ['Campaign status mix', 'Campaign register', 'Landing pages by campaign', 'Referral partner register'],
            ],
        ];
    }

    /**
     * @param  array<int, string>  $visible
     * @param  array<int, string>  $hidden
     */
    #[DataProvider('dashboardSections')]
    public function test_sidebar_sections_render_only_their_own_panels(string $section, array $visible, array $hidden): void
    {
        $response = $this->actingAsVerified($this->administrator)
            ->get(route('marketing.index', $section === 'overview' ? [] : ['section' => $section]))
            ->assertOk();

        $this->assertSame($section, $response->viewData('section'));

        foreach ($visible as $heading) {
            $response->assertSee($heading);
        }

        foreach ($hidden as $heading) {
            $response->assertDontSee($heading);
        }
    }

    public function test_sidebar_lists_the_dashboard_and_its_child_sections(): void
    {
        $response = $this->actingAsVerified($this->administrator)->get(route('marketing.index'))->assertOk();

        foreach (['Marketing Dashboard', 'Campaigns', 'Landing pages', 'Affiliates &amp; referrals', 'Contact preferences'] as $label) {
            $response->assertSee('data-navigation-label="'.$label.'"', false);
        }

        foreach (['landing-pages', 'affiliates', 'consent'] as $section) {
            $response->assertSee('section='.$section, false);
        }

        $response->assertSee('aria-label="Marketing sections"', false)
            ->assertSee('aria-current="page"', false);
    }

    public function test_overview_draws_the_status_donut_and_channel_bars_from_the_campaign_register(): void
    {
        $this->campaign(['name' => 'Renewal push', 'channel' => 'email', 'status' => 'active', 'budget' => 1000, 'actual_spend' => 250]);
        $this->campaign(['name' => 'Partner referral', 'channel' => 'referral', 'status' => 'planned', 'budget' => 500, 'actual_spend' => 0]);

        $this->actingAsVerified($this->administrator)
            ->get(route('marketing.index'))
            ->assertOk()
            ->assertSee('role="img" aria-label="Campaign status mix', false)
            ->assertSee('conic-gradient(', false)
            ->assertSee('marketing-legend-swatch', false)
            ->assertSee('marketing-bar-fill is-budget', false)
            ->assertSee('marketing-bar-fill is-spend', false)
            ->assertSee('50%')
            ->assertSee('25% of budget spent')
            ->assertSee('Organization totals: budget 1,500.00 · actual spend 250.00');
    }

    public function test_overview_shows_an_empty_state_before_any_campaign_exists(): void
    {
        $this->actingAsVerified($this->administrator)
            ->get(route('marketing.index'))
            ->assertOk()
            ->assertSee('No campaigns yet')
            ->assertSee('No channel figures yet')
            ->assertDontSee('conic-gradient(', false);
    }

    public function test_unknown_section_values_fall_back_to_the_overview(): void
    {
        $response = $this->actingAsVerified($this->administrator)
            ->get(route('marketing.index', ['section' => 'not-a-section']))
            ->assertOk();

        $this->assertSame('overview', $response->viewData('section'));
        $response->assertSee('Campaign status mix');
    }

    public function test_landing_pages_section_lists_pages_with_their_campaign(): void
    {
        $campaign = $this->campaign(['name' => 'Spring launch', 'channel' => 'digital', 'status' => 'active']);
        MarketingLandingPage::create([
            'organization_id' => $this->organization->id,
            'campaign_id' => $campaign->id,
            'slug' => 'spring-launch',
            'title' => 'Spring launch guide',
            'is_published' => true,
            'created_by' => $this->administrator->id,
        ]);

        $this->actingAsVerified($this->administrator)
            ->get(route('marketing.index', ['section' => 'landing-pages']))
            ->assertOk()
            ->assertSee('Spring launch guide')
            ->assertSee('Published · Campaign: Spring launch');
    }

    public function test_affiliate_section_lists_partners_and_their_approved_rate(): void
    {
        MarketingAffiliate::create([
            'organization_id' => $this->organization->id,
            'name' => 'Accra Partners',
            'code' => 'ACCRA10',
            'approved_commission_percent' => 7.5,
            'created_by' => $this->administrator->id,
        ]);

        $this->actingAsVerified($this->administrator)
            ->get(route('marketing.index', ['section' => 'affiliates']))
            ->assertOk()
            ->assertSee('Accra Partners')
            ->assertSee('ACCRA10')
            ->assertSee('7.50%');
    }

    public function test_section_forms_store_records_from_their_own_section(): void
    {
        $campaign = $this->campaign(['name' => 'Referral drive', 'channel' => 'referral']);

        $this->actingAsVerified($this->administrator)
            ->post(route('marketing.affiliates.store'), ['name' => 'Kumasi Referrals', 'code' => 'KUM01'])
            ->assertRedirect();

        $this->actingAsVerified($this->administrator)
            ->post(route('marketing.landing-pages.store'), ['campaign_id' => $campaign->id, 'title' => 'Referral landing', 'is_published' => 1])
            ->assertRedirect();

        $this->actingAsVerified($this->administrator)
            ->post(route('marketing.consents.store'), ['channel' => 'email', 'status' => 'opted_in', 'destination' => 'partner@example.test', 'source' => 'Signed partner form'])
            ->assertRedirect();

        $this->assertDatabaseHas('marketing_affiliates', ['organization_id' => $this->organization->id, 'code' => 'KUM01']);
        $this->assertDatabaseHas('marketing_landing_pages', ['campaign_id' => $campaign->id, 'title' => 'Referral landing']);
        $this->assertDatabaseHas('marketing_consents', ['organization_id' => $this->organization->id, 'destination' => 'partner@example.test']);
    }

    public function test_sections_explain_which_permission_is_needed_to_manage_records(): void
    {
        $viewer = $this->userFor($this->organization, 'Marketing Viewer', ['marketing.view']);

        $this->actingAsVerified($viewer)
            ->get(route('marketing.index', ['section' => 'campaigns']))
            ->assertOk()
            ->assertSee('Ask an administrator to grant')
            ->assertDontSee('Save planned campaign');

        $this->actingAsVerified($viewer)
            ->get(route('marketing.index', ['section' => 'consent']))
            ->assertOk()
            ->assertSee('No marketing consent records yet.');
    }

    public function test_another_organizations_campaigns_are_never_listed(): void
    {
        $foreign = Organization::create(['name' => 'Other Org', 'code' => 'OTH']);
        MarketingCampaign::create([
            'organization_id' => $foreign->id,
            'name' => 'Foreign campaign',
            'channel' => 'email',
            'status' => 'active',
        ]);

        $this->actingAsVerified($this->administrator)
            ->get(route('marketing.index', ['section' => 'campaigns']))
            ->assertOk()
            ->assertDontSee('Foreign campaign');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function campaign(array $attributes): MarketingCampaign
    {
        return MarketingCampaign::create($attributes + [
            'organization_id' => $this->organization->id,
            'name' => 'Campaign',
            'channel' => 'email',
            'status' => 'planned',
            'actual_spend' => 0,
            'created_by' => $this->administrator->id,
        ]);
    }

    /**
     * @param  array<int, string>  $permissions
     */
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
