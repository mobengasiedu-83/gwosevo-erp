<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\SystemSetting;
use App\Models\User;
use App\Domain\Administration\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The privacy policy and terms of service are public documents: applicants,
 * landing-page visitors and portal users must read them before submitting
 * anything, so they cannot sit behind authentication.
 */
class LegalPagesTest extends TestCase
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

    public function test_guests_can_read_the_privacy_policy(): void
    {
        $response = $this->get('/legal/privacy')
            ->assertOk()
            ->assertSee('Privacy policy')
            ->assertSee('Information the system records')
            ->assertSee('Cookies, sessions and browser storage')
            ->assertSee('How long records are kept')
            ->assertSee('legal-prose', false)
            ->assertSee('legal-toc', false)
            ->assertSee('legal-topbar', false)
            ->assertDontSee('workspace-sidebar', false)
            ->assertDontSee('{{company}}', false)
            ->assertDontSee('{{contact}}', false)
            ->assertDontSee('{{application_url}}', false);

        $this->assertNotEmpty($response->viewData('contents'), 'The policy must expose an on-this-page contents list.');
    }

    public function test_guests_can_read_the_terms_of_service(): void
    {
        $this->get('/legal/terms')
            ->assertOk()
            ->assertSee('Terms of service')
            ->assertSee('Acceptable use')
            ->assertSee('Organization data and ownership')
            ->assertSee('Governing law and disputes')
            ->assertSee('legal-prose', false)
            ->assertDontSee('{{company}}', false)
            ->assertDontSee('{{contact}}', false);
    }

    public function test_placeholders_are_replaced_from_the_administration_settings(): void
    {
        SystemSetting::create(['key' => 'company_name', 'value' => 'GWO SEVO Solutions']);
        SystemSetting::create(['key' => 'company_email', 'value' => 'privacy@gwosevo.example']);
        app(Settings::class)->refresh();

        $this->get('/legal/privacy')
            ->assertOk()
            ->assertSee('GWO SEVO Solutions')
            ->assertSee('privacy@gwosevo.example');
    }

    public function test_empty_contact_settings_fall_back_to_the_administrator_wording(): void
    {
        $this->get('/legal/terms')
            ->assertOk()
            ->assertSee('GWO SEVO ERP')
            ->assertSee('your organization administrator');
    }

    public function test_the_sign_in_screen_links_to_both_documents(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('href="'.route('legal.privacy').'"', false)
            ->assertSee('href="'.route('legal.terms').'"', false)
            ->assertSee('Privacy policy')
            ->assertSee('Terms of service');
    }

    public function test_signed_in_users_keep_the_workspace_shell_and_see_the_footer_links(): void
    {
        $this->actingAsVerified($this->admin);

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('href="'.route('legal.privacy').'"', false)
            ->assertSee('href="'.route('legal.terms').'"', false);

        $this->get('/legal/privacy')
            ->assertOk()
            ->assertSee('workspace-sidebar', false)
            ->assertSee('<title>Privacy policy ·', false)
            ->assertSee('Privacy policy')
            ->assertSee('Terms of service');
    }

    public function test_legal_document_folders_are_not_reachable_through_the_user_manual(): void
    {
        $this->actingAsVerified($this->admin);

        $this->get('/user-manual?document=legal/privacy-policy.md')->assertNotFound();
        $this->get('/user-manual?document=legal/terms-of-service.md')->assertNotFound();
    }

    public function test_an_unknown_legal_document_is_not_served(): void
    {
        $this->get('/legal/data-processing-agreement')->assertNotFound();
    }
}
