<?php

namespace Tests\Feature;

use App\Models\CalendarSyncAppSetting;
use App\Models\CalendarSyncConnection;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ExternalCalendarSyncTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $administrator;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        URL::forceScheme('https');

        foreach ([
            'integrations.view',
            'integrations.manage',
            'integrations.category.platform_api.view',
            'integrations.category.platform_api.manage',
        ] as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        $this->organization = Organization::create(['name' => 'GWO SEVO', 'code' => 'GWO']);
        $this->administrator = $this->userFor($this->organization, 'Administrator');
        $this->user = $this->userFor($this->organization, 'Staff');
    }

    public function test_oauth_app_secret_is_encrypted_and_admin_only(): void
    {
        $this->actingAsVerified($this->administrator)
            ->put(route('integrations.calendar.application.update', 'google'), [
                'client_id' => 'calendar-client-id',
                'client_secret' => 'calendar-client-secret',
            ])
            ->assertRedirect();

        $this->assertNotSame('calendar-client-secret', DB::table('calendar_sync_app_settings')->value('client_secret'));
        $this->assertSame('calendar-client-secret', CalendarSyncAppSetting::where('provider', 'google')->value('client_secret'));

        $this->actingAsVerified($this->user)
            ->put(route('integrations.calendar.application.update', 'google'), [
                'client_id' => 'calendar-client-id',
                'client_secret' => 'another-secret',
            ])
            ->assertForbidden();
    }

    public function test_google_calendar_oauth_uses_pkce_and_encrypts_user_tokens(): void
    {
        CalendarSyncAppSetting::create([
            'provider' => 'google',
            'client_id' => 'google-calendar-client',
            'client_secret' => 'google-calendar-secret',
        ]);
        Http::fake([
            'https://oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'google-calendar-access',
                'refresh_token' => 'google-calendar-refresh',
                'expires_in' => 3600,
            ]),
            'https://openidconnect.googleapis.com/v1/userinfo' => Http::response([
                'sub' => 'google-account-id',
                'email' => 'user@example.com',
            ]),
        ]);

        $this->actingAsVerified($this->user)
            ->post(route('workspace.calendar.connect', 'google'))
            ->assertRedirect();
        $state = session('calendar_sync.oauth.google.state');
        $this->assertIsString($state);

        $this->get(route('workspace.calendar.callback', ['google', 'state' => $state, 'code' => 'authorization-code']))
            ->assertRedirect(route('workspace.calendar.index'))
            ->assertSessionHas('success');

        $connection = CalendarSyncConnection::where('user_id', $this->user->id)->firstOrFail();
        $this->assertSame('user@example.com', $connection->account_email);
        $this->assertSame('google-calendar-refresh', $connection->refresh_token);
        $stored = DB::table('calendar_sync_connections')->where('id', $connection->id)->first();
        $this->assertNotSame('google-calendar-access', $stored->access_token);
        $this->assertNotSame('google-calendar-refresh', $stored->refresh_token);

        Http::assertSent(fn ($request) => $request->url() === 'https://oauth2.googleapis.com/token'
            && $request['client_secret'] === 'google-calendar-secret'
            && $request['code_verifier'] !== ''
            && $request['grant_type'] === 'authorization_code');
    }

    public function test_invalid_oauth_state_is_rejected_before_provider_calls(): void
    {
        CalendarSyncAppSetting::create([
            'provider' => 'google',
            'client_id' => 'google-calendar-client',
            'client_secret' => 'google-calendar-secret',
        ]);
        Http::fake();
        $this->actingAsVerified($this->user)
            ->post(route('workspace.calendar.connect', 'google'))
            ->assertRedirect();

        $this->get(route('workspace.calendar.callback', ['google', 'state' => 'incorrect-state', 'code' => 'authorization-code']))
            ->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_sync_imports_provider_changes_and_exports_personal_events(): void
    {
        CalendarSyncAppSetting::create([
            'provider' => 'google',
            'client_id' => 'google-calendar-client',
            'client_secret' => 'google-calendar-secret',
        ]);
        $connection = CalendarSyncConnection::create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->user->id,
            'provider' => 'google',
            'provider_account_id' => 'google-account-id',
            'access_token' => 'active-access-token',
            'refresh_token' => 'active-refresh-token',
            'token_expires_at' => now()->addHour(),
        ]);
        $startsAt = Carbon::now()->addDay()->startOfHour();
        $endsAt = $startsAt->copy()->addHour();
        $this->actingAsVerified($this->user)
            ->post(route('workspace.calendar.store'), [
                'title' => 'Planning session',
                'starts_at' => $startsAt->format('Y-m-d\TH:i'),
                'ends_at' => $endsAt->format('Y-m-d\TH:i'),
                'description' => 'Discuss next steps',
            ])
            ->assertRedirect();

        Http::fake(function ($request) use ($startsAt, $endsAt) {
            if ($request->method() === 'GET') {
                return Http::response([
                    'items' => [[
                        'id' => 'remote-event-1',
                        'summary' => 'Imported planning item',
                        'description' => 'Provider-side event',
                        'start' => ['dateTime' => $startsAt->copy()->addHours(2)->toIso8601String()],
                        'end' => ['dateTime' => $endsAt->copy()->addHours(2)->toIso8601String()],
                        'updated' => now()->toIso8601String(),
                    ]],
                    'nextSyncToken' => 'calendar-cursor-1',
                ]);
            }

            return Http::response([
                'id' => 'created-event-1',
                'summary' => 'Planning session',
                'description' => 'Discuss next steps',
                'start' => ['dateTime' => $startsAt->toIso8601String()],
                'end' => ['dateTime' => $endsAt->toIso8601String()],
                'updated' => now()->toIso8601String(),
            ]);
        });

        $this->actingAsVerified($this->user)
            ->post(route('workspace.calendar.sync', $connection->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('workspace_calendar_events', [
            'organization_id' => $this->organization->id,
            'user_id' => $this->user->id,
            'title' => 'Imported planning item',
        ]);
        $this->assertDatabaseHas('calendar_event_sync_mappings', [
            'connection_id' => $connection->id,
            'source_type' => 'personal',
            'remote_event_id' => 'created-event-1',
        ]);
        $this->assertDatabaseHas('calendar_event_sync_mappings', [
            'connection_id' => $connection->id,
            'source_type' => 'personal',
            'remote_event_id' => 'remote-event-1',
        ]);
        $this->actingAsVerified($this->user)
            ->get(route('workspace.calendar.index'))
            ->assertOk()
            ->assertSee('External calendar sync')
            ->assertSee('Imported planning item')
            ->assertSee('Save changes');
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_contains($request->url(), '/calendars/primary/events')
            && $request->hasHeader('Authorization', 'Bearer active-access-token'));
    }

    public function test_task_deadlines_are_rewritten_if_modified_in_the_external_calendar(): void
    {
        CalendarSyncAppSetting::create([
            'provider' => 'google',
            'client_id' => 'google-calendar-client',
            'client_secret' => 'google-calendar-secret',
        ]);
        $connection = CalendarSyncConnection::create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->user->id,
            'provider' => 'google',
            'provider_account_id' => 'google-account-id',
            'access_token' => 'active-access-token',
            'refresh_token' => 'active-refresh-token',
            'token_expires_at' => now()->addHour(),
        ]);
        $dueAt = Carbon::now()->addDay()->startOfHour();
        DB::table('workspace_tasks')->insert([
            'organization_id' => $this->organization->id,
            'created_by' => $this->user->id,
            'assigned_to' => $this->user->id,
            'title' => 'Review proposal',
            'description' => 'Check the final proposal',
            'priority' => 'normal',
            'status' => 'open',
            'due_at' => $dueAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $pullCount = 0;
        Http::fake(function ($request) use (&$pullCount, $dueAt) {
            if ($request->method() === 'GET') {
                $pullCount++;

                return Http::response([
                    'items' => $pullCount === 1 ? [] : [[
                        'id' => 'task-event-1',
                        'summary' => 'Edited in Google',
                        'description' => 'External changes must not modify the ERP task',
                        'start' => ['dateTime' => $dueAt->toIso8601String()],
                        'end' => ['dateTime' => $dueAt->copy()->addHour()->toIso8601String()],
                        'updated' => now()->addMinute()->toIso8601String(),
                    ]],
                    'nextSyncToken' => 'calendar-cursor-'.$pullCount,
                ]);
            }

            $payload = [
                'id' => 'task-event-1',
                'summary' => $request['summary'],
                'description' => $request['description'],
                'start' => ['dateTime' => $dueAt->toIso8601String()],
                'end' => ['dateTime' => $dueAt->copy()->addHour()->toIso8601String()],
                'updated' => now()->toIso8601String(),
            ];

            return Http::response($payload);
        });

        $this->actingAsVerified($this->user)
            ->post(route('workspace.calendar.sync', $connection->id))
            ->assertRedirect();
        $this->actingAsVerified($this->user)
            ->post(route('workspace.calendar.sync', $connection->id))
            ->assertRedirect();

        $mapping = DB::table('calendar_event_sync_mappings')->where('connection_id', $connection->id)
            ->where('source_type', 'task')->first();
        $this->assertNotNull($mapping);
        $this->assertSame('Review proposal', DB::table('workspace_tasks')->where('organization_id', $this->organization->id)->value('title'));
        Http::assertSent(fn ($request) => $request->method() === 'PATCH'
            && str_contains($request->url(), '/events/task-event-1')
            && $request['summary'] === 'Task due: Review proposal');
    }

    public function test_outlook_sync_uses_graph_delta_and_exports_personal_events(): void
    {
        CalendarSyncAppSetting::create([
            'provider' => 'microsoft',
            'client_id' => 'microsoft-calendar-client',
            'client_secret' => 'microsoft-calendar-secret',
        ]);
        $connection = CalendarSyncConnection::create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->user->id,
            'provider' => 'microsoft',
            'provider_account_id' => 'microsoft-account-id',
            'access_token' => 'active-microsoft-access-token',
            'refresh_token' => 'active-microsoft-refresh-token',
            'token_expires_at' => now()->addHour(),
        ]);
        $startsAt = Carbon::now()->addDay()->startOfHour();
        $endsAt = $startsAt->copy()->addHour();
        DB::table('workspace_calendar_events')->insert([
            'organization_id' => $this->organization->id,
            'user_id' => $this->user->id,
            'title' => 'Outlook planning session',
            'description' => 'Export through Graph',
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'all_day' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Http::fake(function ($request) use ($startsAt, $endsAt) {
            if ($request->method() === 'GET') {
                return Http::response([
                    'value' => [],
                    '@odata.deltaLink' => 'https://graph.microsoft.com/v1.0/me/calendarView/delta?$deltatoken=opaque',
                ]);
            }

            return Http::response([
                'id' => 'outlook-event-1',
                'subject' => 'Outlook planning session',
                'body' => ['contentType' => 'text', 'content' => 'Export through Graph'],
                'start' => ['dateTime' => $startsAt->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC'],
                'end' => ['dateTime' => $endsAt->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC'],
                'isAllDay' => false,
                'isReminderOn' => false,
                'lastModifiedDateTime' => now()->toIso8601String(),
            ]);
        });

        $this->actingAsVerified($this->user)
            ->post(route('workspace.calendar.sync', $connection->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $storedCursor = DB::table('calendar_sync_connections')->where('id', $connection->id)->value('sync_cursor');
        $this->assertNotSame('https://graph.microsoft.com/v1.0/me/calendarView/delta?$deltatoken=opaque', $storedCursor);
        $this->assertSame(
            'https://graph.microsoft.com/v1.0/me/calendarView/delta?$deltatoken=opaque',
            CalendarSyncConnection::findOrFail($connection->id)->sync_cursor
        );
        $this->assertDatabaseHas('calendar_event_sync_mappings', [
            'connection_id' => $connection->id,
            'remote_event_id' => 'outlook-event-1',
        ]);
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_contains($request->url(), 'graph.microsoft.com/v1.0/me/events')
            && $request->hasHeader('Authorization', 'Bearer active-microsoft-access-token')
            && $request->hasHeader('Prefer', 'outlook.timezone="UTC", IdType="ImmutableId"'));
    }

    public function test_calendar_connections_cannot_be_synced_from_another_organization(): void
    {
        $connection = CalendarSyncConnection::create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->user->id,
            'provider' => 'google',
            'provider_account_id' => 'google-account-id',
            'access_token' => 'active-access-token',
            'refresh_token' => 'active-refresh-token',
        ]);
        $otherOrganization = Organization::create(['name' => 'Other organization', 'code' => 'OTHER']);
        $otherUser = $this->userFor($otherOrganization, 'Other Staff');

        Http::fake();
        $this->actingAsVerified($otherUser)
            ->post(route('workspace.calendar.sync', $connection->id))
            ->assertNotFound();
        Http::assertNothingSent();
    }

    private function userFor(Organization $organization, string $roleName): User
    {
        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        if ($roleName === 'Administrator') {
            $role->givePermissionTo(['integrations.view', 'integrations.manage', 'integrations.category.platform_api.view', 'integrations.category.platform_api.manage']);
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
