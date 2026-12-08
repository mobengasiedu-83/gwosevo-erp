<?php

namespace Tests\Feature;

use App\Models\MicrosoftGraphAppSetting;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class MicrosoftGraphAppSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $administrator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $organization = Organization::firstOrFail();
        $this->administrator = User::factory()->create([
            'status' => 'active',
            'active_organization_id' => $organization->id,
        ]);
        $this->administrator->assignRole('Administrator');
    }

    public function test_super_admin_can_move_legacy_environment_settings_into_encrypted_integration_settings(): void
    {
        config([
            'knowledge.legacy_graph_tenant_id' => 'legacy-tenant',
            'knowledge.legacy_graph_client_id' => 'legacy-client',
            'knowledge.legacy_graph_client_secret' => 'legacy-secret',
        ]);

        $this->actingAsVerified($this->administrator)
            ->put(route('integrations.sharepoint.application.update'), [
                'tenant_id' => 'legacy-tenant',
                'client_id' => 'legacy-client',
                'client_secret' => '',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $settings = MicrosoftGraphAppSetting::query()->firstOrFail();
        $this->assertSame('legacy-tenant', $settings->tenant_id);
        $this->assertSame('legacy-client', $settings->client_id);
        $this->assertSame('legacy-secret', $settings->client_secret);
        $this->assertNotSame('legacy-secret', DB::table('microsoft_graph_app_settings')->value('client_secret'));

        $this->actingAsVerified($this->administrator)
            ->get(route('integrations.sections', 'connectors'))
            ->assertOk()
            ->assertSee('SharePoint / Microsoft Graph')
            ->assertDontSee('legacy-secret');

        $this->actingAsVerified($this->administrator)
            ->put(route('integrations.sharepoint.application.update'), [
                'tenant_id' => 'new-tenant',
                'client_id' => 'new-client',
                'client_secret' => '',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $settings->refresh();
        $this->assertSame('new-tenant', $settings->tenant_id);
        $this->assertSame('new-client', $settings->client_id);
        $this->assertSame('legacy-secret', $settings->client_secret);
    }

    public function test_non_super_admin_cannot_change_shared_graph_application_settings(): void
    {
        $organization = Organization::firstOrFail();
        $user = User::factory()->create([
            'status' => 'active',
            'active_organization_id' => $organization->id,
        ]);
        $user->organizations()->attach($organization->id, ['scope' => 'organization']);
        $user->givePermissionTo(Permission::firstOrCreate([
            'name' => 'integrations.manage',
            'guard_name' => 'web',
        ]));

        $this->actingAsVerified($user)
            ->put(route('integrations.sharepoint.application.update'), [
                'tenant_id' => 'tenant',
                'client_id' => 'client',
                'client_secret' => 'secret',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('microsoft_graph_app_settings', 0);
    }
}
