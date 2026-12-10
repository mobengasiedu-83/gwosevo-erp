<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The in-app manual renders the maintained Markdown files directly, so every
 * top-level guide must stay listed on the guide page and remain reachable by
 * its document key.
 */
class UserManualTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The supplied top-level menu order, including the two areas documented
     * after it was delivered.
     */
    private const TOP_LEVEL_GUIDES = [
        'module-one-workspace.md',
        'module-two-crm.md',
        'module-three-social-media.md',
        'top-level-module-four-commercial-sales.md',
        'top-level-module-five-customer-experience.md',
        'top-level-module-six-human-resources.md',
        'top-level-module-seven-operations-projects.md',
        'top-level-module-eight-procurement-assets.md',
        'top-level-module-nine-finance.md',
        'top-level-module-ten-knowledge-intelligence.md',
        'top-level-module-eleven-administration.md',
        'top-level-module-twelve-marketing-digital-analytics.md',
        'top-level-module-thirteen-integration-api-management.md',
    ];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $organization = Organization::where('code', 'GWO-SEVO')->firstOrFail();
        $this->admin = User::factory()->create(['active_organization_id' => $organization->id, 'status' => 'active']);
        $this->admin->assignRole('Administrator');
    }

    public function test_the_guide_page_lists_every_top_level_module(): void
    {
        $response = $this->actingAsVerified($this->admin)->get('/user-manual')
            ->assertOk()
            ->assertSee('all 13 top-level menu areas')
            ->assertSee('<strong>Workspace</strong><small>', false)
            ->assertSee('Module 12 is')
            ->assertSee('Module 13 is')
            ->assertSee('Marketing &amp; Digital Analytics', false)
            ->assertSee('Integration &amp; API Management', false);

        $topLevelDocuments = $response->viewData('topLevelDocuments');

        $this->assertSame(self::TOP_LEVEL_GUIDES, array_keys($topLevelDocuments));

        foreach (self::TOP_LEVEL_GUIDES as $key) {
            $response->assertSee(route('user-manual', ['document' => $key]), false);
        }
    }

    public function test_every_top_level_module_guide_renders_its_menu(): void
    {
        $this->actingAsVerified($this->admin);

        foreach (self::TOP_LEVEL_GUIDES as $key) {
            $this->get('/user-manual?document='.$key)
                ->assertOk()
                ->assertSee('manual-prose', false);
        }

        $this->get('/user-manual?document=top-level-module-twelve-marketing-digital-analytics.md')
            ->assertOk()
            ->assertSee('Top-level Module 12', false)
            ->assertSee('Website &amp; App Analytics', false)
            ->assertSee(route('user-manual', ['document' => 'top-level-module-thirteen-integration-api-management.md']), false);

        $this->get('/user-manual?document=top-level-module-thirteen-integration-api-management.md')
            ->assertOk()
            ->assertSee('Top-level Module 13', false)
            ->assertSee('API tokens', false)
            ->assertSee(route('user-manual', ['document' => 'module-twenty-one.md']), false);
    }

    public function test_the_new_top_level_guides_link_only_to_served_documents(): void
    {
        $this->actingAsVerified($this->admin);

        foreach ([
            'top-level-module-twelve-marketing-digital-analytics.md',
            'top-level-module-thirteen-integration-api-management.md',
        ] as $key) {
            $response = $this->get('/user-manual?document='.$key)->assertOk();

            preg_match_all('/href="(?!https?:\/\/|\/)([^"]+\.md[^"]*)"/', $response->getContent(), $matches);

            $this->assertSame([], $matches[1], 'Every Markdown link in '.$key.' must resolve to a served document.');
        }

        $this->get('/user-manual?document=top-level-module-thirteen-integration-api-management.md')
            ->assertOk()
            ->assertSee('manual-table-scroll', false)
            ->assertSee('Where its figures are read');
    }
}
