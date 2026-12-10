<?php

namespace Tests\Feature;

use App\Domain\CRM\LeadService;
use App\Domain\Marketing\AlertEvaluator;
use App\Domain\Marketing\BriefingPeriod;
use App\Domain\Marketing\ExecutiveKpiService;
use App\Domain\Marketing\InsightGenerator;
use App\Domain\Marketing\InsightSnapshot;
use App\Domain\Marketing\InsightValidator;
use App\Domain\Sales\OpportunityService;
use App\Jobs\DeliverBriefingJob;
use App\Jobs\GenerateInsightJob;
use App\Models\AdAccount;
use App\Models\AdDailyFact;
use App\Models\AlertEvent;
use App\Models\AlertRule;
use App\Models\ExecutiveBriefing;
use App\Models\ExecutiveBriefingDelivery;
use App\Models\ExecutiveBriefingOptout;
use App\Models\GoogleAnalyticsConnection;
use App\Models\GoogleAnalyticsDailyFact;
use App\Models\InsightRun;
use App\Models\KpiTarget;
use App\Models\KpiTargetRevision;
use App\Models\Lead;
use App\Models\MarketingPlatformConnection;
use App\Models\Opportunity;
use App\Models\Organization;
use App\Models\RevenueFact;
use App\Models\User;
use App\Notifications\ExecutiveBriefingReady;
use App\Support\WorkspaceNavigation;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Phase 6: the executive board, targets, complete-window alerts, reviewed AI insights and briefings.
 *
 * The tests follow the controls rather than the layout: figures reconcile with the stored facts, a
 * target keeps its history, an alert fires once per window, an AI claim that cites an unknown metric
 * is flagged instead of approved, a restricted product is refused before the model is called, and a
 * provider outage leaves the deterministic board usable.
 */
