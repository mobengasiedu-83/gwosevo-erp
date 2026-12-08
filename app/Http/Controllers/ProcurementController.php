<?php

namespace App\Http\Controllers;

use App\Domain\Administration\AdminAudit;
use App\Domain\Administration\Modules;
use App\Domain\Administration\NumberSequence;
use App\Domain\Administration\Settings;
use App\Models\Department;
use App\Models\Organization;
use App\Notifications\AssetCustodyAssignedNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProcurementController extends Controller
{
    private function enabled(): void { abort_unless(app(Modules::class)->enabled('procurement'), 404); }
    private function allows(Request $request, string $permission): bool { return $request->user()->isSuperAdmin() || $request->user()->can($permission); }
    private function requirePermission(Request $request, string $permission): void { abort_unless($this->allows($request, $permission), 403); }
    private function organization(Request $request): Organization
    {
        $id = (int) ($request->user()->active_organization_id ?: $request->user()->organizations()->orderBy('organizations.name')->value('organizations.id'));
        abort_unless($id && $request->user()->canAccessOrganization($id), 403);
        $organization = Organization::findOrFail($id);
        abort_unless($organization->is_active || $request->user()->isSuperAdmin(), 403);
        return $organization;
    }

    /**
     * Asset categories are maintained per organization so the register form can
     * offer a controlled list instead of free text. Existing asset rows keep the
     * category name, so the stored value stays the canonical label.
     */
    private function assetCategoryName(Organization $org, ?string $name): ?string
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }
        $match = DB::table('procurement_asset_categories')->where('organization_id', $org->id)->where('is_active', true)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->value('name');
        if (! $match) {
            throw ValidationException::withMessages(['category' => 'Choose an asset category from the list, or add it under Asset categories first.']);
        }
        return $match;
    }

    /**
     * Custody columns for a handover. A new assignee starts a fresh handshake
     * (pending acceptance); the same assignee keeps their accepted state so an
     * unrelated location or status edit does not re-open the acceptance.
     *
     * @return array<string, mixed>
     */
    private function custodyColumns(?int $assigneeId, ?int $previousAssigneeId): array
    {
        if ($assigneeId === null) {
            return ['custody_assigned_at' => null, 'custody_accepted_at' => null, 'custody_acceptance_note' => null];
        }
        if ($previousAssigneeId !== null && $assigneeId === $previousAssigneeId) {
            return [];
        }

        return ['custody_assigned_at' => now(), 'custody_accepted_at' => null, 'custody_acceptance_note' => null];
    }

    /**
     * Email the assignee the full asset details and alert them in the app. The
     * email always carries the acceptance link because custody is only
     * confirmed once the assignee signs in and accepts the asset.
     */
    private function notifyCustodyHandover(Organization $org, int $assetId, ?int $assignerId): void
    {
        $asset = DB::table('procurement_assets')->where('organization_id', $org->id)->where('id', $assetId)->first();
        if (! $asset || $asset->assigned_to === null || $asset->status === 'disposed') {
            return;
        }
        $assignee = $org->users()->where('users.id', $asset->assigned_to)->first();
        if (! $assignee) {
            return;
        }
        $details = array_filter([
            'Category' => $asset->category,
            'Serial number' => $asset->serial_number,
            'Location' => $asset->location,
            'Status' => ucfirst(str_replace('_', ' ', $asset->status)),
            'Acquired on' => $asset->acquired_on ? Carbon::parse($asset->acquired_on)->format('M j, Y') : null,
            'Purchase cost' => $asset->purchase_cost !== null ? trim($asset->currency.' '.number_format((float) $asset->purchase_cost, 2)) : null,
            'Notes' => $asset->notes,
            'Assigned by' => $assignerId ? DB::table('users')->where('id', $assignerId)->value('name') : null,
        ], fn ($value) => filled($value));

        $assignee->notify(new AssetCustodyAssignedNotification(
            assetTag: (string) $asset->asset_tag,
            assetName: (string) $asset->name,
            details: array_map(fn ($value) => (string) $value, $details),
            organizationName: $org->name,
            acceptUrl: route('procurement.custody.index'),
            organizationId: (int) $org->id,
        ));
    }

    /**
     * The dashboard is an oversight screen only: approval queues, receiving work,
     * stock alerts and disposal decisions. Record entry and setup live in the
     * Procurement & Assets submenus so the dashboard stays readable.
     */
    public function index(Request $request)
    {
        $this->enabled();
        abort_unless($this->allows($request, 'procurement.view') || $this->allows($request, 'procurement.requests.create') || $this->allows($request, 'procurement.inventory.manage') || $this->allows($request, 'procurement.assets.manage'), 403);
        $org = $this->organization($request);
        $perPage = (int) app(Settings::class)->get('pagination', 15);
        $stats = [
            'pending_requests' => DB::table('procurement_requests')->where('organization_id', $org->id)->where('status', 'pending_approval')->count(),
            'open_orders' => DB::table('procurement_purchase_orders')->where('organization_id', $org->id)->whereIn('status', ['issued', 'part_received'])->count(),
            'low_stock' => DB::table('procurement_stock_balances as b')->join('procurement_stock_items as i', 'i.id', '=', 'b.stock_item_id')->where('b.organization_id', $org->id)->whereColumn('b.quantity', '<=', 'i.reorder_level')->count(),
            'active_assets' => DB::table('procurement_assets')->where('organization_id', $org->id)->whereNotIn('status', ['disposed'])->count(),
            'pending_disposals' => DB::table('procurement_asset_disposals as d')->join('procurement_assets as a', 'a.id', '=', 'd.asset_id')->where('a.organization_id', $org->id)->where('d.status', 'pending_approval')->count(),
        ];
        $spend = DB::table('procurement_purchase_orders')->where('organization_id', $org->id)->whereNotIn('status', ['cancelled'])->selectRaw('currency, sum(total) as total')->groupBy('currency')->orderBy('currency')->get();
        $requests = DB::table('procurement_requests as r')->leftJoin('users as u', 'u.id', '=', 'r.requested_by')->where('r.organization_id', $org->id)->where('r.status', 'pending_approval')->select('r.*', 'u.name as requester_name')->orderBy('r.needed_by')->orderBy('r.id')->paginate($perPage, ['*'], 'requests')->withQueryString();
        $orders = DB::table('procurement_purchase_orders as p')->join('procurement_suppliers as s', 's.id', '=', 'p.supplier_id')->leftJoin('procurement_requests as r', 'r.id', '=', 'p.request_id')->where('p.organization_id', $org->id)->whereIn('p.status', ['issued', 'part_received'])->select('p.*', 's.name as supplier_name', 'r.reference as request_reference')->orderBy('p.expected_on')->orderBy('p.id')->paginate($perPage, ['*'], 'orders')->withQueryString();
        $stock = DB::table('procurement_stock_balances as b')->join('procurement_stock_items as i', 'i.id', '=', 'b.stock_item_id')->join('procurement_stock_locations as l', 'l.id', '=', 'b.location_id')->where('b.organization_id', $org->id)->whereColumn('b.quantity', '<=', 'i.reorder_level')->select('b.*', 'i.sku', 'i.name as item_name', 'i.unit', 'i.reorder_level', 'l.name as location_name')->orderBy('i.name')->orderBy('l.name')->paginate($perPage, ['*'], 'stock')->withQueryString();
        $disposals = DB::table('procurement_asset_disposals as d')->join('procurement_assets as a', 'a.id', '=', 'd.asset_id')->where('a.organization_id', $org->id)->where('d.status', 'pending_approval')->select('d.*', 'a.asset_tag', 'a.name as asset_name')->orderByDesc('d.created_at')->orderByDesc('d.id')->paginate($perPage, ['*'], 'disposals')->withQueryString();
        $links = [];
        foreach ([
            ['Suppliers', 'procurement.suppliers.manage', 'suppliers', 'users'],
            ['Requisitions', 'procurement.requests.create', 'requisitions', 'file'],
            ['Approvals', 'procurement.requests.approve', 'approvals', 'check'],
            ['Purchase Orders', 'procurement.orders.manage', 'purchase-orders', 'file'],
            ['Goods Receipt', 'procurement.receipts.manage', 'goods-receipt', 'check'],
            ['Inventory', 'procurement.inventory.manage', 'inventory', 'grid'],
            ['Asset Register', 'procurement.assets.manage', 'asset-register', 'file'],
            ['Maintenance', 'procurement.assets.manage', 'maintenance', 'settings'],
            ['Transfers & Disposal', 'procurement.assets.manage', 'transfers-disposal', 'arrow'],
        ] as [$label, $permission, $section, $icon]) {
            if ($this->allows($request, $permission)) {
                $links[] = ['label' => $label, 'route' => 'procurement.workspace', 'parameters' => ['section' => $section], 'icon' => $icon];
            }
        }
        return view('procurement.index', compact('org', 'stats', 'spend', 'requests', 'orders', 'stock', 'disposals', 'links'));
    }

    public function workspace(Request $request, string $section)
    {
        $this->enabled();
        $org = $this->organization($request);
        $permission = match ($section) {
            'suppliers' => 'procurement.suppliers.manage', 'requisitions' => 'procurement.requests.create',
            'approvals' => 'procurement.requests.approve', 'rfqs', 'comparisons', 'purchase-orders', 'supplier-invoices' => 'procurement.orders.manage',
            'goods-receipt' => 'procurement.receipts.manage', 'inventory' => 'procurement.inventory.manage',
            'asset-register', 'assignments', 'maintenance', 'transfers-disposal' => 'procurement.assets.manage',
            'reports' => 'procurement.reports.view', default => 'procurement.view',
        };
        abort_unless($this->allows($request, 'procurement.view') || $this->allows($request, $permission), 403);
        $planned = in_array($section, ['rfqs', 'comparisons', 'supplier-invoices'], true);
        $perPage = (int) app(Settings::class)->get('pagination', 15);
        $page = match ($section) {
            'suppliers' => ['title' => 'Suppliers', 'description' => 'Register suppliers, keep due-diligence evidence and review the active register.', 'table' => 'Supplier register', 'columns' => ['code' => 'Code', 'name' => 'Supplier', 'email' => 'Email', 'phone' => 'Phone', 'due_diligence_notes' => 'Due diligence', 'status' => 'Status'], 'rows' => DB::table('procurement_suppliers')->where('organization_id', $org->id)->orderBy('name')->orderBy('id')->paginate($perPage, ['*'], 'rows')->withQueryString()],
            'requisitions', 'approvals' => ['title' => $section === 'approvals' ? 'Approvals' : 'Requisitions', 'description' => $section === 'approvals' ? 'Purchase requests and their independent approval decisions.' : 'Submit purchase requests with their business need, then track approval status.', 'columns' => ['reference' => 'Reference', 'title' => 'Request', 'requester_name' => 'Requester', 'needed_by' => 'Needed by', 'estimated_total' => 'Estimate', 'status' => 'Status'], 'rows' => DB::table('procurement_requests as r')->leftJoin('users as u', 'u.id', '=', 'r.requested_by')->where('r.organization_id', $org->id)->select('r.*', 'u.name as requester_name')->orderByDesc('r.created_at')->orderByDesc('r.id')->paginate($perPage, ['*'], 'rows')->withQueryString()],
            'purchase-orders' => ['title' => 'Purchase Orders', 'description' => 'Issue purchase orders from approved requisitions and review commitments by supplier.', 'table' => 'Issued purchase orders', 'columns' => ['reference' => 'Order', 'supplier_name' => 'Supplier', 'request_reference' => 'Requisition', 'currency' => 'Currency', 'total' => 'Total', 'ordered_on' => 'Ordered', 'expected_on' => 'Expected', 'status' => 'Status'], 'rows' => DB::table('procurement_purchase_orders as p')->join('procurement_suppliers as s', 's.id', '=', 'p.supplier_id')->leftJoin('procurement_requests as r', 'r.id', '=', 'p.request_id')->where('p.organization_id', $org->id)->select('p.*', 's.name as supplier_name', 'r.reference as request_reference')->orderByDesc('p.ordered_on')->orderByDesc('p.id')->paginate($perPage, ['*'], 'rows')->withQueryString()],
            'goods-receipt' => ['title' => 'Goods Receipt', 'description' => 'Receive outstanding order quantities and record delivery discrepancies.', 'columns' => ['reference' => 'Order', 'supplier_name' => 'Supplier', 'expected_on' => 'Expected', 'status' => 'Status'], 'rows' => DB::table('procurement_purchase_orders as p')->join('procurement_suppliers as s', 's.id', '=', 'p.supplier_id')->where('p.organization_id', $org->id)->whereIn('p.status', ['issued', 'part_received'])->select('p.*', 's.name as supplier_name')->orderBy('p.expected_on')->orderBy('p.id')->paginate($perPage, ['*'], 'rows')->withQueryString()],
            'inventory' => ['title' => 'Inventory', 'description' => 'Stock items, locations, balances and controlled stock movements.', 'table' => 'Stock balances', 'columns' => ['sku' => 'SKU', 'item' => 'Item', 'location' => 'Location', 'quantity' => 'On hand', 'unit' => 'Unit', 'reorder_level' => 'Reorder level'], 'rows' => DB::table('procurement_stock_balances as b')->join('procurement_stock_items as i', 'i.id', '=', 'b.stock_item_id')->join('procurement_stock_locations as l', 'l.id', '=', 'b.location_id')->where('b.organization_id', $org->id)->select('i.sku', 'i.name as item', 'l.name as location', 'b.quantity', 'i.unit', 'i.reorder_level')->orderBy('i.name')->paginate($perPage, ['*'], 'rows')->withQueryString()],

            'asset-register' => ['title' => 'Asset Register', 'description' => 'Register assets, then update custody, schedule maintenance or request disposal.', 'columns' => ['asset_tag' => 'Asset tag', 'name' => 'Asset', 'category' => 'Category', 'location' => 'Location', 'assignee_name' => 'Assigned to', 'status' => 'Status', 'acquired_on' => 'Acquired'], 'rows' => DB::table('procurement_assets as a')->leftJoin('users as u', 'u.id', '=', 'a.assigned_to')->where('a.organization_id', $org->id)->select('a.*', 'u.name as assignee_name')->orderBy('a.name')->orderBy('a.id')->paginate($perPage, ['*'], 'rows')->withQueryString()],
            'assignments' => ['title' => 'Assignments', 'description' => 'Current asset custody by employee and location, including the handover acceptance state.', 'table' => 'Asset custody', 'action' => false, 'columns' => ['asset_tag' => 'Asset tag', 'name' => 'Asset', 'category' => 'Category', 'location' => 'Location', 'assignee' => 'Assigned to', 'status' => 'Status', 'custody_accepted_at' => 'Acceptance', 'acquired_on' => 'Acquired'], 'rows' => DB::table('procurement_assets as a')->leftJoin('users as u', 'u.id', '=', 'a.assigned_to')->where('a.organization_id', $org->id)->select('a.id', 'a.asset_tag', 'a.name', 'a.category', 'a.location', 'a.assigned_to', 'u.name as assignee', 'a.status', 'a.custody_assigned_at', 'a.custody_accepted_at', 'a.custody_acceptance_note', 'a.acquired_on')->orderBy('a.name')->orderBy('a.id')->paginate($perPage, ['*'], 'rows')->withQueryString()],
            'maintenance' => ['title' => 'Maintenance', 'description' => 'Scheduled and completed asset service history. Scheduling starts from the Asset Register.', 'columns' => ['asset_tag' => 'Asset tag', 'asset' => 'Asset', 'description' => 'Work', 'scheduled_on' => 'Scheduled', 'completed_on' => 'Completed', 'cost' => 'Cost', 'status' => 'Status'], 'rows' => DB::table('procurement_asset_maintenance as m')->join('procurement_assets as a', 'a.id', '=', 'm.asset_id')->where('a.organization_id', $org->id)->select('m.*', 'a.asset_tag', 'a.name as asset')->orderByRaw('m.completed_on is null desc')->orderBy('m.scheduled_on')->orderBy('m.id')->paginate($perPage, ['*'], 'rows')->withQueryString()],
            'transfers-disposal' => ['title' => 'Transfers & Disposal', 'description' => 'Disposal requests and independent decisions. Custody and location changes are recorded in the Asset Register.', 'columns' => ['asset_tag' => 'Asset tag', 'asset' => 'Asset', 'reason' => 'Reason', 'status' => 'Decision', 'created_at' => 'Requested'], 'rows' => DB::table('procurement_asset_disposals as d')->join('procurement_assets as a', 'a.id', '=', 'd.asset_id')->where('a.organization_id', $org->id)->select('d.*', 'a.asset_tag', 'a.name as asset')->orderByDesc('d.created_at')->orderByDesc('d.id')->paginate($perPage, ['*'], 'rows')->withQueryString()],
            'reports' => ['title' => 'Procurement Reports', 'description' => 'Organization scoped purchasing commitments by currency.', 'table' => 'Committed spend by currency', 'columns' => ['currency' => 'Currency', 'orders' => 'Purchase orders', 'committed_spend' => 'Committed spend'], 'rows' => DB::table('procurement_purchase_orders')->where('organization_id', $org->id)->select('currency')->selectRaw('count(*) as orders, sum(total) as committed_spend')->groupBy('currency')->orderBy('currency')->get()],
            default => ['title' => ['rfqs' => 'RFQs', 'comparisons' => 'Comparisons', 'supplier-invoices' => 'Supplier Invoices'][$section] ?? ucfirst(str_replace('-', ' ', $section)), 'description' => 'This workflow is listed in the approved register, but its validation, approval and finance hand-off rules are marked for business confirmation.', 'columns' => [], 'rows' => collect()],
        };
        if ($section === 'goods-receipt') {
            foreach ($page['rows'] as $order) $order->lines = DB::table('procurement_purchase_order_lines')->where('purchase_order_id', $order->id)->get();
        }
        $supplierOptions = $section === 'purchase-orders'
            ? DB::table('procurement_suppliers')->where('organization_id', $org->id)->where('status', 'active')->orderBy('name')->get(['id', 'code', 'name'])
            : collect();
        $approvedRequests = $section === 'purchase-orders'
            ? DB::table('procurement_requests')->where('organization_id', $org->id)->where('status', 'approved')->orderByDesc('created_at')->get(['id', 'reference', 'title', 'currency', 'estimated_total'])
            : collect();
        $stockItems = in_array($section, ['purchase-orders', 'inventory'], true)
            ? DB::table('procurement_stock_items')->where('organization_id', $org->id)->where('is_active', true)->orderBy('name')->get()
            : collect();
        $stockLocations = in_array($section, ['goods-receipt', 'inventory'], true)
            ? DB::table('procurement_stock_locations')->where('organization_id', $org->id)->where('is_active', true)->orderBy('name')->get()
            : collect();
        $movements = $section === 'inventory'
            ? DB::table('procurement_stock_movements as m')->join('procurement_stock_items as i', 'i.id', '=', 'm.stock_item_id')->leftJoin('procurement_stock_locations as f', 'f.id', '=', 'm.from_location_id')->leftJoin('procurement_stock_locations as t', 't.id', '=', 'm.to_location_id')->where('m.organization_id', $org->id)->select('m.*', 'i.sku', 'i.name as item_name', 'f.name as from_name', 't.name as to_name')->orderByDesc('m.created_at')->orderByDesc('m.id')->paginate($perPage, ['*'], 'movements')->withQueryString()
            : collect();
        $members = in_array($section, ['asset-register', 'assignments'], true)
            ? $org->users()->orderBy('name')->get(['users.id', 'users.name'])
            : collect();
        $assignableAssets = $section === 'assignments'
            ? DB::table('procurement_assets as a')->leftJoin('users as u', 'u.id', '=', 'a.assigned_to')->where('a.organization_id', $org->id)->where('a.status', '!=', 'disposed')->select('a.id', 'a.asset_tag', 'a.name', 'a.status', 'a.location', 'a.assigned_to', 'u.name as assignee_name')->orderBy('a.asset_tag')->get()
            : collect();
        $departmentOptions = $section === 'requisitions'
            ? Department::where('organization_id', $org->id)->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            : collect();
        $assetCategories = $section === 'asset-register'
            ? DB::table('procurement_asset_categories as c')->where('c.organization_id', $org->id)->where('c.is_active', true)->select('c.id', 'c.name')
                ->selectSub(fn ($q) => $q->from('procurement_assets as a')->whereColumn('a.category', 'c.name')->where('a.organization_id', $org->id)->selectRaw('count(*)'), 'assets_count')
                ->orderBy('c.name')->get()
            : collect();
        return view('procurement.workspace', compact('org', 'section', 'page', 'planned', 'supplierOptions', 'approvedRequests', 'stockItems', 'stockLocations', 'movements', 'members', 'departmentOptions', 'assetCategories', 'assignableAssets'));
    }

    public function supplierStore(Request $request)
    {
        $this->enabled(); $this->requirePermission($request, 'procurement.suppliers.manage'); $org = $this->organization($request);
        $d = $request->validate(['name' => ['required','string','max:180'], 'email' => ['nullable','email','max:180'], 'phone' => ['nullable','string','max:50'], 'address' => ['nullable','string','max:3000'], 'tax_number' => ['nullable','string','max:80'], 'due_diligence_notes' => ['nullable','string','max:5000']]);
        $id = DB::transaction(function () use ($d, $org, $request) { return DB::table('procurement_suppliers')->insertGetId($d + ['organization_id'=>$org->id,'code'=>app(NumberSequence::class)->next('supplier'),'status'=>'active','created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]); });
        AdminAudit::record('procurement.supplier.created', 'procurement_suppliers', $id, null, ['name'=>$d['name']], $org->id);
        return back()->with('success', 'Supplier registered.');
    }

    public function requestStore(Request $request)
    {
        $this->enabled(); $this->requirePermission($request, 'procurement.requests.create'); $org = $this->organization($request);
        $d = $request->validate(['title'=>['required','string','max:180'],'description'=>['nullable','string','max:5000'],'department_name'=>['nullable','string','max:120'],'needed_by'=>['nullable','date','after_or_equal:today'],'currency'=>['required','regex:/^[A-Z]{3}$/'],'estimated_total'=>['required','numeric','gt:0','max:100000000000']]);
        $id = DB::transaction(function () use ($d,$org,$request) { $id=DB::table('procurement_requests')->insertGetId($d+['organization_id'=>$org->id,'reference'=>app(NumberSequence::class)->next('purchase_request'),'status'=>'pending_approval','requested_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]); DB::table('procurement_request_approvals')->insert(['request_id'=>$id,'requested_by'=>$request->user()->id,'status'=>'pending','created_at'=>now(),'updated_at'=>now()]); return $id; });
        AdminAudit::record('procurement.request.submitted','procurement_requests',$id,null,['estimated_total'=>$d['estimated_total']],$org->id);
        return back()->with('success','Purchase request sent for approval.');
    }

    public function requestDecision(Request $request, int $purchaseRequest)
    {
        $this->enabled(); $this->requirePermission($request,'procurement.requests.approve'); $org=$this->organization($request);
        $d=$request->validate(['decision'=>['required',Rule::in(['approved','rejected'])],'decision_note'=>['nullable','string','max:2000']]);
        $record=DB::table('procurement_requests')->where('organization_id',$org->id)->where('id',$purchaseRequest)->first() ?: abort(404);
        abort_unless($record->status==='pending_approval',422); abort_if((int)$record->requested_by===(int)$request->user()->id,403,'You cannot approve your own request.');
        DB::transaction(function()use($d,$record,$request){DB::table('procurement_requests')->where('id',$record->id)->update(['status'=>$d['decision'],'decision_note'=>$d['decision_note']??null,'decided_by'=>$request->user()->id,'decided_at'=>now(),'updated_at'=>now()]);DB::table('procurement_request_approvals')->where('request_id',$record->id)->where('status','pending')->update(['status'=>$d['decision'],'decision_note'=>$d['decision_note']??null,'decided_by'=>$request->user()->id,'decided_at'=>now(),'updated_at'=>now()]);});
        AdminAudit::record('procurement.request.'.$d['decision'],'procurement_requests',$record->id,['status'=>'pending_approval'],['status'=>$d['decision']],$org->id);
        return back()->with('success','Purchase request decision recorded.');
    }

    public function orderStore(Request $request)
    {
        $this->enabled(); $this->requirePermission($request,'procurement.orders.manage'); $org=$this->organization($request);
        $d=$request->validate(['request_id'=>['required','integer'],'supplier_id'=>['required','integer'],'ordered_on'=>['required','date'],'expected_on'=>['nullable','date','after_or_equal:ordered_on'],'currency'=>['required','regex:/^[A-Z]{3}$/'],'lines'=>['required','array','min:1','max:100'],'lines.*.description'=>['required','string','max:240'],'lines.*.stock_item_id'=>['nullable','integer'],'lines.*.quantity'=>['required','numeric','gt:0','max:100000000'],'lines.*.unit_price'=>['required','numeric','min:0','max:100000000000']]);
        $pr=DB::table('procurement_requests')->where('organization_id',$org->id)->where('id',$d['request_id'])->first()?:abort(404);abort_unless($pr->status==='approved',422,'Only approved requests can become purchase orders.');abort_unless(DB::table('procurement_suppliers')->where('organization_id',$org->id)->where('id',$d['supplier_id'])->where('status','active')->exists(),422);
        foreach($d['lines'] as $line)if(!empty($line['stock_item_id']))abort_unless(DB::table('procurement_stock_items')->where('organization_id',$org->id)->where('id',$line['stock_item_id'])->exists(),422);
        $id=DB::transaction(function()use($d,$org,$request,$pr){$total=collect($d['lines'])->sum(fn($l)=>(float)$l['quantity']*(float)$l['unit_price']);$id=DB::table('procurement_purchase_orders')->insertGetId(['organization_id'=>$org->id,'request_id'=>$pr->id,'supplier_id'=>$d['supplier_id'],'reference'=>app(NumberSequence::class)->next('purchase_order'),'currency'=>$d['currency'],'total'=>$total,'status'=>'issued','ordered_on'=>$d['ordered_on'],'expected_on'=>$d['expected_on']??null,'created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);foreach($d['lines'] as $line){$qty=(float)$line['quantity'];$price=(float)$line['unit_price'];DB::table('procurement_purchase_order_lines')->insert(['purchase_order_id'=>$id,'stock_item_id'=>$line['stock_item_id']??null,'description'=>$line['description'],'quantity'=>$qty,'unit_price'=>$price,'received_quantity'=>0,'line_total'=>$qty*$price,'created_at'=>now(),'updated_at'=>now()]);}return$id;});
        AdminAudit::record('procurement.purchase_order.issued','procurement_purchase_orders',$id,null,['request_id'=>$pr->id,'total'=>$total],$org->id);
        return back()->with('success','Purchase order issued.');
    }

    public function receiptStore(Request $request, int $order)
    {
        $this->enabled();$this->requirePermission($request,'procurement.receipts.manage');$org=$this->organization($request);$d=$request->validate(['received_on'=>['required','date'],'notes'=>['nullable','string','max:3000'],'lines'=>['required','array','min:1'],'lines.*.purchase_order_line_id'=>['required','integer'],'lines.*.quantity'=>['required','numeric','gt:0','max:100000000'],'lines.*.location_id'=>['nullable','integer'],'lines.*.discrepancy_note'=>['nullable','string','max:500']]);
        $po=DB::table('procurement_purchase_orders')->where('organization_id',$org->id)->where('id',$order)->first()?:abort(404);abort_if($po->status==='received',422,'This order is fully received.');foreach($d['lines'] as $l){$line=DB::table('procurement_purchase_order_lines')->where('purchase_order_id',$po->id)->where('id',$l['purchase_order_line_id'])->first()?:abort(422);abort_if((float)$l['quantity']>(float)$line->quantity-(float)$line->received_quantity,422,'Receipt quantity exceeds the outstanding order quantity.');if($line->stock_item_id){abort_unless(!empty($l['location_id'])&&DB::table('procurement_stock_locations')->where('organization_id',$org->id)->where('id',$l['location_id'])->where('is_active',true)->exists(),422,'Choose an active stock location for stocked goods.');}}
        DB::transaction(function()use($d,$po,$org,$request){DB::table('procurement_purchase_orders')->where('id',$po->id)->lockForUpdate()->first();$receipt=DB::table('procurement_goods_receipts')->insertGetId(['organization_id'=>$org->id,'purchase_order_id'=>$po->id,'reference'=>app(NumberSequence::class)->next('goods_receipt'),'received_on'=>$d['received_on'],'notes'=>$d['notes']??null,'received_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);foreach($d['lines'] as $l){$line=DB::table('procurement_purchase_order_lines')->where('purchase_order_id',$po->id)->where('id',$l['purchase_order_line_id'])->lockForUpdate()->first();abort_unless($line,422,'Purchase order line not found.');$qty=(float)$l['quantity'];abort_if($qty>(float)$line->quantity-(float)$line->received_quantity,422,'Receipt quantity exceeds the outstanding order quantity.');DB::table('procurement_goods_receipt_lines')->insert(['receipt_id'=>$receipt,'purchase_order_line_id'=>$line->id,'location_id'=>$l['location_id']??null,'quantity'=>$qty,'discrepancy_note'=>$l['discrepancy_note']??null,'created_at'=>now(),'updated_at'=>now()]);DB::table('procurement_purchase_order_lines')->where('id',$line->id)->update(['received_quantity'=>(float)$line->received_quantity+$qty,'updated_at'=>now()]);if($line->stock_item_id)$this->changeBalance($org->id,$line->stock_item_id,(int)$l['location_id'],$qty,'receipt',null,$po->reference,$request->user()->id);}$pending=DB::table('procurement_purchase_order_lines')->where('purchase_order_id',$po->id)->whereRaw('received_quantity < quantity')->exists();DB::table('procurement_purchase_orders')->where('id',$po->id)->update(['status'=>$pending?'part_received':'received','updated_at'=>now()]);});
        AdminAudit::record('procurement.goods_received','procurement_purchase_orders',$po->id,null,['receipt_lines'=>count($d['lines'])],$org->id);return back()->with('success','Goods receipt saved; stock balances updated for inventory lines.');
    }

    public function itemStore(Request $request){$this->enabled();$this->requirePermission($request,'procurement.inventory.manage');$org=$this->organization($request);$d=$request->validate(['sku'=>['required','alpha_dash','max:60',Rule::unique('procurement_stock_items')->where('organization_id',$org->id)],'name'=>['required','string','max:180'],'category'=>['nullable','string','max:100'],'unit'=>['required','string','max:30'],'reorder_level'=>['required','numeric','min:0','max:1000000000']]);DB::table('procurement_stock_items')->insert($d+['organization_id'=>$org->id,'is_active'=>true,'created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);return back()->with('success','Stock item created.');}
    public function locationStore(Request $request){$this->enabled();$this->requirePermission($request,'procurement.inventory.manage');$org=$this->organization($request);$d=$request->validate(['code'=>['required','alpha_dash','max:40',Rule::unique('procurement_stock_locations')->where('organization_id',$org->id)],'name'=>['required','string','max:140'],'description'=>['nullable','string','max:250']]);DB::table('procurement_stock_locations')->insert($d+['organization_id'=>$org->id,'is_active'=>true,'created_at'=>now(),'updated_at'=>now()]);return back()->with('success','Stock location created.');}

    public function movementStore(Request $request)
    {
        $this->enabled();$this->requirePermission($request,'procurement.inventory.manage');$org=$this->organization($request);$d=$request->validate(['stock_item_id'=>['required','integer'],'movement_type'=>['required',Rule::in(['adjustment','transfer'])],'from_location_id'=>['nullable','integer'],'to_location_id'=>['nullable','integer'],'quantity'=>['required','numeric','gt:0','max:100000000'],'reference'=>['nullable','string','max:100'],'notes'=>['nullable','string','max:3000']]);abort_unless(DB::table('procurement_stock_items')->where('organization_id',$org->id)->where('id',$d['stock_item_id'])->exists(),422);$from=$d['from_location_id']??null;$to=$d['to_location_id']??null;
        DB::transaction(function()use($d,$org,$request,$from,$to){if($d['movement_type']==='transfer'){abort_unless($from&&$to&&$from!==$to,422,'Select different source and destination locations.');$this->validLocation($org->id,$from);$this->validLocation($org->id,$to);$this->changeBalance($org->id,$d['stock_item_id'],$from,-(float)$d['quantity'],'transfer',$to,$d['reference']??null,$request->user()->id,$d['notes']??null);$this->changeBalance($org->id,$d['stock_item_id'],$to,(float)$d['quantity'],'transfer',$from,$d['reference']??null,$request->user()->id,$d['notes']??null);}else{abort_unless(($from xor $to),422,'Choose exactly one location for an adjustment.');$location=$from?:$to;$this->validLocation($org->id,$location);$delta=$to?(float)$d['quantity']:-(float)$d['quantity'];$this->changeBalance($org->id,$d['stock_item_id'],$location,$delta,'adjustment',null,$d['reference']??null,$request->user()->id,$d['notes']??null);}});
        return back()->with('success','Stock movement recorded.');
    }
    private function validLocation(int $orgId,int $location):void{abort_unless(DB::table('procurement_stock_locations')->where('organization_id',$orgId)->where('id',$location)->where('is_active',true)->exists(),422,'Choose a valid active stock location.');}
    private function changeBalance(int $orgId,int $item,int $location,float $delta,string $type,?int $other,?string $reference,?int $user,?string $notes=null):void
    {
        $balance=DB::table('procurement_stock_balances')->where('organization_id',$orgId)->where('stock_item_id',$item)->where('location_id',$location)->lockForUpdate()->first();$current=(float)($balance->quantity??0);abort_if($current+$delta < -0.00001,422,'There is not enough stock at the selected location.');if($balance)DB::table('procurement_stock_balances')->where('id',$balance->id)->update(['quantity'=>$current+$delta,'updated_at'=>now()]);else DB::table('procurement_stock_balances')->insert(['organization_id'=>$orgId,'stock_item_id'=>$item,'location_id'=>$location,'quantity'=>$delta,'created_at'=>now(),'updated_at'=>now()]);DB::table('procurement_stock_movements')->insert(['organization_id'=>$orgId,'stock_item_id'=>$item,'from_location_id'=>$delta<0?$location:$other,'to_location_id'=>$delta>0?$location:$other,'movement_type'=>$type,'quantity'=>abs($delta),'reference'=>$reference,'notes'=>$notes,'created_by'=>$user,'created_at'=>now(),'updated_at'=>now()]);
    }

    public function assetCategoryStore(Request $request)
    {
        $this->enabled(); $this->requirePermission($request, 'procurement.assets.manage'); $org = $this->organization($request);
        $d = $request->validate(['name' => ['required', 'string', 'max:100']]);
        $name = trim($d['name']);
        $existing = DB::table('procurement_asset_categories')->where('organization_id', $org->id)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();
        if ($existing && $existing->is_active) {
            throw ValidationException::withMessages(['name' => 'That asset category already exists.']);
        }
        $id = $existing
            ? tap($existing->id, fn ($id) => DB::table('procurement_asset_categories')->where('id', $id)->update(['is_active' => true, 'updated_at' => now()]))
            : DB::table('procurement_asset_categories')->insertGetId(['organization_id' => $org->id, 'name' => $name, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        AdminAudit::record('procurement.asset_category.saved', 'procurement_asset_categories', $id, null, ['name' => $name, 'restored' => (bool) $existing], $org->id);
        return back()->with('success', $existing ? 'Asset category restored.' : 'Asset category added.');
    }

    public function assignmentStore(Request $request)
    {
        $this->enabled(); $this->requirePermission($request, 'procurement.assets.manage'); $org = $this->organization($request);
        $d = $request->validate(['asset_id' => ['required', 'integer'], 'assigned_to' => ['required', 'integer'], 'location' => ['nullable', 'string', 'max:160'], 'status' => ['required', Rule::in(['available', 'assigned', 'in_maintenance', 'retired'])], 'notes' => ['nullable', 'string', 'max:3000']]);
        $asset = DB::table('procurement_assets')->where('organization_id', $org->id)->where('id', $d['asset_id'])->first() ?: abort(404);
        abort_if($asset->status === 'disposed', 422);
        abort_unless($org->users()->where('users.id', $d['assigned_to'])->exists(), 422);
        $previousAssignee = $asset->assigned_to !== null ? (int) $asset->assigned_to : null;
        $handover = (int) $d['assigned_to'] !== (int) $previousAssignee;
        $update = ['assigned_to' => $d['assigned_to'], 'status' => $d['status'], 'updated_at' => now()]
            + $this->custodyColumns((int) $d['assigned_to'], $previousAssignee);
        if (! empty($d['location'])) {
            $update['location'] = $d['location'];
        }
        if (! empty($d['notes'])) {
            $update['notes'] = $d['notes'];
        }
        DB::table('procurement_assets')->where('id', $asset->id)->update($update);
        AdminAudit::record('procurement.asset.assigned', 'procurement_assets', $asset->id, ['assigned_to' => $asset->assigned_to, 'status' => $asset->status], ['assigned_to' => $d['assigned_to'], 'status' => $d['status']], $org->id);
        if ($handover) {
            $this->notifyCustodyHandover($org, (int) $asset->id, $request->user()->id);
        }

        return back()->with('success', 'Asset assigned. The assignee has been emailed the asset details and must accept the custody in the ERP.');
    }

    /**
     * Assignees confirm receipt from a personal handover page. This page needs no
     * procurement permission: being the current assignee in the organization is
     * the whole authorization model, because the email asks the person who holds
     * the asset to confirm it.
     */
    public function custodyIndex(Request $request): View
    {
        $this->enabled();
        $org = $this->organization($request);
        $assets = DB::table('procurement_assets')->where('organization_id', $org->id)->where('assigned_to', $request->user()->id)
            ->orderByRaw('custody_accepted_at is not null')->orderBy('asset_tag')->get();
        $pending = $assets->whereNull('custody_accepted_at')->count();

        return view('procurement.custody', compact('org', 'assets', 'pending'));
    }

    public function custodyAccept(Request $request, int $asset)
    {
        $this->enabled();
        $org = $this->organization($request);
        $user = $request->user();
        $d = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $a = DB::table('procurement_assets')->where('organization_id', $org->id)->where('id', $asset)->first() ?: abort(404);
        abort_unless((int) $a->assigned_to === (int) $user->id, 403, 'Only the assignee can accept this asset.');
        abort_if($a->status === 'disposed', 422);
        if ($a->custody_accepted_at === null) {
            DB::table('procurement_assets')->where('id', $a->id)->update([
                'custody_assigned_at' => $a->custody_assigned_at ?? now(),
                'custody_accepted_at' => now(),
                'custody_acceptance_note' => $d['note'] ?? null,
                'updated_at' => now(),
            ]);
            AdminAudit::record('procurement.asset.custody_accepted', 'procurement_assets', $a->id, ['custody_accepted_at' => null], ['accepted_by' => $user->id], $org->id);
        }

        return back()->with('success', 'Custody accepted.');
    }

    public function assetStore(Request $request)
    {
        $this->enabled();
        $this->requirePermission($request, 'procurement.assets.manage');
        $org = $this->organization($request);
        $d = $request->validate(['name' => ['required', 'string', 'max:180'], 'category' => ['nullable', 'string', 'max:100'], 'serial_number' => ['nullable', 'string', 'max:120'], 'acquired_on' => ['nullable', 'date'], 'purchase_cost' => ['nullable', 'numeric', 'min:0', 'max:100000000000'], 'currency' => ['required', 'regex:/^[A-Z]{3}$/'], 'location' => ['nullable', 'string', 'max:160'], 'assigned_to' => ['nullable', 'integer'], 'notes' => ['nullable', 'string', 'max:3000']]);
        if (! empty($d['assigned_to'])) {
            abort_unless($org->users()->where('users.id', $d['assigned_to'])->exists(), 422);
        }
        $d['category'] = $this->assetCategoryName($org, $d['category'] ?? null);
        $id = DB::transaction(fn () => DB::table('procurement_assets')->insertGetId($d + [
            'organization_id' => $org->id, 'asset_tag' => app(NumberSequence::class)->next('asset'),
            'status' => empty($d['assigned_to']) ? 'available' : 'assigned',
            'custody_assigned_at' => empty($d['assigned_to']) ? null : now(),
            'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
        ]));
        AdminAudit::record('procurement.asset.registered', 'procurement_assets', $id, null, ['name' => $d['name']], $org->id);
        $this->notifyCustodyHandover($org, $id, $request->user()->id);

        return back()->with('success', 'Asset registered.');
    }

    public function assetUpdate(Request $request, int $asset)
    {
        $this->enabled();
        $this->requirePermission($request, 'procurement.assets.manage');
        $org = $this->organization($request);
        $a = DB::table('procurement_assets')->where('organization_id', $org->id)->where('id', $asset)->first() ?: abort(404);
        abort_if($a->status === 'disposed', 422);
        $d = $request->validate(['assigned_to' => ['nullable', 'integer'], 'location' => ['nullable', 'string', 'max:160'], 'status' => ['required', Rule::in(['available', 'assigned', 'in_maintenance', 'retired'])], 'notes' => ['nullable', 'string', 'max:3000']]);
        if ($d['assigned_to'] ?? null) {
            abort_unless($org->users()->where('users.id', $d['assigned_to'])->exists(), 422);
        }
        DB::table('procurement_assets')->where('id', $asset)->update($d + $this->custodyColumns(
            $d['assigned_to'] ? (int) $d['assigned_to'] : null,
            $a->assigned_to !== null ? (int) $a->assigned_to : null,
        ) + ['updated_at' => now()]);
        AdminAudit::record('procurement.asset.custody_updated', 'procurement_assets', $asset, null, $d, $org->id);
        if (($d['assigned_to'] ?? null) && (int) $d['assigned_to'] !== (int) $a->assigned_to) {
            $this->notifyCustodyHandover($org, (int) $a->id, $request->user()->id);
        }

        return back()->with('success', 'Asset custody and status updated.');
    }
    public function maintenanceStore(Request $request,int $asset){$this->enabled();$this->requirePermission($request,'procurement.assets.manage');$org=$this->organization($request);$a=DB::table('procurement_assets')->where('organization_id',$org->id)->where('id',$asset)->first()?:abort(404);abort_if($a->status==='disposed',422);$d=$request->validate(['description'=>['required','string','max:240'],'scheduled_on'=>['nullable','date'],'cost'=>['nullable','numeric','min:0','max:100000000000'],'notes'=>['nullable','string','max:3000']]);DB::transaction(function()use($d,$a,$request){DB::table('procurement_asset_maintenance')->insert($d+['asset_id'=>$a->id,'status'=>'scheduled','created_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);DB::table('procurement_assets')->where('id',$a->id)->update(['status'=>'in_maintenance','updated_at'=>now()]);});return back()->with('success','Maintenance scheduled.');}
    public function maintenanceComplete(Request $request,int $maintenance){$this->enabled();$this->requirePermission($request,'procurement.assets.manage');$org=$this->organization($request);$m=DB::table('procurement_asset_maintenance as m')->join('procurement_assets as a','a.id','=','m.asset_id')->where('a.organization_id',$org->id)->where('m.id',$maintenance)->select('m.*','a.id as asset_id','a.assigned_to')->first()?:abort(404);abort_unless($m->status==='scheduled',422);DB::transaction(function()use($m){DB::table('procurement_asset_maintenance')->where('id',$m->id)->update(['status'=>'completed','completed_on'=>today(),'updated_at'=>now()]);DB::table('procurement_assets')->where('id',$m->asset_id)->update(['status'=>$m->assigned_to?'assigned':'available','updated_at'=>now()]);});return back()->with('success','Maintenance marked complete.');}
    public function disposalStore(Request $request,int $asset){$this->enabled();$this->requirePermission($request,'procurement.assets.manage');$org=$this->organization($request);$a=DB::table('procurement_assets')->where('organization_id',$org->id)->where('id',$asset)->first()?:abort(404);abort_if($a->status==='disposed',422);$d=$request->validate(['reason'=>['required','string','max:3000']]);DB::table('procurement_asset_disposals')->insert(['asset_id'=>$a->id,'requested_by'=>$request->user()->id,'status'=>'pending_approval','reason'=>$d['reason'],'created_at'=>now(),'updated_at'=>now()]);return back()->with('success','Disposal request sent for approval.');}
    public function disposalDecision(Request $request,int $disposal){$this->enabled();$this->requirePermission($request,'procurement.disposals.approve');$org=$this->organization($request);$d=$request->validate(['decision'=>['required',Rule::in(['approved','rejected'])],'decision_note'=>['nullable','string','max:2000']]);$record=DB::table('procurement_asset_disposals as d')->join('procurement_assets as a','a.id','=','d.asset_id')->where('a.organization_id',$org->id)->where('d.id',$disposal)->select('d.*','a.id as asset_id')->first()?:abort(404);abort_unless($record->status==='pending_approval',422);abort_if((int)$record->requested_by===(int)$request->user()->id,403,'The requester cannot approve their own disposal.');DB::transaction(function()use($record,$d,$request){DB::table('procurement_asset_disposals')->where('id',$record->id)->update(['status'=>$d['decision'],'decision_note'=>$d['decision_note']??null,'decided_by'=>$request->user()->id,'decided_at'=>now(),'updated_at'=>now()]);if($d['decision']==='approved')DB::table('procurement_assets')->where('id',$record->asset_id)->update(['status'=>'disposed','assigned_to'=>null,'custody_assigned_at'=>null,'custody_accepted_at'=>null,'custody_acceptance_note'=>null,'updated_at'=>now()]);});AdminAudit::record('procurement.disposal.'.$d['decision'],'procurement_asset_disposals',$record->id,['status'=>'pending_approval'],['status'=>$d['decision']],$org->id);return back()->with('success','Disposal decision recorded.');}
}
