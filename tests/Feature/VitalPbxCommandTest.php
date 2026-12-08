<?php

namespace Tests\Feature;

use App\Models\CallRecord;
use App\Models\Organization;
use App\Models\PbxConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VitalPbxCommandTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $organization = Organization::where('code', 'GWO-SEVO')->firstOrFail();
        $this->admin = User::factory()->create(['active_organization_id' => $organization->id, 'status' => 'active']);
        $this->admin->assignRole('Administrator');
    }

    public function test_vitalpbx_check_uses_configured_credentials_without_printing_them(): void
    {
        config()->set('vitalpbx', [
            'base_url' => 'https://pbx.example.test',
            'api_key' => 'do-not-print-this-key',
            'tenant' => 'VitalPBX',
            'timeout' => 7,
        ]);

        Http::fake([
            'https://pbx.example.test/api/v2/tenants' => Http::response(['status' => 'success'], 200),
        ]);

        $this->artisan('vitalpbx:check')
            ->expectsOutput('VitalPBX API responded successfully over HTTPS.')
            ->doesntExpectOutput('do-not-print-this-key')
            ->assertExitCode(0);

        Http::assertSent(fn ($request) => $request->url() === 'https://pbx.example.test/api/v2/tenants'
            && $request->hasHeader('app-key', 'do-not-print-this-key')
            && $request->hasHeader('tenant', 'VitalPBX'));
    }

    public function test_vitalpbx_check_requires_credentials_and_https(): void
    {
        config()->set('vitalpbx.base_url', '');
        config()->set('vitalpbx.api_key', '');

        $this->artisan('vitalpbx:check')
            ->expectsOutput('Set VITALPBX_API_BASE_URL and VITALPBX_API_KEY in .env first.')
            ->assertExitCode(1);

        config()->set('vitalpbx.base_url', 'http://pbx.example.test');
        config()->set('vitalpbx.api_key', 'test-key');

        $this->artisan('vitalpbx:check')
            ->expectsOutput('VitalPBX API base URL must use HTTPS.')
            ->assertExitCode(1);

        Http::assertNothingSent();
    }

    public function test_contact_centre_profile_uses_local_env_defaults(): void
    {
        config()->set('vitalpbx.base_url', 'https://pbx.example.test');
        config()->set('vitalpbx.api_key', 'profile-secret');

        $this->actingAsVerified($this->admin)
            ->post('/contact-centre/connections', ['name' => 'Local VitalPBX'])
            ->assertRedirect();

        $profile = PbxConnection::firstOrFail();

        $this->assertSame('https://pbx.example.test', $profile->base_url);
        $this->assertSame('profile-secret', $profile->api_token);
        $this->assertFalse($profile->is_active);
        $this->assertNotEmpty($profile->webhook_secret);
    }

    public function test_contact_centre_filters_rendered_call_records_by_outcome(): void
    {
        $profile = $this->createPbxProfile();
        foreach (['missed', 'answered'] as $status) {
            CallRecord::create([
                'organization_id' => $profile->organization_id,
                'connection_id' => $profile->id,
                'direction' => 'inbound',
                'status' => $status,
                'started_at' => now(),
                'disposition' => 'Outcome for '.$status.' call',
            ]);
        }

        $this->actingAsVerified($this->admin)
            ->get(route('contact-centre.index', ['status' => 'missed']))
            ->assertOk()
            ->assertSee('<option value="missed" selected>Missed</option>', false)
            ->assertSee('Lookback (days)')
            ->assertSee('Edit disposition')
            ->assertSee('Outcome for missed call')
            ->assertDontSee('Outcome for answered call');
    }

    public function test_call_sync_imports_nested_results_and_uses_numeric_pages(): void
    {
        $this->freezeTime();
        $profile = $this->createPbxProfile();
        config()->set('vitalpbx.cdr_page_size', 2);
        config()->set('vitalpbx.tenant', 'VitalPBX');

        Http::preventStrayRequests();
        Http::fake([
            'https://pbx.example.test/api/v2/cdr?*' => Http::sequence()
                ->push($this->cdrPage(1, 2))
                ->push($this->cdrPage(2, null)),
        ]);

        $this->artisan('vitalpbx:sync-calls')
            ->expectsOutput('Test PBX: 2 new, 0 updated, 0 skipped.')
            ->assertSuccessful();

        Http::assertSentCount(2);
        foreach ([1, 2] as $page) {
            Http::assertSent(function ($request) use ($page) {
                parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);

                return $query === [
                    'start_date' => (string) now()->subDays(2)->timestamp,
                    'end_date' => (string) now()->timestamp,
                    'limit' => '2',
                    'page' => (string) $page,
                    'order_by' => 'calldate',
                    'order_type' => 'desc',
                    'call_history' => 'no',
                ] && $request->hasHeader('tenant', 'VitalPBX');
            });
        }
        $this->assertSame(['call-1', 'call-2'], CallRecord::where('connection_id', $profile->id)
            ->orderBy('external_id')->pluck('external_id')->all());
        $this->assertSame(now()->toIso8601String(), $profile->fresh()->settings['calls_synced_at']);
    }

    public function test_call_sync_preserves_the_watermark_when_the_pbx_repeats_a_page(): void
    {
        $profile = $this->createPbxProfile();

        Http::preventStrayRequests();
        Http::fake([
            'https://pbx.example.test/api/v2/cdr?*' => Http::sequence()
                ->push($this->cdrPage(1, 2))
                ->push($this->cdrPage(1, 2)),
        ]);

        $this->artisan('vitalpbx:sync-calls')->assertExitCode(1);

        Http::assertSentCount(2);
        $this->assertSame($profile->settings, $profile->fresh()->settings);
    }

    public function test_call_sync_preserves_the_watermark_when_more_than_100_pages_remain(): void
    {
        $profile = $this->createPbxProfile();

        Http::preventStrayRequests();
        Http::fake(function ($request) {
            $page = (int) $request->data()['page'];

            return Http::response($this->cdrPage($page, $page + 1));
        });

        $this->artisan('vitalpbx:sync-calls')->assertExitCode(1);

        Http::assertSentCount(100);
        $this->assertSame($profile->settings, $profile->fresh()->settings);
    }

    private function createPbxProfile(): PbxConnection
    {
        config()->set('vitalpbx.cdr_overlap_hours', 24);

        return PbxConnection::create([
            'organization_id' => $this->admin->active_organization_id,
            'name' => 'Test PBX',
            'driver' => 'vitalpbx',
            'base_url' => 'https://pbx.example.test',
            'api_token' => 'test-key',
            'webhook_secret' => 'test-webhook-secret',
            'settings' => ['calls_synced_at' => now()->subDay()->toIso8601String()],
        ]);
    }

    private function cdrPage(int $page, ?int $nextPage): array
    {
        return [
            'status' => 'success',
            'data' => [
                'result' => [['uniqueid' => 'call-'.$page, 'calldate' => now()->toDateTimeString()]],
                'meta' => ['current_page' => $page, 'has_next' => $nextPage !== null, 'next_page' => $nextPage],
            ],
        ];
    }
}
