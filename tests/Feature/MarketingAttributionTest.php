<?php

namespace Tests\Feature;

use App\Domain\CRM\LeadService;
use App\Domain\Finance\FinanceService;
use App\Domain\Marketing\TouchCaptureService;
use App\Domain\Sales\OpportunityService;
use App\Jobs\ReconcileAttributionJob;
use App\Models\Lead;
use App\Models\MarketingCampaign;
use App\Models\MarketingLandingPage;
use App\Models\MarketingTouch;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\User;
use App\Support\WorkspaceNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Phase 5: touch capture, the attribution lifecycle, Finance revenue facts and the reporting board.
 *
 * The tests follow the money: a visit is captured as a touch, a won deal is credited from Finance's own
 * documents, a deal with no touch stays in the unknown bucket, and the board refuses to show any of it
 * without the attribution view permission.
 */
class MarketingAttributionTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $manager;

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        URL::forceScheme('https');

        foreach ([
            'marketing.view',
            'marketing.analytics.view',
            'marketing.attribution.view',
            'marketing.attribution.manage',
        ] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $managerRole = Role::firstOrCreate(['name' => 'Attribution Manager', 'guard_name' => 'web']);
        $managerRole->givePermissionTo(['marketing.attribution.view', 'marketing.attribution.manage']);
        $viewerRole = Role::firstOrCreate(['name' => 'Attribution Viewer', 'guard_name' => 'web']);
        $viewerRole->givePermissionTo(['marketing.attribution.view']);

        $this->organization = Organization::create(['name' => 'GWO SEVO', 'code' => 'GWO']);
        $this->manager = $this->userFor($managerRole);
        $this->viewer = $this->userFor($viewerRole);
    }

    public function test_a_landing_page_visit_is_captured_as_the_touch_the_form_submission_carries(): void
    {
        $campaign = $this->campaign();
        MarketingLandingPage::create([
            'organization_id' => $this->organization->id,
            'campaign_id' => $campaign->id,
            'slug' => 'spring-growth',
            'title' => 'Spring growth',
            'is_published' => true,
        ]);

        $this->get(route('marketing.landing.show', [
            'slug' => 'spring-growth',
            'utm_source' => 'google',
            'utm_medium' => 'cpc',
            'utm_campaign' => 'spring',
            'utm_content' => 'search-ad',
            'gclid' => 'gclid-abc-123',
        ]))->assertOk();

        $this->post(route('marketing.landing.leads.store', ['slug' => 'spring-growth']), [
            'first_name' => 'Ama',
            'last_name' => 'Mensah',
            'email' => 'ama@example.test',
            'utm_source' => 'meta',
            'utm_medium' => 'paid_social',
            'utm_campaign' => 'spring',
        ])->assertRedirect(route('marketing.landing.show', 'spring-growth'));

        $lead = Lead::query()->sole();
        $this->assertSame($campaign->id, $lead->marketing_campaign_id);
        $this->assertSame('campaign', $lead->source);

        // Only the standard tracking fields are kept, and the campaign value stays a reportable label.
        $first = MarketingTouch::query()->where('position', 'first')->sole();
        $this->assertSame('google', $first->source);
        $this->assertSame('cpc', $first->medium);
        $this->assertSame('spring', $first->campaign);
        $this->assertSame('search-ad', $first->content);
        $this->assertSame('gclid', $first->click_id_type);
        $this->assertSame($campaign->id, $first->marketing_campaign_id);
        $this->assertSame($lead->id, $first->lead_id);
        $this->assertSame('unknown', $first->consent_status);

        $last = MarketingTouch::query()->where('position', 'last')->sole();
        $this->assertSame('meta', $last->source);
        $this->assertSame('paid_social', $last->medium);

        // One row per position: a replayed arrival never writes a second touch.
        $this->assertSame(2, MarketingTouch::query()->count());
    }

    public function test_a_provider_lead_form_touch_is_built_from_the_webhook_event(): void
    {
        $touches = app(TouchCaptureService::class)->fromProvider('facebook_lead_ads', [
            'source' => 'meta',
            'medium' => 'lead_ads',
            'event_key' => 'facebook:123456789:9988776655',
            'occurred_at' => now()->subMinutes(5),
        ]);

        $this->assertCount(1, $touches);
        $this->assertSame('meta', $touches[0]['source']);
        $this->assertSame('lead_ads', $touches[0]['medium']);
        $this->assertSame('facebook_lead_ads', $touches[0]['intake']);
        $this->assertSame('facebook:123456789:9988776655', $touches[0]['event_key']);

        // An event that carries no marketing evidence is not stored as a touch.
        $this->assertSame([], app(TouchCaptureService::class)->fromProvider('facebook_lead_ads', []));
    }

    public function test_a_ticked_consent_box_is_recorded_on_the_touch_and_in_the_consent_register(): void
    {
        $campaign = $this->campaign();
        MarketingLandingPage::create([
            'organization_id' => $this->organization->id,
            'campaign_id' => $campaign->id,
            'slug' => 'consent-growth',
            'title' => 'Consent growth',
            'is_published' => true,
        ]);

        $this->post(route('marketing.landing.leads.store', ['slug' => 'consent-growth']), [
            'first_name' => 'Adjoa',
            'last_name' => 'Owusu',
            'email' => 'adjoa@example.test',
            'phone' => '+233201112223',
            'utm_source' => 'google',
            'utm_medium' => 'cpc',
            'utm_campaign' => 'spring',
            'email_consent' => '1',
            'sms_consent' => '1',
        ])->assertRedirect(route('marketing.landing.show', 'consent-growth'));

        $lead = Lead::query()->sole();

        // Consent is recorded exactly as it was asserted: both boxes were ticked, so the touch says granted.
        $touch = MarketingTouch::query()->where('lead_id', $lead->id)->sole();
        $this->assertSame('granted', $touch->consent_status);

        $this->assertDatabaseHas('marketing_consents', [
            'organization_id' => $this->organization->id,
            'lead_id' => $lead->id,
            'channel' => 'email',
            'destination' => 'adjoa@example.test',
            'status' => 'opted_in',
        ]);
        $this->assertDatabaseHas('marketing_consents', [
            'organization_id' => $this->organization->id,
            'lead_id' => $lead->id,
            'channel' => 'sms',
            'status' => 'opted_in',
        ]);
    }

    private function campaign(): MarketingCampaign
    {
        return MarketingCampaign::create([
            'organization_id' => $this->organization->id,
            'name' => 'Spring growth',
            'channel' => 'digital',
            'status' => 'active',
        ]);
    }

    private function userFor(Role $role): User
    {
        $user = User::factory()->create(['status' => 'active', 'active_organization_id' => $this->organization->id]);
        $user->organizations()->attach($this->organization->id, ['scope' => 'organization']);
        $user->assignRole($role);

        return $user;
    }

    private function leadWithTouch(?string $source = 'google'): Lead
    {
        $touches = $source === null
            ? []
            : app(TouchCaptureService::class)->fromProvider('facebook_lead_ads', [
                'source' => $source,
                'medium' => 'cpc',
                'campaign' => 'spring',
                'event_key' => 'test-touch-'.uniqid(),
                'occurred_at' => now()->subHour(),
            ]);

        return app(LeadService::class)->create([
            'organization_id' => $this->organization->id,
            'first_name' => 'Kofi',
            'last_name' => 'Boateng',
            'email' => uniqid('kofi').'@example.test',
            'company_name' => 'Acme Ghana',
            'source' => 'campaign',
        ], $this->manager, $touches);
    }

    private function wonDeal(?Lead $lead = null, float $amount = 12000): Opportunity
    {
        $service = app(OpportunityService::class);
        $deal = $service->create([
            'organization_id' => $this->organization->id,
            'name' => 'Acme retainer',
            'amount' => $amount,
            'stage' => 'new',
            'lead_id' => $lead?->id,
            'owner_id' => $this->manager->id,
        ], $this->manager);
        $service->moveStage($deal->refresh(), 'won', $this->manager);

        return $deal->refresh();
    }

    private function issuedInvoice(Opportunity $deal, float $net): int
    {
        return app(FinanceService::class)->createInvoice(
            $this->organization->id,
            $this->manager->id,
            [
                'customer_name' => 'Acme Ghana',
                'currency' => 'GHS',
                'invoice_date' => today()->toDateString(),
                'due_date' => today()->addDays(14)->toDateString(),
                'opportunity_id' => $deal->id,
            ],
            [['description' => 'Retainer', 'quantity' => 1, 'unit_price' => $net, 'tax_code_id' => null]],
            'issued'
        );
    }

    public function test_a_won_deal_is_credited_from_finance_documents_and_reconciled(): void
    {
        $lead = $this->leadWithTouch();
        $deal = $this->wonDeal($lead, 12000);
        $invoice = $this->issuedInvoice($deal, 1000);

        $this->artisan('marketing:reconcile-attribution')->assertExitCode(0);

        $booked = DB::table('revenue_facts')->where('opportunity_id', $deal->id)->where('basis', 'booked')->sole();
        $this->assertEqualsWithDelta(1000.0, (float) $booked->amount, 0.000001);
        $this->assertSame('GHS', $booked->currency);
        $this->assertEqualsWithDelta(1000.0, (float) $booked->converted_amount, 0.000001);

        // A posted payment is the collected basis; an issued credit note is stored as a negative refund.
        $paymentId = DB::table('finance_payments')->insertGetId([
            'organization_id' => $this->organization->id,
            'customer_name' => 'Acme Ghana',
            'currency' => 'GHS',
            'paid_on' => today()->toDateString(),
            'amount' => 600,
            'status' => 'posted',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('finance_payment_allocations')->insert([
            'payment_id' => $paymentId,
            'invoice_id' => $invoice,
            'amount' => 600,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('finance_credit_notes')->insert([
            'organization_id' => $this->organization->id,
            'invoice_id' => $invoice,
            'reference' => 'CRN-00001',
            'reason' => 'Service adjustment',
            'subtotal' => 100,
            'tax_total' => 0,
            'total' => 100,
            'status' => 'issued',
            'issued_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('marketing:reconcile-attribution')->assertExitCode(0);

        $collected = DB::table('revenue_facts')->where('opportunity_id', $deal->id)->where('basis', 'collected')->sole();
        $this->assertEqualsWithDelta(600.0, (float) $collected->amount, 0.000001);

        $refund = DB::table('revenue_facts')->where('opportunity_id', $deal->id)->where('basis', 'refund')->sole();
        $this->assertEqualsWithDelta(-100.0, (float) $refund->amount, 0.000001);

        // Re-running never adds the same invoice, payment or credit note twice.
        $this->assertSame(3, DB::table('revenue_facts')->where('opportunity_id', $deal->id)->count());
    }

    public function test_the_credit_and_reconciliation_tabs_report_the_finance_amount(): void
    {
        $lead = $this->leadWithTouch();
        $deal = $this->wonDeal($lead, 12000);
        $this->issuedInvoice($deal, 1000);

        $this->artisan('marketing:reconcile-attribution')->assertExitCode(0);

        // One credit per model and basis, pointed at the stored touch and priced from Finance.
        $credits = \App\Models\AttributionResult::query()->where('opportunity_id', $deal->id)->get();
        $this->assertCount(4, $credits);
        $credit = $credits->firstWhere('basis', 'booked');
        $this->assertNotNull($credit->marketing_touch_id);
        $this->assertEqualsWithDelta(1000.0, (float) $credit->revenue, 0.000001);
        $this->assertSame('GHS', $credit->currency);

        $this->actingAsVerified($this->manager)
            ->get(route('marketing.attribution.index', ['tab' => 'credits']))
            ->assertOk()
            ->assertSee('Credit by model')
            ->assertSee('GHS 1,000.00')
            ->assertSee('google');

        $this->actingAsVerified($this->manager)
            ->get(route('marketing.attribution.index', ['tab' => 'reconciliation']))
            ->assertOk()
            ->assertSee('Finance reconciliation')
            ->assertSee('Reconciled');
    }

    public function test_a_deal_with_no_stored_touch_is_kept_in_the_unknown_bucket(): void
    {
        $lead = $this->leadWithTouch(null);
        $deal = $this->wonDeal($lead, 5000);
        $this->issuedInvoice($deal, 500);

        $this->artisan('marketing:reconcile-attribution')->assertExitCode(0);

        $credits = \App\Models\AttributionResult::query()->where('opportunity_id', $deal->id)->get();
        $this->assertCount(4, $credits);
        $this->assertTrue($credits->every(fn ($credit) => $credit->marketing_touch_id === null));
        $this->assertEqualsWithDelta(500.0, (float) $credits->firstWhere('basis', 'booked')->revenue, 0.000001);

        $this->actingAsVerified($this->manager)
            ->get(route('marketing.attribution.index', ['tab' => 'credits']))
            ->assertOk()
            ->assertSee('no stored touch');
    }


    public function test_the_board_needs_the_view_permission_and_the_feature_switch(): void
    {
        $this->actingAsVerified($this->viewer)
            ->get(route('marketing.attribution.index'))
            ->assertOk()
            ->assertSee('Step conversion')
            ->assertSee('Finance reconciliation');

        $outsider = $this->userFor(Role::firstOrCreate(['name' => 'No Attribution', 'guard_name' => 'web']));
        $this->actingAsVerified($outsider)
            ->get(route('marketing.attribution.index'))
            ->assertForbidden();

        config(['erp.features.marketing_attribution' => false]);
        $this->actingAsVerified($this->viewer)
            ->get(route('marketing.attribution.index'))
            ->assertNotFound();
    }

    public function test_refreshing_the_board_queues_a_reconciliation_and_needs_the_manage_permission(): void
    {
        Queue::fake();

        $this->actingAsVerified($this->viewer)
            ->post(route('marketing.attribution.refresh'))
            ->assertForbidden();
        Queue::assertNothingPushed();

        $this->actingAsVerified($this->manager)
            ->from(route('marketing.attribution.index'))
            ->post(route('marketing.attribution.refresh'))
            ->assertRedirect(route('marketing.attribution.index'))
            ->assertSessionHas('success');

        Queue::assertPushed(ReconcileAttributionJob::class, fn (ReconcileAttributionJob $job) => $job->organizationId === $this->organization->id);
    }

    public function test_the_navigation_lists_attribution_only_for_a_user_who_may_see_it(): void
    {
        $managerNav = collect(app(WorkspaceNavigation::class)->groups($this->manager)['Marketing & Digital Analytics'] ?? [])->pluck('label')->all();
        $this->assertContains('Attribution', $managerNav);

        $outsider = $this->userFor(Role::firstOrCreate(['name' => 'No Attribution', 'guard_name' => 'web']));
        $outsiderNav = collect(app(WorkspaceNavigation::class)->groups($outsider)['Marketing & Digital Analytics'] ?? [])->pluck('label')->all();
        $this->assertNotContains('Attribution', $outsiderNav);
    }


}
