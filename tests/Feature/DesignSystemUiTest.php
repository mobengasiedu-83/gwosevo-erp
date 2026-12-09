<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Guards the shared design-system layer: every workspace screen must be served by
 * the same stylesheet, and feature views must not ship their own <style> blocks.
 */
class DesignSystemUiTest extends TestCase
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

    public function test_workspace_screens_load_the_shared_design_system_stylesheet(): void
    {
        $this->actingAsVerified($this->admin);

        $screens = [
            '/dashboard', '/admin', '/admin/identity/users', '/admin/identity/roles', '/admin/identity/activity',
            '/automation', '/security-centre', '/user-manual', '/user-manual?document=module-one.md',
            '/knowledge', '/knowledge?section=ai-search', '/projects',
            '/attendance', '/attendance/leave', '/procurement',
            '/commercial', '/commercial/price-lists', '/finance', '/finance/invoices',
            '/hr', '/structure', '/reports', '/integrations',
        ];

        foreach ($screens as $screen) {
            $this->get($screen)
                ->assertOk()
                ->assertSee('css/design-system.css', false);
        }
    }

    public function test_dashboard_presents_an_internal_summary_without_promotional_imagery(): void
    {
        $this->actingAsVerified($this->admin);

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('workspace-home-metrics', false)
            ->assertSee('Customize dashboard')
            ->assertDontSee('overview-hero', false)
            ->assertDontSee('images/brand/workspace.webp', false)
            ->assertDontSee('Capture a lead')
            ->assertDontSee('Explore CRM')
            ->assertDontSee('Stronger outcomes');
    }

    public function test_guests_receive_the_same_stylesheet_on_the_sign_in_shell(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('css/design-system.css', false);
    }

    public function test_feature_views_do_not_ship_their_own_stylesheets(): void
    {
        $this->actingAsVerified($this->admin);

        foreach (['/knowledge', '/projects', '/user-manual'] as $screen) {
            $html = $this->get($screen)->assertOk()->getContent();

            // The only inline block allowed is the runtime brand colour token.
            $this->assertSame(1, substr_count($html, '<style>'), $screen.' ships more than the brand token <style> block');
            $this->assertStringContainsString('<style>:root{--erp-brand:', $html, $screen.' lost the brand token block');
            $this->assertStringNotContainsString('.manual-hero{', $html, $screen.' still ships the manual stylesheet');
            $this->assertStringNotContainsString('.gantt-row{', $html, $screen.' still ships the gantt stylesheet');
        }
    }

    public function test_migrated_markup_keeps_the_layout_classes_the_stylesheet_targets(): void
    {
        $this->actingAsVerified($this->admin);

        $this->get('/user-manual')
            ->assertOk()
            ->assertSee('manual-hero', false)
            ->assertSee('manual-layout', false)
            ->assertSee('manual-prose', false);

        $this->get('/knowledge')
            ->assertOk()
            ->assertSee('class="stack"', false);
    }
}