class ExecutiveIntelligenceTest extends TestCase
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
            'executive.view', 'executive.manage', 'alerts.manage', 'insights.generate', 'insights.review',
            'leads.view', 'opportunities.view', 'marketing.attribution.view',
        ] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $managerRole = Role::firstOrCreate(['name' => 'Executive Manager', 'guard_name' => 'web']);
        $managerRole->givePermissionTo(['executive.view', 'executive.manage', 'alerts.manage', 'insights.generate', 'insights.review']);
        $viewerRole = Role::firstOrCreate(['name' => 'Executive Viewer', 'guard_name' => 'web']);
        $viewerRole->givePermissionTo(['executive.view']);

        $this->organization = Organization::create(['name' => 'GWO SEVO', 'code' => 'GWO']);
        $this->manager = $this->userFor($managerRole);
        $this->viewer = $this->userFor($viewerRole);
    }

    public function test_the_executive_board_compares_complete_periods_and_keeps_platform_conversions_apart(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-08 10:00:00'));
        $product = 'Acme Cloud';
        $ga = $this->gaConnection($product);
        $ads = $this->adAccount($product);

        $this->sessions($ga, '2026-12-03', 250);
        $this->sessions($ga, '2026-11-26', 100);
        $this->adDay($ads, '2026-12-03', ['impressions' => 1000, 'clicks' => 50, 'conversions' => 5, 'spend' => 200, 'value' => 800]);
        $this->adDay($ads, '2026-11-26', ['impressions' => 500, 'clicks' => 25, 'conversions' => 2, 'spend' => 100, 'value' => 300]);

        $this->lead('2026-12-02');
        $this->lead('2026-12-04');
        $this->lead('2026-12-05');
        $this->lead('2026-11-26');

        $current = $this->wonDeal('2026-12-05');
        $previous = $this->wonDeal('2026-11-25');
        $this->revenue($current, 1000, '2026-12-05');
        $this->revenue($previous, 400, '2026-11-25');

        $this->actingAsVerified($this->manager)
            ->get(route('marketing.intelligence.index', ['from' => '2026-12-01', 'to' => '2026-12-07']))
            ->assertOk()
            ->assertSee('Executive overview')
            ->assertSee('Platform conversions')
            ->assertSee('CRM won deals')
            ->assertSee('GHS 200.00')
            ->assertSee('GHS 1,000.00')
            ->assertSee('Data coverage and freshness')
            ->assertSee('Google Analytics 4');
    }

    public function test_a_target_is_kept_per_period_and_every_revision_is_preserved(): void
    {
        $payload = [
            'metric' => 'leads',
            'product_name' => '',
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'target' => 25,
            'unit' => 'count',
            'direction' => 'up',
        ];

        $this->actingAsVerified($this->manager)->post(route('marketing.intelligence.targets.store'), $payload)->assertSessionHas('success');
        $this->actingAsVerified($this->manager)->post(route('marketing.intelligence.targets.store'), [...$payload, 'target' => 40])->assertSessionHas('success');

        $target = KpiTarget::query()->sole();
        $this->assertSame(40.0, (float) $target->target);
        $this->assertSame(2, KpiTargetRevision::query()->count());
        $revisions = KpiTargetRevision::query()->orderBy('id')->get();
        $this->assertNull($revisions[0]->previous_target);
        $this->assertEqualsWithDelta(25.0, (float) $revisions[1]->previous_target, 0.000001);
        $this->assertEqualsWithDelta(40.0, (float) $revisions[1]->target, 0.000001);
    }

    public function test_a_target_unit_that_does_not_match_the_metric_is_refused(): void
    {
        $this->actingAsVerified($this->manager)->post(route('marketing.intelligence.targets.store'), [
            'metric' => 'leads',
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'target' => 10,
            'unit' => 'currency',
            'direction' => 'up',
        ])->assertStatus(422);

        $this->assertSame(0, KpiTarget::query()->count());
    }

    public function test_an_alert_fires_once_per_window_respects_its_cooldown_and_keeps_quiet_below_its_minimum(): void
    {
        $ga = $this->gaConnection('Acme Cloud');
        // A one-day window makes the next evaluation a different window, which is what lets the
        // cooldown be observed separately from the rule-and-window unique key.
        $this->sessions($ga, '2026-12-06', 100);
        $this->sessions($ga, '2026-12-07', 10);
        $this->sessions($ga, '2026-12-08', 1);

        $rule = AlertRule::create([
            'organization_id' => $this->organization->id,
            'name' => 'Traffic collapse',
            'product_name' => '',
            'metric' => 'sessions',
            'direction' => 'drop',
            'threshold' => 50,
            'min_volume' => 0,
            'window_days' => 1,
            'cooldown_minutes' => 1440,
            'team' => 'Marketing',
            'recipient_user_ids' => [$this->manager->id],
            'is_enabled' => true,
        ]);

        $evaluator = app(AlertEvaluator::class);

        // The same window is evaluated twice: the rule-and-window key stores one event.
        $this->assertSame(1, $evaluator->evaluate($this->organization->id, CarbonImmutable::parse('2026-12-08 06:00:00'))['triggered']);
        $this->assertSame(0, $evaluator->evaluate($this->organization->id, CarbonImmutable::parse('2026-12-08 07:00:00'))['triggered']);
        $this->assertSame(1, AlertEvent::query()->count());

        // A new window inside the 24-hour cooldown is suppressed.
        $this->assertSame(0, $evaluator->evaluate($this->organization->id, CarbonImmutable::parse('2026-12-09 01:00:00'))['triggered']);
        $this->assertSame(1, AlertEvent::query()->count());

        // Once the cooldown has passed, the next window may alert again.
        $this->assertSame(1, $evaluator->evaluate($this->organization->id, CarbonImmutable::parse('2026-12-09 07:00:00'))['triggered']);
        $this->assertSame(2, AlertEvent::query()->count());

        // A rule whose minimum sample is not met writes nothing further.
        AlertRule::create([
            'organization_id' => $this->organization->id,
            'name' => 'Too quiet to alert',
            'metric' => 'sessions',
            'direction' => 'drop',
            'threshold' => 10,
            'min_volume' => 10000,
            'window_days' => 1,
            'cooldown_minutes' => 0,
            'is_enabled' => true,
        ]);

        $this->assertSame(0, $evaluator->evaluate($this->organization->id, CarbonImmutable::parse('2026-12-10 08:00:00'))['triggered']);
        $this->assertSame(2, AlertEvent::query()->count());
        $this->assertSame('Marketing', $rule->fresh()->team);
    }

    public function test_an_insight_that_cites_an_unknown_metric_is_flagged_and_cannot_be_approved(): void
    {
        config(['erp.executive.ai.enabled' => true, 'erp.executive.ai.api_key' => 'test-key']);
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => json_encode([
            'summary' => 'Traffic changed.',
            'observations' => [[
                'metric_id' => 'imaginary_metric',
                'value' => 999,
                'period' => '2026-12-01 to 2026-12-07',
                'claim' => 'Traffic doubled.',
            ]],
            'hypotheses' => [],
            'recommendations' => [],
            'uncertainty' => 'low',
        ])]]]], 200)]);
        Queue::fake();

        $this->actingAsVerified($this->manager)
            ->post(route('marketing.intelligence.insights.store'), ['from' => '2026-12-01', 'to' => '2026-12-07'])
            ->assertSessionHas('success');

        $run = InsightRun::query()->sole();
        Queue::assertPushed(GenerateInsightJob::class, fn (GenerateInsightJob $job) => $job->insightRunId === $run->id);

        // The same request inside ten minutes reuses the waiting run instead of calling the model twice.
        $this->actingAsVerified($this->manager)
            ->post(route('marketing.intelligence.insights.store'), ['from' => '2026-12-01', 'to' => '2026-12-07'])
            ->assertSessionHas('success');
        $this->assertSame(1, InsightRun::query()->count());

        (new GenerateInsightJob($run->id))->handle(app(InsightGenerator::class), app(InsightValidator::class));

        $run->refresh();
        $this->assertSame('flagged', $run->review_status);
        $this->assertStringContainsString('unknown metric', implode(' ', (array) $run->validation_issues));
        $this->assertNotNull($run->output);

        $this->actingAsVerified($this->manager)
            ->put(route('marketing.intelligence.insights.review', $run->id), ['decision' => 'approved'])
            ->assertStatus(422);

        $this->actingAsVerified($this->manager)
            ->put(route('marketing.intelligence.insights.review', $run->id), ['decision' => 'rejected', 'note' => 'Unsupported claim.'])
            ->assertSessionHas('success');

        $this->assertSame('rejected', $run->fresh()->review_status);
    }

    public function test_a_restricted_product_is_refused_before_the_model_is_called(): void
    {
        Queue::fake();

        $this->actingAsVerified($this->manager)
            ->post(route('marketing.intelligence.insights.store'), [
                'product_name' => 'Unmapped Product',
                'from' => '2026-12-01',
                'to' => '2026-12-07',
            ])
            ->assertForbidden();

        Queue::assertNothingPushed();
        $this->assertSame(0, InsightRun::query()->count());
    }

    public function test_a_provider_outage_leaves_the_dashboard_usable_and_the_run_failed(): void
    {
        config(['erp.executive.ai.enabled' => true, 'erp.executive.ai.api_key' => 'test-key']);
        Http::fake(['*' => Http::response('', 503)]);

        $snapshot = app(InsightSnapshot::class)->build($this->organization->id, '', '2026-12-01', '2026-12-07');
        $run = InsightRun::create([
            'organization_id' => $this->organization->id,
            'requested_by' => $this->manager->id,
            'scope' => ['product' => '', 'from' => '2026-12-01', 'to' => '2026-12-07'],
            'snapshot_hash' => $snapshot['snapshot_hash'],
            'input_snapshot' => $snapshot,
            'review_status' => 'queued',
        ]);

        (new GenerateInsightJob($run->id))->handle(app(InsightGenerator::class), app(InsightValidator::class));

        $run->refresh();
        $this->assertSame('failed', $run->review_status);
        $this->assertStringContainsString('unavailable', (string) $run->error);
        $this->assertStringNotContainsString('test-key', (string) $run->error);

        $this->actingAsVerified($this->manager)
            ->get(route('marketing.intelligence.index'))
            ->assertOk()
            ->assertSee('Executive overview');
    }

    public function test_a_weekly_briefing_covers_the_previous_complete_week_and_records_each_delivery(): void
    {
        Notification::fake();
        Queue::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-08 06:00:00'));

        $briefing = ExecutiveBriefing::create([
            'organization_id' => $this->organization->id,
            'name' => 'Weekly executive pack',
            'product_name' => '',
            'cadence' => 'weekly',
            'timezone' => 'UTC',
            'weekday' => 1,
            'day_of_month' => 1,
            'recipient_user_ids' => [$this->manager->id, $this->viewer->id],
            'include_insights' => false,
            'is_active' => true,
            'next_run_at' => '2026-12-08 06:00:00',
            'created_by' => $this->manager->id,
        ]);
        ExecutiveBriefingOptout::create(['organization_id' => $this->organization->id, 'user_id' => $this->viewer->id]);

        $this->artisan('marketing:deliver-briefings', ['--organization' => $this->organization->id])->assertExitCode(0);

        Queue::assertPushed(DeliverBriefingJob::class, fn (DeliverBriefingJob $job) => $job->briefingId === $briefing->id
            && $job->occurrenceKey === 'weekly:2026-11-30');

        (new DeliverBriefingJob($briefing->id, 'weekly:2026-11-30'))
            ->handle(app(ExecutiveKpiService::class), app(BriefingPeriod::class));

        $delivery = ExecutiveBriefingDelivery::query()->sole();
        $this->assertSame($this->manager->id, $delivery->recipient_id);
        $this->assertSame('sent', $delivery->status);
        $this->assertNotNull($delivery->sent_at);

        Notification::assertSentTo($this->manager, ExecutiveBriefingReady::class);
        Notification::assertNotSentTo($this->viewer, ExecutiveBriefingReady::class);

        $briefing->refresh();
        $this->assertNotNull($briefing->next_run_at);
        $this->assertNotNull($briefing->last_sent_at);

        $signed = URL::temporarySignedRoute('marketing.intelligence.briefing', now()->addDays(14), [
            'briefing' => $briefing->id,
            'occurrence' => 'weekly:2026-11-30',
        ]);
        $this->actingAsVerified($this->manager)->get($signed)->assertOk()->assertSee('Key figures');
        $this->actingAsVerified($this->manager)
            ->get(route('marketing.intelligence.briefing', ['briefing' => $briefing->id, 'occurrence' => 'weekly:2026-11-30']))
            ->assertForbidden();

        // A signed link still checks the reader's permission, so forwarding the mail opens nothing.
        $outsider = $this->userFor(Role::firstOrCreate(['name' => 'No Executive', 'guard_name' => 'web']));
        $this->actingAsVerified($outsider)->get($signed)->assertForbidden();

        // The monthly cadence covers the previous calendar month, not the current one.
        $monthly = new ExecutiveBriefing(['cadence' => 'monthly', 'timezone' => 'UTC']);
        $monthPeriod = app(BriefingPeriod::class)->previous($monthly, CarbonImmutable::parse('2026-12-08 06:00:00'));
        $this->assertSame('2026-11-01', $monthPeriod['from']);
        $this->assertSame('2026-11-30', $monthPeriod['to']);
        $this->assertSame('monthly:2026-11', $monthPeriod['key']);
    }

    public function test_the_board_needs_its_permissions_and_the_feature_flag_and_lists_its_menu(): void
    {
        $this->actingAsVerified($this->viewer)
            ->get(route('marketing.intelligence.index'))
            ->assertOk()
            ->assertSee('Executive overview');

        // A viewer may read but not configure a target or an alert rule.
        $this->actingAsVerified($this->viewer)
            ->post(route('marketing.intelligence.targets.store'), [
                'metric' => 'leads',
                'period_start' => '2026-12-01',
                'period_end' => '2026-12-31',
                'target' => 10,
                'unit' => 'count',
                'direction' => 'up',
            ])
            ->assertForbidden();

        $outsider = $this->userFor(Role::firstOrCreate(['name' => 'No Executive', 'guard_name' => 'web']));
        $this->actingAsVerified($outsider)
            ->get(route('marketing.intelligence.index'))
            ->assertForbidden();

        $managerNav = collect(app(WorkspaceNavigation::class)->groups($this->manager)['Marketing & Digital Analytics'] ?? [])->pluck('label')->all();
        $this->assertContains('Executive Dashboard', $managerNav);
        $this->assertContains('AI insights', $managerNav);

        $outsiderNav = collect(app(WorkspaceNavigation::class)->groups($outsider)['Marketing & Digital Analytics'] ?? [])->pluck('label')->all();
        $this->assertNotContains('Executive Dashboard', $outsiderNav);

        config(['erp.features.marketing_intelligence' => false]);
        $this->actingAsVerified($this->viewer)
            ->get(route('marketing.intelligence.index'))
            ->assertNotFound();
    }

    private function userFor(Role $role): User
    {
        $user = User::factory()->create(['status' => 'active', 'active_organization_id' => $this->organization->id]);
        $user->organizations()->attach($this->organization->id, ['scope' => 'organization']);
        $user->assignRole($role);

        return $user;
    }

    private function lead(string $date): Lead
    {
        $lead = app(LeadService::class)->create([
            'organization_id' => $this->organization->id,
            'first_name' => 'Kofi',
            'last_name' => 'Boateng',
            'email' => uniqid('kofi').'@example.test',
            'company_name' => 'Acme Ghana',
            'source' => 'campaign',
        ], $this->manager, []);

        DB::table('leads')->where('id', $lead->id)->update([
            'created_at' => $date.' 10:00:00',
            'updated_at' => $date.' 10:00:00',
        ]);

        return $lead->refresh();
    }

    private function wonDeal(string $closedAt): Opportunity
    {
        $deal = app(OpportunityService::class)->create([
            'organization_id' => $this->organization->id,
            'name' => 'Acme retainer '.uniqid(),
            'amount' => 12000,
            'stage' => 'new',
            'owner_id' => $this->manager->id,
        ], $this->manager);

        DB::table('opportunities')->where('id', $deal->id)->update(['created_at' => $closedAt.' 09:00:00']);
        $deal->forceFill(['stage' => 'won', 'closed_at' => $closedAt.' 17:00:00'])->save();

        return $deal;
    }

    private function revenue(Opportunity $deal, float $amount, string $eventDate): void
    {
        RevenueFact::create([
            'organization_id' => $this->organization->id,
            'opportunity_id' => $deal->id,
            'source_event_id' => uniqid('invoice-'),
            'basis' => 'booked',
            'amount' => $amount,
            'tax_amount' => 0,
            'currency' => 'GHS',
            'event_date' => $eventDate,
            'converted_amount' => $amount,
            'fx_rate' => 1,
            'fx_date' => $eventDate,
            'captured_at' => now(),
        ]);
    }

    private function gaConnection(string $product): GoogleAnalyticsConnection
    {
        return GoogleAnalyticsConnection::create([
            'organization_id' => $this->organization->id,
            'is_active' => true,
            'property_id' => substr(uniqid('41'), 0, 12),
            'product_name' => $product,
            'display_name' => $product,
            'timezone' => 'UTC',
            'currency' => 'GHS',
            'platform' => 'website',
        ]);
    }

    private function sessions(GoogleAnalyticsConnection $connection, string $date, int $sessions): void
    {
        GoogleAnalyticsDailyFact::create([
            'organization_id' => $this->organization->id,
            'google_analytics_connection_id' => $connection->id,
            'report' => 'overview',
            'block' => 'totals',
            'dimension_hash' => 'all',
            'dimension_value' => null,
            'fact_date' => $date,
            'metrics' => ['sessions' => $sessions, 'activeUsers' => $sessions],
            'fetched_at' => now(),
        ]);
    }

    private function adAccount(string $product): AdAccount
    {
        $connection = MarketingPlatformConnection::create([
            'organization_id' => $this->organization->id,
            'provider' => 'google_ads',
            'account_identifier' => uniqid('acct-'),
            'label' => 'Google Ads',
            'credentials' => ['refresh_token' => 'test-refresh-token'],
            'is_active' => true,
            'connected_at' => now(),
        ]);

        return AdAccount::create([
            'organization_id' => $this->organization->id,
            'marketing_platform_connection_id' => $connection->id,
            'provider' => 'google_ads',
            'product_name' => $product,
            'attribution_window' => 'provider_default',
            'currency' => 'GHS',
            'timezone' => 'UTC',
            'is_active' => true,
        ]);
    }

    private function adDay(AdAccount $account, string $date, array $values): void
    {
        AdDailyFact::create([
            'organization_id' => $this->organization->id,
            'ad_account_id' => $account->id,
            'provider' => 'google_ads',
            'level' => 'campaign',
            'external_id' => 'campaign-1',
            'entity_name' => 'Brand search',
            'fact_date' => $date,
            'currency' => 'GHS',
            'timezone' => 'UTC',
            'attribution_window' => 'provider_default',
            'impressions' => $values['impressions'],
            'clicks' => $values['clicks'],
            'spend' => $values['spend'],
            'reported_conversions' => $values['conversions'],
            'conversion_value' => $values['value'],
            'action_type' => 'purchase',
            'converted_spend' => $values['spend'],
            'converted_value' => $values['value'],
            'captured_at' => now(),
        ]);
    }
}
