<?php

namespace Tests\Feature;

use App\Domain\Support\TicketWorkflow;
use App\Models\Organization;
use App\Models\TicketSlaPolicy;
use App\Models\User;
use App\Notifications\TicketAgentAssigned;
use App\Notifications\TicketRequesterUpdate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class TicketNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $creator;

    private User $assignee;

    private User $replacementAssignee;

    private User $requester;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->organization = Organization::firstOrFail();
        $this->creator = $this->organizationUser('creator@example.test', 'Administrator');
        $this->assignee = $this->organizationUser('agent@example.test');
        $this->replacementAssignee = $this->organizationUser('replacement@example.test');
        $this->requester = $this->organizationUser('requester@example.test');
    }

    public function test_ticket_creation_notifies_assignee_and_internal_requester_in_app_and_by_email(): void
    {
        Notification::fake();

        [$ticket] = app(TicketWorkflow::class)->create(
            $this->ticketData($this->assignee->id, $this->requester->email),
            $this->creator,
        );

        Notification::assertSentTo(
            $this->assignee,
            TicketAgentAssigned::class,
            fn (TicketAgentAssigned $notification, array $channels): bool => $channels === ['database', 'mail']
                && $notification->toDatabase($this->assignee)['ticket_id'] === $ticket->id,
        );
        Notification::assertSentTo(
            $this->requester,
            TicketRequesterUpdate::class,
            fn (TicketRequesterUpdate $notification, array $channels): bool => $channels === ['database', 'mail']
                && $notification->toDatabase($this->requester)['url'] === route('support.portal.show', $ticket->portal_token_encrypted),
        );
    }

    public function test_assignment_public_reply_and_status_updates_notify_requester_but_internal_notes_do_not(): void
    {
        [$ticket] = app(TicketWorkflow::class)->create(
            $this->ticketData($this->assignee->id, $this->requester->email),
            $this->creator,
        );
        Notification::fake();

        $this->actingAsVerified($this->creator)
            ->put(route('tickets.assignment.update', $ticket), [
                'assigned_to_id' => $this->replacementAssignee->id,
                'team_id' => '',
            ])
            ->assertRedirect();

        $workflow = app(TicketWorkflow::class);
        $workflow->reply($ticket->fresh(), [
            'body' => 'The customer-visible progress update.',
            'visibility' => 'public',
        ], $this->replacementAssignee);
        $workflow->reply($ticket->fresh(), [
            'body' => 'Private staff note.',
            'visibility' => 'internal',
        ], $this->replacementAssignee);
        $workflow->transition($ticket->fresh(), 'in_progress');

        Notification::assertSentTo(
            $this->replacementAssignee,
            TicketAgentAssigned::class,
            fn (TicketAgentAssigned $notification, array $channels): bool => $channels === ['database', 'mail'],
        );
        Notification::assertSentToTimes($this->requester, TicketRequesterUpdate::class, 3);
        Notification::assertSentTo(
            $this->requester,
            TicketRequesterUpdate::class,
            fn (TicketRequesterUpdate $notification, array $channels): bool => $channels === ['database', 'mail'],
        );
    }

    public function test_external_requester_receives_email_for_a_ticket_created_from_the_public_portal(): void
    {
        Notification::fake();

        [$ticket] = app(TicketWorkflow::class)->create(
            $this->ticketData(null, 'external-requester@example.test', 'portal'),
            null,
        );

        Notification::assertSentOnDemand(
            TicketRequesterUpdate::class,
            fn (TicketRequesterUpdate $notification, array $channels): bool => $channels === ['mail'],
        );

        app(TicketWorkflow::class)->reply($ticket, [
            'body' => 'A follow-up from the requester.',
            'visibility' => 'public',
        ], null, [], 'portal');

        Notification::assertSentOnDemandTimes(TicketRequesterUpdate::class, 2);
    }

    public function test_sla_escalation_notifies_the_new_agent_and_requester(): void
    {
        TicketSlaPolicy::create([
            'organization_id' => $this->organization->id,
            'priority' => 'normal',
            'response_minutes' => 60,
            'resolution_minutes' => 240,
            'escalation_owner_id' => $this->replacementAssignee->id,
        ]);
        [$ticket] = app(TicketWorkflow::class)->create(
            $this->ticketData($this->assignee->id, $this->requester->email),
            $this->creator,
        );
        $ticket->update(['first_response_due_at' => now()->subMinute()]);
        Notification::fake();

        $this->artisan('tickets:check-sla')->assertSuccessful();

        Notification::assertSentTo($this->replacementAssignee, TicketAgentAssigned::class);
        Notification::assertSentTo($this->requester, TicketRequesterUpdate::class);
    }

    private function organizationUser(string $email, ?string $role = null): User
    {
        $user = User::factory()->create([
            'email' => $email,
            'status' => 'active',
            'active_organization_id' => $this->organization->id,
        ]);
        $user->organizations()->attach($this->organization->id, ['scope' => 'organization']);
        if ($role) {
            $user->assignRole($role);
        }

        return $user;
    }

    private function ticketData(?int $assigneeId, string $requesterEmail, string $channel = 'manual'): array
    {
        return [
            'organization_id' => $this->organization->id,
            'subject' => 'Cannot access account',
            'priority' => 'normal',
            'channel' => $channel,
            'requester_name' => 'Ticket requester',
            'requester_email' => $requesterEmail,
            'assigned_to_id' => $assigneeId,
            'initial_message' => 'Please help me access my account.',
        ];
    }
}
