<?php

namespace Tests\Feature;

use App\Domain\Integrations\AnalyticsSyncService;
use App\Domain\Integrations\RefreshTokenService;
use App\Jobs\DeliverReportJob;
use App\Jobs\ExportReportJob;
use App\Jobs\SyncPropertyReportJob;
use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleAnalyticsConnection;
use App\Models\GoogleAnalyticsDailyFact;
use App\Models\GoogleAnalyticsReportExport;
use App\Models\GoogleAnalyticsReportSchedule;
use App\Models\GoogleAnalyticsReportSnapshot;
use App\Models\GoogleAnalyticsSavedReport;
use App\Models\GoogleAnalyticsSyncRun;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\AnalyticsReportReady;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use ZipArchive;

/**
 * Phase 2 of the GA4 work, exercised through the acceptance plan in the specification.
 *
 * P2-01 replayed chunk, P2-02 rate limit and retry cap, P2-03 revoked authorisation, P2-04 recipient
 * access removed before a send, plus the scheduling, export, delivery and health behaviour the module
 * promises. The provider is always faked, so no test can spend a real Google Analytics quota.
 */
class AnalyticsAutomationTest extends TestCase
{
    use RefreshDatabase;

    private const METRICS = [
        'activeUsers' => 150, 'newUsers' => 60, 'sessions' => 200, 'screenPageViews' => 500,
        'engagedSessions' => 100, 'keyEvents' => 10, 'engagementRate' => 1.0,
        'userEngagementDuration' => 1200, 'eventCount' => 50,
    ];

    private Organization $organization;

    private User $administrator;

    private User $analyst;

