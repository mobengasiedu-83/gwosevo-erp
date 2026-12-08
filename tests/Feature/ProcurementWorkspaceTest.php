<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\AssetCustodyAssignedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Guards the Procurement & Assets layout: the dashboard is an oversight screen,
 * while supplier, order, stock and asset setup forms live in the submenus.
 */
class ProcurementWorkspaceTest extends TestCase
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

    public function test_dashboard_shows_oversight_queues_without_record_entry_forms(): void
    {
        $this->actingAsVerified($this->admin);

        $this->get('/procurement')
            ->assertOk()
            ->assertSee('Requisitions awaiting approval')
            ->assertSee('Purchase orders awaiting receipt')
            ->assertSee('Stock at or below reorder level')
            ->assertSee('Disposals awaiting approval')
            ->assertSee('Records &amp; setup', false)
            ->assertDontSee(route('procurement.suppliers.store'), false)
            ->assertDontSee(route('procurement.requests.store'), false)
            ->assertDontSee(route('procurement.orders.store'), false)
            ->assertDontSee(route('procurement.items.store'), false)
            ->assertDontSee(route('procurement.movements.store'), false)
            ->assertDontSee(route('procurement.assets.store'), false);
    }

    public function test_each_submenu_carries_the_setup_form_for_its_own_records(): void
    {
        $this->actingAsVerified($this->admin);

        $this->get('/procurement/workspace/suppliers')->assertOk()->assertSee(route('procurement.suppliers.store'), false);
        $this->get('/procurement/workspace/requisitions')->assertOk()->assertSee(route('procurement.requests.store'), false);
        $this->get('/procurement/workspace/purchase-orders')->assertOk()->assertSee(route('procurement.orders.store'), false)->assertSee('order-lines', false);
        $this->get('/procurement/workspace/inventory')->assertOk()
            ->assertSee(route('procurement.items.store'), false)
            ->assertSee(route('procurement.locations.store'), false)
            ->assertSee(route('procurement.movements.store'), false);
        $this->get('/procurement/workspace/asset-register')->assertOk()
            ->assertSee(route('procurement.assets.store'), false)
            ->assertSee(route('procurement.asset-categories.store'), false)
            ->assertSee('Register asset');
    }

    public function test_view_only_users_see_the_queues_without_record_entry_forms(): void
    {
        $viewer = User::factory()->create(['active_organization_id' => $this->organization->id, 'status' => 'active']);
        $viewer->organizations()->attach($this->organization->id, ['scope' => 'organization']);
        $viewer->givePermissionTo('procurement.view');

        $this->actingAsVerified($viewer)->get('/procurement')
            ->assertOk()
            ->assertSee('Requisitions awaiting approval')
            ->assertDontSee(route('procurement.suppliers.store'), false);

        $this->actingAsVerified($viewer)->get('/procurement/workspace/suppliers')
            ->assertOk()
            ->assertSee('needs the supplier management permission')
            ->assertDontSee(route('procurement.suppliers.store'), false);
    }

    public function test_requisition_form_offers_the_organization_departments_as_a_dropdown(): void
    {
        $this->actingAsVerified($this->admin);
        Department::create(['organization_id' => $this->organization->id, 'name' => 'Finance unit', 'code' => 'FIN', 'is_active' => 1]);
        Department::create(['organization_id' => $this->organization->id, 'name' => 'Retired unit', 'code' => 'OLD', 'is_active' => 0]);
        $other = Organization::create(['code' => 'DEPT-OTHER', 'name' => 'Other entity', 'is_active' => 1]);
        Department::create(['organization_id' => $other->id, 'name' => 'Foreign unit', 'code' => 'FOR', 'is_active' => 1]);

        $this->get('/procurement/workspace/requisitions')
            ->assertOk()
            ->assertSee('<select name="department_name">', false)
            ->assertSee('<option value="">Not specified</option>', false)
            ->assertSee('Finance unit')
            ->assertDontSee('Retired unit')
            ->assertDontSee('Foreign unit');
    }

    public function test_requisition_form_explains_when_no_departments_are_configured(): void
    {
        Department::query()->delete();

        $this->actingAsVerified($this->admin)->get('/procurement/workspace/requisitions')
            ->assertOk()
            ->assertSee('<option value="">Not specified</option>', false)
            ->assertSee('No active departments yet');
    }

    public function test_goods_receipt_submenu_holds_the_receive_form_for_open_orders(): void
    {
        $this->actingAsVerified($this->admin);
        $supplierId = DB::table('procurement_suppliers')->insertGetId([
            'organization_id' => $this->organization->id, 'code' => 'SUP-FORM', 'name' => 'Form Supplier',
            'status' => 'active', 'created_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $requestId = DB::table('procurement_requests')->insertGetId([
            'organization_id' => $this->organization->id, 'reference' => 'PR-FORM-1', 'title' => 'Form request',
            'currency' => 'GHS', 'estimated_total' => 100, 'status' => 'approved',
            'requested_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $orderId = DB::table('procurement_purchase_orders')->insertGetId([
            'organization_id' => $this->organization->id, 'request_id' => $requestId, 'supplier_id' => $supplierId,
            'reference' => 'PO-FORM-1', 'currency' => 'GHS', 'total' => 100, 'status' => 'issued',
            'ordered_on' => today()->toDateString(), 'created_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('procurement_purchase_order_lines')->insert([
            'purchase_order_id' => $orderId, 'description' => 'Paged line', 'quantity' => 5, 'unit_price' => 20,
            'received_quantity' => 0, 'line_total' => 100, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->get('/procurement/workspace/goods-receipt')
            ->assertOk()
            ->assertSee('Receive goods')
            ->assertSee(route('procurement.receipts.store', $orderId), false);

        $this->get('/procurement')->assertOk()->assertDontSee(route('procurement.receipts.store', $orderId), false);
    }

    public function test_asset_categories_can_be_created_and_feed_the_register_dropdown(): void
    {
        $this->actingAsVerified($this->admin);

        $this->post(route('procurement.asset-categories.store'), ['name' => 'IT equipment'])
            ->assertRedirect()
            ->assertSessionHas('success', 'Asset category added.');

        $this->assertDatabaseHas('procurement_asset_categories', [
            'organization_id' => $this->organization->id, 'name' => 'IT equipment', 'is_active' => 1,
        ]);

        $this->get('/procurement/workspace/asset-register')
            ->assertOk()
            ->assertSee('<select name="category">', false)
            ->assertSee(route('procurement.asset-categories.store'), false)
            ->assertSee('<option value="IT equipment"', false)
            ->assertSee('Asset categories');
    }

    public function test_asset_category_list_is_unique_per_organization_and_hides_other_tenants(): void
    {
        $this->actingAsVerified($this->admin);
        DB::table('procurement_asset_categories')->insert([
            ['organization_id' => $this->organization->id, 'name' => 'Retired kit', 'is_active' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $this->organization->id, 'name' => 'Vehicles', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $other = Organization::create(['code' => 'ASSET-OTHER', 'name' => 'Other entity', 'is_active' => 1]);
        DB::table('procurement_asset_categories')->insert([
            'organization_id' => $other->id, 'name' => 'Foreign kit', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->get('/procurement/workspace/asset-register')
            ->assertOk()
            ->assertSee('Vehicles')
            ->assertDontSee('Retired kit')
            ->assertDontSee('Foreign kit');

        $this->post(route('procurement.asset-categories.store'), ['name' => 'vehicles'])
            ->assertSessionHasErrors('name');
        $this->post(route('procurement.asset-categories.store'), ['name' => 'Retired kit'])
            ->assertRedirect()
            ->assertSessionHas('success', 'Asset category restored.');

        $this->assertSame(1, DB::table('procurement_asset_categories')->where('organization_id', $this->organization->id)->where('name', 'Retired kit')->count());
        $this->assertSame(1, (int) DB::table('procurement_asset_categories')->where('organization_id', $this->organization->id)->where('name', 'Retired kit')->value('is_active'));
    }

    public function test_registering_an_asset_accepts_only_listed_categories(): void
    {
        $this->actingAsVerified($this->admin);

        $this->post(route('procurement.assets.store'), ['name' => 'Laptop', 'category' => 'Unlisted kit', 'currency' => 'GHS'])
            ->assertSessionHasErrors('category');
        $this->assertDatabaseMissing('procurement_assets', ['name' => 'Laptop']);

        DB::table('procurement_asset_categories')->insert([
            'organization_id' => $this->organization->id, 'name' => 'IT equipment', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->post(route('procurement.assets.store'), ['name' => 'Laptop', 'category' => 'it equipment', 'currency' => 'GHS'])
            ->assertRedirect()
            ->assertSessionHas('success', 'Asset registered.');

        $this->assertDatabaseHas('procurement_assets', [
            'organization_id' => $this->organization->id, 'name' => 'Laptop', 'category' => 'IT equipment',
        ]);
    }

    public function test_view_only_users_cannot_create_asset_categories(): void
    {
        $viewer = User::factory()->create(['active_organization_id' => $this->organization->id, 'status' => 'active']);
        $viewer->organizations()->attach($this->organization->id, ['scope' => 'organization']);
        $viewer->givePermissionTo('procurement.view');

        $this->actingAsVerified($viewer)->get('/procurement/workspace/asset-register')
            ->assertOk()
            ->assertDontSee(route('procurement.asset-categories.store'), false);

        $this->actingAsVerified($viewer)->post(route('procurement.asset-categories.store'), ['name' => 'Sneaky kit'])
            ->assertForbidden();
        $this->assertDatabaseMissing('procurement_asset_categories', ['name' => 'Sneaky kit']);
    }

    public function test_assignments_submenu_has_no_header_action_button(): void
    {
        $this->actingAsVerified($this->admin);

        $this->get('/procurement/workspace/assignments')
            ->assertOk()
            ->assertSee('Assign asset')
            ->assertSee('No assignable assets yet')
            ->assertDontSee('href="#assign-asset"', false)
            ->assertDontSee('class="button" href="'.route('procurement.index').'"', false);

        $this->get('/procurement/workspace/suppliers')
            ->assertOk()
            ->assertSee('class="button" href="'.route('procurement.index').'"', false)
            ->assertSee('Procurement Dashboard');
    }

    public function test_asset_can_be_assigned_from_the_assignments_submenu(): void
    {
        $this->actingAsVerified($this->admin);
        $custodian = User::factory()->create(['active_organization_id' => $this->organization->id, 'status' => 'active']);
        $custodian->organizations()->attach($this->organization->id, ['scope' => 'organization']);
        $assetId = DB::table('procurement_assets')->insertGetId([
            'organization_id' => $this->organization->id, 'asset_tag' => 'AST-9001', 'name' => 'Field laptop',
            'status' => 'available', 'currency' => 'GHS', 'location' => 'Store room',
            'created_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->get('/procurement/workspace/assignments')
            ->assertOk()
            ->assertSee('AST-9001')
            ->assertSee('(unassigned)')
            ->assertSee(route('procurement.assignments.store'), false);

        $this->post(route('procurement.assignments.store'), ['asset_id' => $assetId, 'assigned_to' => $custodian->id, 'status' => 'assigned'])
            ->assertRedirect()
            ->assertSessionHas('success', 'Asset assigned. The assignee has been emailed the asset details and must accept the custody in the ERP.');

        $asset = DB::table('procurement_assets')->where('id', $assetId)->first();
        $this->assertSame($custodian->id, (int) $asset->assigned_to);
        $this->assertSame('assigned', $asset->status);
        $this->assertSame('Store room', $asset->location);

        $outsider = User::factory()->create(['status' => 'active']);
        $this->post(route('procurement.assignments.store'), ['asset_id' => $assetId, 'assigned_to' => $outsider->id, 'status' => 'assigned'])
            ->assertStatus(422);

        DB::table('procurement_assets')->where('id', $assetId)->update(['status' => 'disposed']);
        $this->post(route('procurement.assignments.store'), ['asset_id' => $assetId, 'assigned_to' => $custodian->id, 'status' => 'assigned'])
            ->assertStatus(422);
    }

    public function test_view_only_users_cannot_assign_assets(): void
    {
        $viewer = User::factory()->create(['active_organization_id' => $this->organization->id, 'status' => 'active']);
        $viewer->organizations()->attach($this->organization->id, ['scope' => 'organization']);
        $viewer->givePermissionTo('procurement.view');

        $this->actingAsVerified($viewer)->get('/procurement/workspace/assignments')
            ->assertOk()
            ->assertSee('Assignments are read-only for your role')
            ->assertDontSee(route('procurement.assignments.store'), false);

        $this->actingAsVerified($viewer)->post(route('procurement.assignments.store'), ['asset_id' => 1, 'assigned_to' => $viewer->id, 'status' => 'assigned'])
            ->assertForbidden();
    }

    public function test_assigning_an_asset_emails_the_details_and_holds_custody_until_the_assignee_accepts(): void
    {
        Notification::fake();
        $custodian = $this->custodian();
        DB::table('procurement_asset_categories')->insert([
            'organization_id' => $this->organization->id, 'name' => 'IT equipment', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $assetId = DB::table('procurement_assets')->insertGetId([
            'organization_id' => $this->organization->id, 'asset_tag' => 'AST-9001', 'name' => 'Field laptop',
            'category' => 'IT equipment', 'serial_number' => 'SN-5566', 'status' => 'available', 'currency' => 'GHS',
            'purchase_cost' => 5400, 'location' => 'Store room', 'notes' => 'Charger included',
            'created_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAsVerified($this->admin)
            ->post(route('procurement.assignments.store'), ['asset_id' => $assetId, 'assigned_to' => $custodian->id, 'status' => 'assigned'])
            ->assertRedirect()
            ->assertSessionHas('success', 'Asset assigned. The assignee has been emailed the asset details and must accept the custody in the ERP.');

        Notification::assertSentTo($custodian, AssetCustodyAssignedNotification::class, function (AssetCustodyAssignedNotification $notification, array $channels) use ($custodian) {
            $this->assertContains('mail', $channels);
            $this->assertContains('database', $channels);
            $mail = $notification->toMail($custodian);
            $lines = implode("\n", array_filter($mail->introLines, 'is_string'));
            $this->assertSame('Asset assigned to you: AST-9001 Field laptop', $mail->subject);
            $this->assertStringContainsString('Serial number: SN-5566', $lines);
            $this->assertStringContainsString('Location: Store room', $lines);
            $this->assertStringContainsString('Purchase cost: GHS 5,400.00', $lines);
            $this->assertStringContainsString('Notes: Charger included', $lines);
            $this->assertStringContainsString('Assigned by: '.$this->admin->name, $lines);
            $this->assertSame('Sign in to accept the asset', $mail->actionText);
            $this->assertSame(route('procurement.custody.index'), $mail->actionUrl);

            return true;
        });

        $asset = DB::table('procurement_assets')->where('id', $assetId)->first();
        $this->assertNotNull($asset->custody_assigned_at);
        $this->assertNull($asset->custody_accepted_at);

        $this->actingAsVerified($this->admin)->get('/procurement/workspace/assignments')
            ->assertOk()
            ->assertSee('Awaiting acceptance');

        $this->actingAsVerified($custodian)->get(route('procurement.custody.index'))
            ->assertOk()
            ->assertSee('Awaiting your acceptance')
            ->assertSee('AST-9001')
            ->assertSee(route('procurement.custody.accept', $assetId), false);

        $this->actingAsVerified($custodian)
            ->post(route('procurement.custody.accept', $assetId), ['note' => 'Received with a scratch on the lid.'])
            ->assertRedirect()
            ->assertSessionHas('success', 'Custody accepted.');

        $asset = DB::table('procurement_assets')->where('id', $assetId)->first();
        $this->assertNotNull($asset->custody_accepted_at);
        $this->assertSame('Received with a scratch on the lid.', $asset->custody_acceptance_note);
        $this->assertDatabaseHas('audit_events', [
            'event' => 'procurement.asset.custody_accepted', 'auditable_type' => 'procurement_assets', 'auditable_id' => $assetId,
        ]);

        $acceptedAt = $asset->custody_accepted_at;
        $this->actingAsVerified($custodian)
            ->post(route('procurement.custody.accept', $assetId), ['note' => 'Second signature'])
            ->assertSessionHas('success', 'Custody accepted.');
        $this->assertSame($acceptedAt, DB::table('procurement_assets')->where('id', $assetId)->value('custody_accepted_at'));
        $this->assertSame('Received with a scratch on the lid.', DB::table('procurement_assets')->where('id', $assetId)->value('custody_acceptance_note'));

        $this->actingAsVerified($this->admin)->get('/procurement/workspace/assignments')
            ->assertOk()
            ->assertSee('Accepted')
            ->assertDontSee('Awaiting acceptance');
    }

    public function test_only_the_assignee_can_accept_custody(): void
    {
        Notification::fake();
        $custodian = $this->custodian();
        $colleague = $this->custodian();
        $assetId = DB::table('procurement_assets')->insertGetId([
            'organization_id' => $this->organization->id, 'asset_tag' => 'AST-9002', 'name' => 'Field phone',
            'status' => 'assigned', 'currency' => 'GHS', 'assigned_to' => $custodian->id,
            'custody_assigned_at' => now(), 'created_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAsVerified($colleague)->post(route('procurement.custody.accept', $assetId))->assertForbidden();
        $this->actingAsVerified($this->admin)->post(route('procurement.custody.accept', $assetId))->assertForbidden();
        $this->assertNull(DB::table('procurement_assets')->where('id', $assetId)->value('custody_accepted_at'));

        $foreignOrganization = Organization::create(['code' => 'ASSET-FOREIGN', 'name' => 'Foreign entity', 'is_active' => 1]);
        $custodian->organizations()->attach($foreignOrganization->id, ['scope' => 'organization']);
        $foreignAssetId = DB::table('procurement_assets')->insertGetId([
            'organization_id' => $foreignOrganization->id, 'asset_tag' => 'AST-FOREIGN', 'name' => 'Foreign asset',
            'status' => 'assigned', 'currency' => 'GHS', 'assigned_to' => $custodian->id,
            'created_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAsVerified($custodian)->post(route('procurement.custody.accept', $foreignAssetId))->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->get(route('procurement.custody.index'))->assertRedirect(route('login'));
    }

    public function test_reassigning_an_asset_restarts_the_handover_for_the_new_assignee(): void
    {
        Notification::fake();
        $first = $this->custodian();
        $second = $this->custodian();
        $assetId = DB::table('procurement_assets')->insertGetId([
            'organization_id' => $this->organization->id, 'asset_tag' => 'AST-9003', 'name' => 'Shared tablet',
            'status' => 'available', 'currency' => 'GHS', 'created_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAsVerified($this->admin)->post(route('procurement.assignments.store'), ['asset_id' => $assetId, 'assigned_to' => $first->id, 'status' => 'assigned']);
        $this->actingAsVerified($first)->post(route('procurement.custody.accept', $assetId), ['note' => 'Signed for']);
        $this->assertNotNull(DB::table('procurement_assets')->where('id', $assetId)->value('custody_accepted_at'));

        $this->actingAsVerified($this->admin)->put(route('procurement.assets.update', $assetId), [
            'assigned_to' => $first->id, 'status' => 'assigned', 'location' => 'Desk 4', 'notes' => '',
        ])->assertSessionHas('success', 'Asset custody and status updated.');
        $this->assertNotNull(DB::table('procurement_assets')->where('id', $assetId)->value('custody_accepted_at'));
        $this->assertSame('Desk 4', DB::table('procurement_assets')->where('id', $assetId)->value('location'));
        Notification::assertSentToTimes($first, AssetCustodyAssignedNotification::class, 1);

        $this->actingAsVerified($this->admin)->post(route('procurement.assignments.store'), ['asset_id' => $assetId, 'assigned_to' => $second->id, 'status' => 'assigned'])
            ->assertSessionHas('success');

        $asset = DB::table('procurement_assets')->where('id', $assetId)->first();
        $this->assertSame($second->id, (int) $asset->assigned_to);
        $this->assertNotNull($asset->custody_assigned_at);
        $this->assertNull($asset->custody_accepted_at);
        $this->assertNull($asset->custody_acceptance_note);
        Notification::assertSentToTimes($second, AssetCustodyAssignedNotification::class, 1);
        Notification::assertSentToTimes($first, AssetCustodyAssignedNotification::class, 1);

        $this->actingAsVerified($this->admin)->put(route('procurement.assets.update', $assetId), ['assigned_to' => '', 'status' => 'available', 'location' => '', 'notes' => ''])
            ->assertSessionHas('success', 'Asset custody and status updated.');

        $asset = DB::table('procurement_assets')->where('id', $assetId)->first();
        $this->assertNull($asset->assigned_to);
        $this->assertNull($asset->custody_assigned_at);
        $this->assertNull($asset->custody_accepted_at);
        Notification::assertSentToTimes($second, AssetCustodyAssignedNotification::class, 1);
    }

    public function test_registering_an_asset_with_an_assignee_starts_the_handover_email(): void
    {
        Notification::fake();
        DB::table('procurement_asset_categories')->insert([
            'organization_id' => $this->organization->id, 'name' => 'IT equipment', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $custodian = $this->custodian();

        $this->actingAsVerified($this->admin)->post(route('procurement.assets.store'), [
            'name' => 'Desk phone', 'category' => 'IT equipment', 'currency' => 'GHS', 'assigned_to' => $custodian->id,
        ])->assertRedirect()->assertSessionHas('success', 'Asset registered.');

        $asset = DB::table('procurement_assets')->where('organization_id', $this->organization->id)->where('name', 'Desk phone')->first();
        $this->assertSame($custodian->id, (int) $asset->assigned_to);
        $this->assertSame('assigned', $asset->status);
        $this->assertNotNull($asset->custody_assigned_at);
        $this->assertNull($asset->custody_accepted_at);
        Notification::assertSentToTimes($custodian, AssetCustodyAssignedNotification::class, 1);

        $this->actingAsVerified($this->admin)->post(route('procurement.assets.store'), [
            'name' => 'Spare monitor', 'category' => 'IT equipment', 'currency' => 'GHS',
        ])->assertRedirect()->assertSessionHas('success', 'Asset registered.');

        Notification::assertSentToTimes($custodian, AssetCustodyAssignedNotification::class, 1);
    }

    private function custodian(): User
    {
        $custodian = User::factory()->create(['active_organization_id' => $this->organization->id, 'status' => 'active']);
        $custodian->organizations()->attach($this->organization->id, ['scope' => 'organization']);

        return $custodian;
    }
}
