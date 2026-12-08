<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Notifications\TaskAssignedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class TaskAssignmentNotificationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $administrator;

    private User $assignee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->organization = Organization::firstOrFail();
        $this->administrator = User::factory()->create([
            'status' => 'active',
            'active_organization_id' => $this->organization->id,
        ]);
        $this->administrator->assignRole('Administrator');
        $this->administrator->organizations()->attach($this->organization->id, ['scope' => 'organization']);

        $this->assignee = User::factory()->create([
            'status' => 'active',
            'active_organization_id' => $this->organization->id,
        ]);
        $this->assignee->organizations()->attach($this->organization->id, ['scope' => 'organization']);
    }

    public function test_workspace_task_assignments_always_notify_including_self_assignments(): void
    {
        DB::table('automation_preferences')->insert([
            'organization_id' => $this->organization->id,
            'user_id' => $this->administrator->id,
            'event_key' => 'workspace.task.assigned',
            'in_app' => false,
            'email' => false,
            'sms' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Notification::fake();

        $this->actingAsVerified($this->administrator)
            ->post(route('workspace.tasks.store'), [
                'title' => 'Review the launch plan',
                'description' => 'Check the final milestones.',
                'priority' => 'normal',
                'assigned_to' => $this->administrator->id,
            ])
            ->assertRedirect(route('workspace.tasks.index'));

        Notification::assertSentTo(
            $this->administrator,
            TaskAssignedNotification::class,
            fn (TaskAssignedNotification $notification, array $channels): bool => $channels === ['database', 'mail']
                && $notification->toDatabase($this->administrator)['event_key'] === 'workspace.task.assigned',
        );
    }

    public function test_project_task_assignment_notifies_the_assignee_by_email_and_in_app(): void
    {
        $projectId = DB::table('projects')->insertGetId([
            'organization_id' => $this->organization->id,
            'name' => 'Website launch',
            'status' => 'active',
            'owner_id' => $this->administrator->id,
            'created_by' => $this->administrator->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Notification::fake();

        $this->actingAsVerified($this->administrator)
            ->post(route('projects.tasks.store', $projectId), [
                'title' => 'Prepare release notes',
                'description' => 'Summarize the deployment.',
                'owner_id' => $this->assignee->id,
                'priority' => 'medium',
                'status' => 'todo',
                'due_on' => '2026-12-20',
            ])
            ->assertRedirect();

        Notification::assertSentTo(
            $this->assignee,
            TaskAssignedNotification::class,
            fn (TaskAssignedNotification $notification, array $channels): bool => $channels === ['database', 'mail']
                && $notification->toDatabase($this->assignee)['event_key'] === 'project.task.assigned'
                && $notification->toDatabase($this->assignee)['url'] === route('projects.show', $projectId),
        );
    }
}