    protected function setUp(): void
    {
        parent::setUp();
        URL::forceScheme('https');
        Storage::fake('local');

        foreach ([
            'marketing.view',
            'marketing.analytics.view',
            'marketing.analytics.manage',
            'marketing.analytics.sync.manage',
            'marketing.analytics.export',
            'marketing.analytics.schedule',
        ] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->organization = Organization::create(['name' => 'GWO SEVO', 'code' => 'GWO']);
        $this->administrator = $this->userFor($this->organization, 'Administrator', [
            'marketing.view',
            'marketing.analytics.view',
            'marketing.analytics.manage',
            'marketing.analytics.sync.manage',
            'marketing.analytics.export',
            'marketing.analytics.schedule',
        ]);
        $this->analyst = $this->userFor($this->organization, 'Marketing Analyst', [
            'marketing.view',
            'marketing.analytics.view',
        ]);
    }

    public function test_the_reports_hub_requires_the_analytics_view_permission(): void
    {
        $withoutAnalytics = $this->userFor($this->organization, 'Campaign Planner', ['marketing.view']);

        $this->actingAsVerified($withoutAnalytics)->get(route('marketing.analytics.reports.index'))->assertForbidden();

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.analytics.reports.index'))
            ->assertOk()
            ->assertSee('Reports &amp; sync health', false)
            ->assertSee('Sync health')
            ->assertSee('Saved reports')
            ->assertSee('Delivery schedules')
            ->assertSee('Export history');

        // The page renders stored definitions, schedules, exports and runs, not only empty states.
        $saved = GoogleAnalyticsSavedReport::query()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Weekly acquisition',
            'report' => 'acquisition',
            'period_kind' => 'last_7_days',
            'version' => 3,
            'definition' => ['report' => 'acquisition'],
            'created_by' => $this->administrator->id,
        ]);
        GoogleAnalyticsReportSchedule::query()->create([
            'organization_id' => $this->organization->id,
            'google_analytics_saved_report_id' => $saved->id,
            'report' => 'acquisition',
            'frequency' => 'weekly',
            'recipient_user_ids' => [$this->administrator->id],
            'filters' => ['report' => 'acquisition', 'period_kind' => 'last_7_days'],
            'format' => 'xlsx',
            'is_active' => true,
            'next_run_at' => now()->addWeek(),
            'created_by' => $this->administrator->id,
        ]);
        GoogleAnalyticsReportExport::query()->create([
            'organization_id' => $this->organization->id,
            'google_analytics_saved_report_id' => $saved->id,
            'report' => 'acquisition',
            'format' => 'csv',
            'filters' => ['from' => '2026-11-01', 'to' => '2026-11-07'],
            'status' => 'completed',
            'requested_by' => $this->administrator->id,
            'storage_path' => 'analytics/exports/1/x.csv',
            'size_bytes' => 2048,
            'rows' => 12,
            'completed_at' => now(),
            'expires_at' => now()->addDays(7),
        ]);
        $connection = $this->connection('554579060', 'mCini', ['sync_frequency' => 'hourly']);
        GoogleAnalyticsSyncRun::query()->create([
            'organization_id' => $this->organization->id,
            'google_analytics_connection_id' => $connection->id,
            'report' => 'acquisition',
            'mode' => 'hourly',
            'window_start' => now()->subDay()->toDateString(),
            'window_end' => now()->subDay()->toDateString(),
            'status' => 'complete',
            'attempts' => 1,
            'rows' => 4,
            'started_at' => now()->subMinutes(5),
            'finished_at' => now()->subMinutes(4),
        ]);

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.analytics.reports.index'))
            ->assertOk()
            ->assertSee('Weekly acquisition')
            ->assertSee('v3')
            ->assertSee('XLSX')
            ->assertSee('Download')
            ->assertSee('mCini')
            ->assertSee('Current');
    }

    public function test_the_automation_screens_disappear_when_the_feature_flag_is_off(): void
    {
        config(['erp.features.marketing_analytics_automation' => false]);

        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.analytics.reports.index'))
            ->assertNotFound();
    }

    public function test_replaying_the_same_chunk_twice_keeps_one_run_and_one_set_of_rows(): void
    {
        $this->configureProvider();
        $connection = $this->connection('554579060', 'mCini', ['sync_frequency' => 'hourly']);
        $this->fakeReports();

        [$from, $to] = $this->window();

        $this->runChunk($connection, 'overview', $from, $to);
        $facts = GoogleAnalyticsDailyFact::query()->count();
        $this->assertGreaterThan(0, $facts);

        $this->runChunk($connection, 'overview', $from, $to);

        $this->assertSame(1, GoogleAnalyticsSyncRun::query()->count());
        $run = GoogleAnalyticsSyncRun::query()->firstOrFail();
        $this->assertSame('complete', $run->status);
        $this->assertSame($facts, GoogleAnalyticsDailyFact::query()->count());

        $snapshot = GoogleAnalyticsReportSnapshot::query()
            ->where('google_analytics_connection_id', $connection->id)
            ->where('report', 'overview')
            ->where('block', 'totals')
            ->firstOrFail();
        $this->assertSame(200, $snapshot->totals['sessions']);
        $this->assertSame(1, GoogleAnalyticsReportSnapshot::query()->count());
        $this->assertNotNull($connection->fresh()->last_successful_sync_at);

        // The access token was refreshed once and reused: refreshing per request would spend quota.
        $tokenRequests = collect(Http::recorded())
            ->filter(fn (array $pair) => str_contains($pair[0]->url(), 'oauth2.googleapis.com'))
            ->count();
        $this->assertSame(1, $tokenRequests);
    }

    public function test_a_rate_limited_answer_is_released_and_capped_at_five_attempts(): void
    {
        $this->configureProvider();
        $connection = $this->connection('554579060', 'mCini');
        [$from, $to] = $this->window();

        Http::fake(function ($request) {
            if (str_contains($request->url(), 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'token', 'expires_in' => 3600]);
            }

            return Http::response([
                'error' => ['code' => 429, 'message' => 'Exhausted property tokens per hour', 'status' => 'RESOURCE_EXHAUSTED'],
            ], 429, ['Retry-After' => '6']);
        });

        $this->runChunk($connection, 'overview', $from, $to);

        $run = GoogleAnalyticsSyncRun::query()->firstOrFail();
        $this->assertSame('retrying', $run->status);
        $this->assertSame(1, $run->attempts);
        $this->assertSame('RESOURCE_EXHAUSTED', (string) $run->error_code);
        $this->assertStringContainsString('Retry after 6s', (string) $run->error_message);
        $this->assertSame(0, GoogleAnalyticsReportSnapshot::query()->count());

        // Google's Retry-After is honoured; without it the wait grows with jitter.
        $sync = app(AnalyticsSyncService::class);
        $this->assertSame(6, $sync->retryDelay(1, 6));
        $this->assertGreaterThanOrEqual(60, $sync->retryDelay(1));

        for ($attempt = 2; $attempt <= 5; $attempt++) {
            $this->runChunk($connection, 'overview', $from, $to);
        }

        $run->refresh();
        $this->assertSame('failed', $run->status);
        $this->assertSame(5, $run->attempts);
    }

    public function test_a_revoked_google_account_pauses_the_property_and_keeps_the_last_good_figures(): void
    {
        $this->configureProvider();
        $connection = $this->connection('554579060', 'mCini', ['sync_frequency' => 'hourly']);
        [$from, $to] = $this->window();

        $revoked = false;
        Http::fake(function ($request) use (&$revoked) {
            return $this->ga4Response($request, $revoked);
        });

        $this->runChunk($connection, 'overview', $from, $to);
        $this->assertSame(1, GoogleAnalyticsReportSnapshot::query()->count());

        // Google now answers the refresh with invalid_grant; the cached access token is dropped first.
        app(RefreshTokenService::class)->forget((int) $connection->id);
        $revoked = true;

        $this->runChunk($connection, 'overview', $from, $to);

        $connection->refresh();
        $this->assertSame('reconnect_required', $connection->token_state);
        $this->assertNotNull($connection->sync_paused_at);
        $this->assertSame('reconnect', $connection->validation_status);
        $this->assertSame('paused', GoogleAnalyticsSyncRun::query()->where('status', 'paused')->value('status'));
        $this->assertSame(1, GoogleAnalyticsReportSnapshot::query()->count());

        // While paused the scheduler skips the property instead of spending quota on it.
        $result = app(AnalyticsSyncService::class)->dispatch('hourly', $this->organization->id);
        $this->assertSame(0, $result['dispatched']);
        $this->assertSame(1, $result['skipped']);
        $this->assertStringContainsString('reconnected', implode(' ', $result['messages']));
    }

    public function test_an_export_is_written_to_private_storage_escapes_formulas_and_expires_after_seven_days(): void
    {
        $this->configureProvider();
        $connection = $this->connection('554579060', 'mCini');
        $this->fakeReports();
        [$from, $to] = $this->window();
        $this->runChunk($connection, 'acquisition', $from, $to);

        // Replace the stored breakdown with a value a spreadsheet would execute.
        $snapshot = GoogleAnalyticsReportSnapshot::query()->where('block', 'channels')->firstOrFail();
        $snapshot->forceFill(['rows' => [
            ['key' => '=HYPERLINK("http://example.test","click")', 'values' => ['sessions' => 12], 'withheld' => false],
        ]])->save();

        $this->actingAsVerified($this->administrator)
            ->post(route('marketing.analytics.exports.store'), [
                'report' => 'acquisition',
                'format' => 'csv',
                'from' => $from,
                'to' => $to,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $export = GoogleAnalyticsReportExport::query()->firstOrFail();
        $this->assertSame('completed', $export->status);
        $this->assertStringStartsWith('analytics/exports/'.$this->organization->id.'/', (string) $export->storage_path);
        $this->assertTrue(Storage::disk('local')->exists((string) $export->storage_path));
        $this->assertEqualsWithDelta(
            now()->addDays(GoogleAnalyticsReportExport::RETENTION_DAYS)->timestamp,
            $export->expires_at->timestamp,
            5
        );

        $csv = Storage::disk('local')->get((string) $export->storage_path);
        $this->assertStringContainsString('Report,Acquisition', $csv);
        $this->assertStringContainsString("\"'=HYPERLINK", $csv);
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);

        $download = $this->actingAsVerified($this->administrator)
            ->get(route('marketing.analytics.exports.download', $export))
            ->assertOk();
        $this->assertStringContainsString('text/csv', (string) $download->headers->get('Content-Type'));

        // A colleague without the export permission may not read someone else's file.
        $this->actingAsVerified($this->analyst)
            ->get(route('marketing.analytics.exports.download', $export))
            ->assertForbidden();

        // The signed recipient link belongs to one person.
        $link = URL::temporarySignedRoute('marketing.analytics.exports.recipient', now()->addDay(), [
            'export' => $export->id,
            'recipient' => $this->administrator->id,
        ]);
        $this->actingAsVerified($this->administrator)->get($link)->assertOk();
        $this->actingAsVerified($this->analyst)->get($link)->assertForbidden();
    }

    public function test_xlsx_and_pdf_exports_are_real_files(): void
    {
        $this->configureProvider();
        $connection = $this->connection('554579060', 'mCini');
        $this->fakeReports();
        [$from, $to] = $this->window();
        $this->runChunk($connection, 'overview', $from, $to);

        foreach (['xlsx', 'pdf'] as $format) {
            $export = GoogleAnalyticsReportExport::query()->create([
                'organization_id' => $this->organization->id,
                'report' => 'overview',
                'format' => $format,
                'filters' => ['from' => $from, 'to' => $to, 'channel' => null, 'platform' => null, 'connection' => $connection->id],
                'status' => 'queued',
                'requested_by' => $this->administrator->id,
            ]);

            ExportReportJob::dispatchSync((int) $export->id);
            $export->refresh();

            $this->assertSame('completed', $export->status, $format.' export failed: '.(string) $export->error_message);
            $contents = Storage::disk('local')->get((string) $export->storage_path);

            if ($format === 'xlsx') {
                $this->assertStringStartsWith('PK', $contents);
                $path = tempnam(sys_get_temp_dir(), 'ga4check');
                file_put_contents($path, $contents);
                $zip = new ZipArchive;
                $this->assertTrue($zip->open($path) === true);
                $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
                $zip->close();
                @unlink($path);
                $this->assertStringContainsString('<row ', $sheet);
                $this->assertStringContainsString('All rows in scope', $sheet);
            } else {
                $this->assertStringStartsWith('%PDF-1.4', $contents);
                $this->assertStringContainsString('%%EOF', $contents);
            }
        }
    }

    public function test_a_saved_report_definition_is_versioned_and_limited_to_approved_menus(): void
    {
        $this->configureProvider();
        $this->connection('554579060', 'mCini');

        $this->actingAsVerified($this->analyst)
            ->post(route('marketing.analytics.reports.store'), [
                'name' => 'Weekly acquisition',
                'report' => 'acquisition',
                'period_kind' => 'last_7_days',
            ])
            ->assertForbidden();

        $this->actingAsVerified($this->administrator)
            ->post(route('marketing.analytics.reports.store'), [
                'name' => 'Weekly acquisition',
                'report' => 'acquisition',
                'period_kind' => 'last_7_days',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $saved = GoogleAnalyticsSavedReport::query()->firstOrFail();
        $this->assertSame(1, $saved->version);
        $this->assertArrayHasKey('sessions', $saved->definition['metrics']);
        $this->assertSame('acquisition', $saved->definition['report']);
        $this->assertSame('last_7_days', $saved->definition['period']['kind']);

        $this->actingAsVerified($this->administrator)
            ->post(route('marketing.analytics.reports.store'), [
                'name' => 'Weekly acquisition',
                'report' => 'acquisition',
                'period_kind' => 'last_28_days',
            ])
            ->assertSessionHas('success');

        $this->assertSame(2, $saved->fresh()->version);

        $this->actingAsVerified($this->administrator)
            ->post(route('marketing.analytics.reports.store'), [
                'name' => 'Realtime attempt',
                'report' => 'realtime',
                'period_kind' => 'last_7_days',
            ])
            ->assertSessionHasErrors('report');

        $other = Organization::create(['name' => 'Other', 'code' => 'OTH']);
        $foreign = GoogleAnalyticsConnection::create([
            'organization_id' => $other->id,
            'property_id' => '999999999',
            'platform' => 'website',
            'sync_frequency' => 'manual',
            'refresh_token' => 'other-token',
        ]);

        $this->actingAsVerified($this->administrator)
            ->post(route('marketing.analytics.reports.store'), [
                'name' => 'Foreign product',
                'report' => 'overview',
                'connection' => $foreign->id,
                'period_kind' => 'last_7_days',
            ])
            ->assertForbidden();
    }

    public function test_a_due_schedule_sends_once_and_skips_recipients_who_lost_access(): void
    {
        Notification::fake();
        $this->configureProvider();
        $connection = $this->connection('554579060', 'mCini');
        $this->fakeReports();
        [$from, $to] = $this->window();
        $this->runChunk($connection, 'overview', $from, $to);

        $saved = GoogleAnalyticsSavedReport::query()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Weekly overview',
            'report' => 'overview',
            'period_kind' => 'last_7_days',
            'version' => 1,
            'definition' => ['report' => 'overview'],
            'created_by' => $this->administrator->id,
        ]);

        $schedule = GoogleAnalyticsReportSchedule::query()->create([
            'organization_id' => $this->organization->id,
            'google_analytics_saved_report_id' => $saved->id,
            'report' => 'overview',
            'frequency' => 'weekly',
            'recipient_user_ids' => [$this->administrator->id, $this->analyst->id],
            'filters' => ['report' => 'overview', 'period_kind' => 'last_7_days'],
            'format' => 'csv',
            'is_active' => true,
            'next_run_at' => now()->subMinute(),
            'created_by' => $this->administrator->id,
        ]);

        // The analyst lost access before the send: deactivated account.
        $this->analyst->forceFill(['status' => 'inactive'])->save();

        DeliverReportJob::dispatchSync((int) $schedule->id);

        $schedule->refresh();
        $this->assertNotNull($schedule->last_sent_at);
        $this->assertTrue($schedule->next_run_at->isFuture());

        $exports = GoogleAnalyticsReportExport::query()->get();
        $this->assertCount(1, $exports);
        $this->assertSame('completed', $exports->first()->status);

        Notification::assertSentTo($this->administrator, AnalyticsReportReady::class);
        Notification::assertNotSentTo($this->analyst, AnalyticsReportReady::class);

        // The same occurrence can never be produced twice.
        DeliverReportJob::dispatchSync((int) $schedule->id);
        $this->assertSame(1, GoogleAnalyticsReportExport::query()->count());
        Notification::assertSentToTimes($this->administrator, AnalyticsReportReady::class, 1);
    }

    public function test_a_schedule_whose_recipients_lost_access_sends_nothing_and_explains_why(): void
    {
        Notification::fake();
        $this->configureProvider();
        $this->connection('554579060', 'mCini');
        $this->fakeReports();

        $schedule = GoogleAnalyticsReportSchedule::query()->create([
            'organization_id' => $this->organization->id,
            'report' => 'overview',
            'frequency' => 'daily',
            'recipient_user_ids' => [$this->analyst->id],
            'filters' => ['report' => 'overview', 'period_kind' => 'last_7_days'],
            'format' => 'csv',
            'is_active' => true,
            'next_run_at' => now()->subMinute(),
            'created_by' => $this->administrator->id,
        ]);

        // The recipient keeps an active account but loses the analytics permission.
        $this->analyst->syncRoles([Role::findOrCreate('No Analytics', 'web')]);

        DeliverReportJob::dispatchSync((int) $schedule->id);

        Notification::assertNotSentTo($this->analyst, AnalyticsReportReady::class);
        $this->assertStringContainsString('No recipient still has access', (string) $schedule->fresh()->last_error);
    }

    public function test_sync_health_separates_current_stale_failing_and_paused_properties(): void
    {
        $this->configureProvider();
        $sync = app(AnalyticsSyncService::class);

        $fresh = $this->connection('111111111', 'Website', ['sync_frequency' => 'hourly']);
        $manual = $this->connection('222222222', 'App only', ['sync_frequency' => 'manual']);
        $paused = $this->connection('333333333', 'Paused product', ['sync_frequency' => 'daily']);
        $paused->forceFill(['token_state' => 'reconnect_required', 'sync_paused_at' => now()])->save();

        $this->assertSame('stale', $sync->healthStatus($fresh));
        $this->assertSame('idle', $sync->healthStatus($manual));
        $this->assertSame('paused', $sync->healthStatus($paused));

        GoogleAnalyticsSyncRun::query()->create([
            'organization_id' => $this->organization->id,
            'google_analytics_connection_id' => $fresh->id,
            'report' => 'overview',
            'mode' => 'hourly',
            'window_start' => now()->subDay()->toDateString(),
            'window_end' => now()->subDay()->toDateString(),
            'status' => 'complete',
            'attempts' => 1,
            'started_at' => now()->subHour(),
            'finished_at' => now()->subHour(),
        ]);
        $this->assertSame('ok', $sync->healthStatus($fresh));

        GoogleAnalyticsSyncRun::query()->create([
            'organization_id' => $this->organization->id,
            'google_analytics_connection_id' => $manual->id,
            'report' => 'overview',
            'mode' => 'manual',
            'window_start' => now()->subDays(2)->toDateString(),
            'window_end' => now()->subDay()->toDateString(),
            'status' => 'failed',
            'attempts' => 5,
            'finished_at' => now(),
        ]);
        $this->assertSame('failing', $sync->healthStatus($manual));

        $this->artisan('analytics:check-health')->assertSuccessful();
        $this->assertSame('ok', $fresh->fresh()->last_health_status);
        $this->assertNotNull($fresh->fresh()->last_health_check_at);
        $this->assertSame('failing', $manual->fresh()->last_health_status);
    }

    public function test_a_manual_sync_is_permission_checked_scoped_and_chunked(): void
    {
        $this->configureProvider();
        $hourly = $this->connection('554579060', 'mCini', ['sync_frequency' => 'hourly']);
        $this->fakeReports();

        $this->actingAsVerified($this->analyst)
            ->post(route('marketing.analytics.sync'), ['mode' => 'hourly'])
            ->assertForbidden();

        $other = Organization::create(['name' => 'Other', 'code' => 'OTH']);
        $foreign = GoogleAnalyticsConnection::create([
            'organization_id' => $other->id,
            'property_id' => '999999999',
            'platform' => 'website',
            'sync_frequency' => 'hourly',
            'refresh_token' => 'other-token',
        ]);

        $this->actingAsVerified($this->administrator)
            ->post(route('marketing.analytics.sync'), ['mode' => 'hourly', 'connection' => $foreign->id])
            ->assertForbidden();

        $this->actingAsVerified($this->administrator)
            ->post(route('marketing.analytics.sync'), ['mode' => 'hourly', 'connection' => $hourly->id])
            ->assertRedirect()
            ->assertSessionHas('success');

        // One chunk per report menu for the hourly mode, each one recorded as a queued run.
        $this->assertSame(
            count(app(AnalyticsSyncService::class)->reports()),
            GoogleAnalyticsSyncRun::query()->where('mode', 'hourly')->count()
        );

        // A 90-day backfill walks seven days at a time.
        $sync = app(AnalyticsSyncService::class);
        $chunks = $sync->chunks('backfill', $hourly);
        $this->assertCount(13, $chunks);
        foreach ($chunks as $chunk) {
            $days = CarbonImmutable::parse($chunk['facts_from'])->diffInDays(CarbonImmutable::parse($chunk['facts_to'])) + 1;
            $this->assertLessThanOrEqual(7, $days);
            $this->assertSame($chunk['facts_from'], $chunk['snapshot_from']);
        }

        // The scheduler path queues the same work through the command.
        $this->artisan('analytics:dispatch', ['--mode' => 'nightly'])->assertSuccessful();
        $this->assertGreaterThan(0, GoogleAnalyticsSyncRun::query()->where('mode', 'nightly')->count());
    }

    public function test_expired_exports_are_pruned_and_no_longer_downloadable(): void
    {
        $this->configureProvider();
        $this->connection('554579060', 'mCini');

        Storage::disk('local')->put('analytics/exports/'.$this->organization->id.'/1-old.csv', 'Report,Overview');
        $export = GoogleAnalyticsReportExport::query()->create([
            'organization_id' => $this->organization->id,
            'report' => 'overview',
            'format' => 'csv',
            'filters' => ['from' => '2026-11-01', 'to' => '2026-11-28'],
            'status' => 'completed',
            'requested_by' => $this->administrator->id,
            'storage_path' => 'analytics/exports/'.$this->organization->id.'/1-old.csv',
            'size_bytes' => 16,
            'completed_at' => now()->subDays(8),
            'expires_at' => now()->subDay(),
        ]);

        $this->actingAsVerified($this->administrator)
            ->get(route('marketing.analytics.exports.download', $export))
            ->assertStatus(410);

        $this->artisan('analytics:prune-exports')->assertSuccessful();

        $export->refresh();
        $this->assertSame('expired', $export->status);
        $this->assertNull($export->storage_path);
        $this->assertFalse(Storage::disk('local')->exists('analytics/exports/'.$this->organization->id.'/1-old.csv'));
    }

    /** The settled two-day window the sync tests read. */
    private function window(): array
    {
        $to = CarbonImmutable::now()->subDay()->startOfDay();

        return [$to->subDay()->toDateString(), $to->toDateString()];
    }

    private function configureProvider(): void
    {
        GoogleAnalyticsAppSettings::create([
            'id' => 1,
            'client_id' => 'ga-client-id-test',
            'client_secret' => 'ga-client-secret-test',
        ]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function connection(string $propertyId, ?string $product = null, array $attributes = []): GoogleAnalyticsConnection
    {
        return GoogleAnalyticsConnection::create(array_merge([
            'organization_id' => $this->organization->id,
            'property_id' => $propertyId,
            'product_name' => $product,
            'platform' => 'website',
            'timezone' => 'UTC',
            'sync_frequency' => 'daily',
            'refresh_token' => 'ga-refresh-token-test',
        ], $attributes));
    }

    /** Run one chunk exactly as the queue worker would. */
    private function runChunk(GoogleAnalyticsConnection $connection, string $report, string $from, string $to, string $mode = 'manual'): void
    {
        SyncPropertyReportJob::dispatchSync((int) $connection->id, $report, $from, $to, $mode, $from, $to);
    }

    /**
     * Answer the GA4 Data API the way the report definitions ask for it.
     *
     * Every metric keeps a fixed value, so a test can assert one figure without depending on the order
     * of the requests. Aggregate requests get a totals row, date requests get two days, and a daily
     * breakdown gets one value per day.
     */
    private function fakeReports(): void
    {
        Http::fake(fn ($request) => $this->ga4Response($request));
    }

    /** One provider answer: a token, an aggregate total, a daily series or a breakdown. */
    private function ga4Response($request, bool $revoked = false)
    {
        if (str_contains($request->url(), 'oauth2.googleapis.com')) {
            return $revoked
                ? Http::response(['error' => 'invalid_grant', 'error_description' => 'Token has been expired or revoked.'], 400)
                : Http::response(['access_token' => 'ga-access-token-test', 'expires_in' => 3600]);
        }

        $payload = $request->data();
        $dimensions = array_map(fn ($dimension) => (string) ($dimension['name'] ?? ''), (array) ($payload['dimensions'] ?? []));
        $metrics = array_map(fn ($metric) => (string) ($metric['name'] ?? ''), (array) ($payload['metrics'] ?? []));
        $values = array_map(fn ($metric) => ['value' => (string) (self::METRICS[$metric] ?? 1)], $metrics);

        // Answer with days inside the requested window, the way Google does.
        $range = (array) data_get($payload, 'dateRanges.0', []);
        $firstDay = str_replace('-', '', (string) ($range['startDate'] ?? '2026-01-01'));
        $lastDay = str_replace('-', '', (string) ($range['endDate'] ?? '2026-01-02'));

        if (($payload['metricAggregations'] ?? null) === ['TOTAL'] && $dimensions === []) {
            return Http::response(['totals' => [['metricValues' => $values]], 'rows' => []]);
        }

        if ($dimensions === ['date']) {
            return Http::response(['rows' => [
                ['dimensionValues' => [['value' => $firstDay]], 'metricValues' => $values],
                ['dimensionValues' => [['value' => $lastDay]], 'metricValues' => $values],
            ]]);
        }

        if (count($dimensions) === 2 && $dimensions[0] === 'date') {
            return Http::response(['rows' => [
                ['dimensionValues' => [['value' => $firstDay], ['value' => 'Organic Search']], 'metricValues' => $values],
                ['dimensionValues' => [['value' => $lastDay], ['value' => 'Direct']], 'metricValues' => $values],
            ]]);
        }

        return Http::response([
            'rows' => [
                ['dimensionValues' => [['value' => 'Organic Search']], 'metricValues' => $values],
                ['dimensionValues' => [['value' => 'Direct']], 'metricValues' => $values],
            ],
            'totals' => [['metricValues' => $values]],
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
