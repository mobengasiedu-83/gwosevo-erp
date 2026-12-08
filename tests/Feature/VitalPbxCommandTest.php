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

    public function test_pbx_profile_can_be_edited_without_revealing_or_clearing_its_token(): void
    {
        $profile = $this->createPbxProfile();
        $this->actingAsVerified($this->admin)
            ->get(route('contact-centre.index'))
            ->assertOk()
            ->assertSee('Edit profile')
            ->assertSee('Delete profile')
            ->assertDontSee('test-key');

        $this->put(route('contact-centre.connections.update', $profile), [
            'name' => 'Reception PBX',
            'base_url' => 'https://reception.example.test',
            'api_token' => '',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $edited = $profile->fresh();
        $this->assertSame('Reception PBX', $edited->name);
        $this->assertSame('https://reception.example.test', $edited->base_url);
        $this->assertSame($profile->api_token, $edited->api_token);
        $this->assertSame($profile->webhook_secret, $edited->webhook_secret);
        $this->assertSame($profile->settings, $edited->settings);

        $this->put(route('contact-centre.connections.update', $profile), [
            'name' => 'Reception PBX',
            'base_url' => 'http://reception.example.test',
            'api_token' => 'replacement-key',
        ])->assertSessionHasErrors('base_url')->assertSessionMissing('_old_input.api_token');

        $this->put(route('contact-centre.connections.update', $profile), [
            'name' => 'Reception PBX',
            'base_url' => 'https://reception.example.test',
            'api_token' => 'replacement-key',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('replacement-key', $profile->fresh()->api_token);
    }

    public function test_disabling_and_deleting_a_pbx_profile_keeps_imported_calls(): void
    {
        $profile = $this->createPbxProfile();
        $mapping = $profile->extensions()->create(['user_id' => $this->admin->id, 'extension' => '200']);
        $call = $profile->callRecords()->create([
            'organization_id' => $profile->organization_id,
            'direction' => 'inbound',
            'status' => 'answered',
        ]);
        $this->actingAsVerified($this->admin)
            ->post(route('contact-centre.connections.activate', $profile))
            ->assertRedirect();
        $this->assertTrue($profile->fresh()->is_active);

        $this->post(route('contact-centre.connections.deactivate', $profile))->assertRedirect();
        $this->assertFalse($profile->fresh()->is_active);
        $this->postJson(route('api.pbx.events', $profile), [])->assertNotFound();
        $this->assertModelExists($mapping);

        $this->delete(route('contact-centre.connections.destroy', $profile))->assertRedirect();
        $this->assertModelMissing($profile);
        $this->assertModelMissing($mapping);
        $this->assertModelExists($call);
        $this->assertNull($call->fresh()->connection_id);
    }

    public function test_live_monitoring_updates_only_for_a_valid_signed_event_and_mapping(): void
    {
        $profile = $this->createPbxProfile();
        $profile->update(['is_active' => true]);
        $mapping = $profile->extensions()->create(['user_id' => $this->admin->id, 'extension' => '200']);
        $this->actingAsVerified($this->admin);
        $page = route('customer-experience.live-monitoring');
        $this->get($page)->assertOk()->assertSee('Waiting for activity');

        $url = route('api.pbx.events', $profile);
        $timestamp = (string) now()->timestamp;
        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
            'X-PBX-Timestamp' => $timestamp,
        ];
        $event = ['event' => 'agent.activity', 'extension' => '200', 'availability' => 'busy'];
        $body = json_encode($event);
        $this->call('POST', $url, [], [], [], $this->transformHeadersToServerVars($headers), $body)
            ->assertUnauthorized();
        $this->assertNull($mapping->fresh()->activity_at);

        $unmappedBody = json_encode([...$event, 'extension' => '999']);
        $headers['X-PBX-Signature'] = hash_hmac('sha256', $timestamp.'.'.$unmappedBody, $profile->webhook_secret);
        $this->call('POST', $url, [], [], [], $this->transformHeadersToServerVars($headers), $unmappedBody)
            ->assertOk()->assertJsonPath('applied', false);

        $headers['X-PBX-Signature'] = hash_hmac('sha256', $timestamp.'.'.$body, $profile->webhook_secret);
        $this->call('POST', $url, [], [], [], $this->transformHeadersToServerVars($headers), $body)
            ->assertOk()->assertJsonPath('applied', true);

        $this->assertSame('busy', $mapping->fresh()->availability);
        $this->assertNotNull($mapping->fresh()->activity_at);
        $this->get($page)->assertOk()->assertSee('Last reported availability')->assertDontSee('Waiting for activity');
    }

    public function test_pbx_profile_management_requires_permission_and_active_organization(): void
    {
        $profile = $this->createPbxProfile();
        $viewer = User::factory()->create(['active_organization_id' => $profile->organization_id, 'status' => 'active']);
        $viewer->givePermissionTo('calls.view');
        $this->actingAsVerified($viewer)
            ->delete(route('contact-centre.connections.destroy', $profile))
            ->assertForbidden();
        $this->put(route('contact-centre.connections.update', $profile), [])->assertForbidden();
        $this->post(route('contact-centre.connections.deactivate', $profile))->assertForbidden();

        $otherOrg = Organization::create(['name' => 'Other organization', 'code' => 'OTHER']);
        $profile->update(['organization_id' => $otherOrg->id]);
        $this->actingAsVerified($this->admin)
            ->delete(route('contact-centre.connections.destroy', $profile))
            ->assertNotFound();
        $this->put(route('contact-centre.connections.update', $profile), [])->assertNotFound();
        $this->post(route('contact-centre.connections.deactivate', $profile))->assertNotFound();
        $this->assertModelExists($profile);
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

    public function test_call_sync_backfills_recording_references_without_saving_playback_urls(): void
    {
        $profile = $this->createPbxProfile();
        $call = ['organization_id' => $profile->organization_id, 'direction' => 'inbound', 'status' => 'answered'];
        $existing = $profile->callRecords()->create([...$call, 'external_id' => 'call-1']);
        $preserved = $profile->callRecords()->create([
            ...$call,
            'external_id' => 'call-2',
            'recording_reference' => 'Approved PBX reference',
            'recording_expires_at' => now()->addDays(7),
        ]);
        $page = $this->cdrPage(1, null);
        $page['data']['result'][0]['recording_url'] = 'https://pbx.example.test/vrecordings/playback-secret/call.wav';
        $page['data']['result'][] = [...$page['data']['result'][0], 'uniqueid' => 'call-2'];
        $page['data']['result'][] = [...$page['data']['result'][0], 'uniqueid' => 'call-3', 'recording_url' => ''];
        Http::preventStrayRequests();
        Http::fake(['https://pbx.example.test/api/v2/cdr?*' => Http::response($page)]);

        $this->artisan('vitalpbx:sync-calls')->assertSuccessful();

        $this->assertSame('VitalPBX CDR call-1', $existing->fresh()->recording_reference);
        $this->assertSame('Approved PBX reference', $preserved->fresh()->recording_reference);
        $this->assertEquals($preserved->recording_expires_at, $preserved->fresh()->recording_expires_at);
        $this->assertNull($profile->callRecords()->where('external_id', 'call-3')->firstOrFail()->recording_reference);
        $this->actingAsVerified($this->admin)
            ->get(route('customer-experience.recordings'))
            ->assertOk()
            ->assertSee('VitalPBX CDR call-1')
            ->assertDontSee('playback-secret');
    }

    public function test_recordings_page_streams_the_matching_pbx_call_without_revealing_the_playback_url(): void
    {
        $profile = $this->createPbxProfile();
        $call = $profile->callRecords()->create([
            'organization_id' => $profile->organization_id,
            'external_id' => 'call-a',
            'direction' => 'inbound',
            'status' => 'answered',
            'from_number' => '+12025550101',
            'started_at' => now(),
            'recording_reference' => 'VitalPBX CDR call-a',
        ]);
        $profile->callRecords()->create([
            'organization_id' => $profile->organization_id,
            'external_id' => 'call-b',
            'direction' => 'outbound',
            'status' => 'answered',
            'to_number' => '+12025550102',
            'started_at' => now(),
            'recording_reference' => 'VitalPBX CDR call-b',
        ]);
        $endpoint = route('customer-experience.recordings.audio', $call);
        $playbackUrl = 'https://pbx.example.test/vrecordings/playback-secret/call.wav';
        $fixture = 'fake wav bytes';
        Http::preventStrayRequests();
        Http::fake([
            'https://pbx.example.test/api/v2/cdr?*' => Http::response([
                'data' => ['result' => [
                    ['uniqueid' => 'other-call', 'recording_url' => 'https://pbx.example.test/vrecordings/other.wav'],
                    ['uniqueid' => 'call-a', 'recording_url' => $playbackUrl],
                ]],
            ]),
            $playbackUrl => Http::response($fixture, 200, [
                'Content-Type' => 'audio/x-wav',
                'Content-Length' => strlen($fixture),
            ]),
        ]);

        $this->actingAsVerified($this->admin)->get(route('customer-experience.recordings'))
            ->assertOk()->assertSee($endpoint)->assertSee('+12025550101')->assertSee('+12025550102')
            ->assertDontSee('playback-secret');
        $response = $this->get($endpoint)
            ->assertOk()->assertHeader('Content-Type', 'audio/wav')->assertHeaderMissing('Location');
        $this->assertSame($fixture, $response->streamedContent());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        Http::assertSent(fn ($request) => $request->url() === $playbackUrl && ! $request->hasHeader('app-key'));
        Http::assertSentCount(2);
    }

    public function test_recording_playback_blocks_unauthorized_expired_and_external_audio_requests(): void
    {
        $profile = $this->createPbxProfile();
        $call = $profile->callRecords()->create([
            'organization_id' => $profile->organization_id,
            'external_id' => 'call-a',
            'direction' => 'inbound',
            'status' => 'answered',
            'started_at' => now(),
            'recording_reference' => 'VitalPBX CDR call-a',
        ]);
        $endpoint = route('customer-experience.recordings.audio', $call);
        $viewer = User::factory()->create(['active_organization_id' => $profile->organization_id, 'status' => 'active']);
        Http::preventStrayRequests();
        Http::fake([
            'https://pbx.example.test/api/v2/cdr?*' => Http::response([
                'data' => ['result' => [['uniqueid' => 'call-a', 'recording_url' => 'https://elsewhere.example.test/vrecordings/call.wav']]],
            ]),
        ]);

        $this->actingAsVerified($viewer)->get($endpoint)->assertForbidden();
        $this->actingAsVerified($this->admin);
        $otherOrg = Organization::create(['name' => 'Other organization', 'code' => 'OTHER']);
        $call->update(['organization_id' => $otherOrg->id]);
        $this->get($endpoint)->assertNotFound();
        $call->update(['organization_id' => $profile->organization_id, 'recording_expires_at' => now()->subMinute()]);
        $this->get($endpoint)->assertNotFound();
        Http::assertNothingSent();

        $call->update(['recording_expires_at' => null]);
        $this->get($endpoint)->assertNotFound();
        Http::assertSentCount(1);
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
