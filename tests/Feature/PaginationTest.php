<?php

namespace Tests\Feature;

use App\Domain\Administration\Settings;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Guards list pagination: every record listing screen must receive a paginator
 * from its controller instead of an unbounded collection or a hard row limit.
 */
class PaginationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->organization = Organization::where('code', 'GWO-SEVO')->firstOrFail();
        $this->admin = User::factory()->create(['active_organization_id' => $this->organization->id, 'status' => 'active']);
        $this->admin->assignRole('Administrator');
    }

    /**
     * @return array<string, array{0: string, 1: array<int, string>, 2?: array<int, string>}>
     */
    public static function listingScreens(): array
    {
        return [
            'attendance' => ['/attendance', ['records', 'leaveRequests', 'timesheets']],
            'projects' => ['/projects', ['projects']],
            'procurement dashboard' => ['/procurement', ['requests', 'orders', 'stock', 'disposals']],
            'procurement suppliers' => ['/procurement/workspace/suppliers', [], ['rows']],
            'procurement requisitions' => ['/procurement/workspace/requisitions', [], ['rows']],
            'procurement purchase orders' => ['/procurement/workspace/purchase-orders', [], ['rows']],
            'procurement goods receipt' => ['/procurement/workspace/goods-receipt', [], ['rows']],
            'procurement inventory' => ['/procurement/workspace/inventory', ['movements'], ['rows']],
            'procurement asset register' => ['/procurement/workspace/asset-register', [], ['rows']],
            'procurement maintenance' => ['/procurement/workspace/maintenance', [], ['rows']],
            'procurement disposals' => ['/procurement/workspace/transfers-disposal', [], ['rows']],
            'finance overview' => ['/finance', ['revenue']],
            'finance invoices' => ['/finance/invoices', ['invoices', 'revenue']],
            'finance payments' => ['/finance/payments', ['payments', 'revenue']],
            'finance credit notes' => ['/finance/credit-notes', ['credits', 'revenue']],
            'finance expenses' => ['/finance/expenses', ['expenses', 'revenue']],
            'finance budgets' => ['/finance/budgets', ['budgets', 'revenue']],
            'finance tax codes' => ['/finance/tax-codes', ['taxCodes', 'revenue']],
            'finance recurring' => ['/finance/recurring-invoices', ['recurring', 'revenue']],
            'finance approval limits' => ['/finance/approval-limits', ['limits', 'revenue']],
            'finance revenue' => ['/finance/revenue', ['revenue']],
            'finance receivables' => ['/finance/receivables', ['receivables', 'revenue']],
            'finance reports' => ['/finance/reports', ['revenue']],
            'performance' => ['/performance', ['cycles', 'reviews']],
            'reports custom' => ['/reports/sections/custom', ['savedReports', 'schedules']],
            'reports scheduled' => ['/reports/sections/scheduled', ['savedReports', 'schedules']],
            'workspace approvals' => ['/workspace/approvals', ['pendingSteps', 'history']],
            'hr reports' => ['/hr/reports', ['expiringContracts']],
            'knowledge analytics' => ['/knowledge/analytics', ['topQueries', 'feedback']],
            'account security' => ['/account/security', ['sessions']],
            'live monitoring' => ['/customer-experience/live-monitoring', ['extensions', 'calls']],
            'lead assignment rules' => ['/leads/assignment-rules', ['rules']],
            'security centre' => ['/security-centre', ['rotations', 'incidents', 'backups', 'auditEvents']],
            'marketing' => ['/marketing', ['campaigns', 'affiliates', 'consents']],
            'social assignments' => ['/social/assignments', ['items', 'posts']],
            'automation' => ['/automation', ['deliveryLogs']],
        ];
    }

    /**
     * @param  array<int, string>  $keys
     * @param  array<int, string>  $nestedKeys
     */
    #[DataProvider('listingScreens')]
    public function test_listing_screens_hand_the_view_a_paginator(string $screen, array $keys, array $nestedKeys = []): void
    {
        $this->actingAsVerified($this->admin);

        $response = $this->get($screen)->assertOk();

        foreach ($keys as $key) {
            $this->assertInstanceOf(Paginator::class, $response->viewData($key), $screen.' passes $'.$key.' as an unpaginated collection');
        }

        if ($nestedKeys !== []) {
            $page = $response->viewData('page');
            foreach ($nestedKeys as $key) {
                $this->assertInstanceOf(Paginator::class, $page[$key], $screen.' passes $page[\''.$key.'\'] as an unpaginated collection');
            }
        }
    }

    public function test_organization_people_list_is_paginated(): void
    {
        $this->actingAsVerified($this->admin);

        $response = $this->get('/structure/'.$this->organization->id)->assertOk();

        $this->assertInstanceOf(Paginator::class, $response->viewData('members'));
    }

    public function test_listings_use_the_configured_page_size(): void
    {
        $this->actingAsVerified($this->admin);

        $response = $this->get('/projects')->assertOk();

        $this->assertSame((int) app(Settings::class)->get('pagination'), $response->viewData('projects')->perPage());
    }

    public function test_paged_finance_tables_render_one_page_while_summaries_cover_every_row(): void
    {
        $this->actingAsVerified($this->admin);
        $perPage = (int) app(Settings::class)->get('pagination');

        for ($i = 1; $i <= $perPage + 1; $i++) {
            DB::table('finance_invoices')->insert([
                'organization_id' => $this->organization->id,
                'reference' => sprintf('INV-PAGE-%03d', $i),
                'customer_name' => 'Paged Customer '.$i,
                'currency' => 'GHS',
                'invoice_date' => today()->toDateString(),
                'due_date' => today()->addDays(30)->toDateString(),
                'subtotal' => 100,
                'tax_total' => 0,
                'total' => 100,
                'status' => 'issued',
                'created_by' => $this->admin->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $response = $this->get('/finance/invoices')->assertOk();

        $this->assertSame($perPage, $response->viewData('invoices')->count());
        $this->assertSame($perPage + 1, $response->viewData('invoices')->total());
        $this->assertSame($perPage + 1, $response->viewData('receivables')->total());
        $this->assertSame($perPage + 1, $response->viewData('sectionSummary')[0][1]);

        $this->get('/finance/invoices')
            ->assertOk()
            ->assertSee('INV-PAGE-016', false)
            ->assertSee('invoices=2', false)
            ->assertDontSee('INV-PAGE-001', false);

        $this->get('/finance/invoices?invoices=2')
            ->assertOk()
            ->assertSee('INV-PAGE-001', false);
    }

    public function test_procurement_orders_resolve_their_requisition_reference(): void
    {
        $this->actingAsVerified($this->admin);
        $supplierId = DB::table('procurement_suppliers')->insertGetId([
            'organization_id' => $this->organization->id, 'code' => 'SUP-PAGE', 'name' => 'Paged Supplier',
            'status' => 'active', 'created_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $requestId = DB::table('procurement_requests')->insertGetId([
            'organization_id' => $this->organization->id, 'reference' => 'PR-PAGE-1', 'title' => 'Paged request',
            'currency' => 'GHS', 'estimated_total' => 250, 'status' => 'approved',
            'requested_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('procurement_purchase_orders')->insert([
            'organization_id' => $this->organization->id, 'request_id' => $requestId, 'supplier_id' => $supplierId,
            'reference' => 'PO-PAGE-1', 'currency' => 'GHS', 'total' => 250, 'status' => 'issued',
            'ordered_on' => today()->toDateString(), 'created_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->get('/procurement')
            ->assertOk()
            ->assertSee('PO-PAGE-1', false)
            ->assertSee('PR-PAGE-1', false);
    }
}
