@extends('layouts.app')

@section('content')
<div class="page-heading">
    <div>
        <p class="eyebrow">Procurement &amp; Assets / Top-level Module 8</p>
        <h1>Procurement Dashboard</h1>
        <p class="muted">Approval queues, receiving work, stock alerts and disposal decisions for {{ $org->name }}. Supplier, order, stock and asset records are entered in the module submenus.</p>
    </div>
</div>

<div class="stats-grid">
    <div class="card"><span class="muted">Requests awaiting approval</span><strong>{{ $stats['pending_requests'] }}</strong></div>
    <div class="card"><span class="muted">Open purchase orders</span><strong>{{ $stats['open_orders'] }}</strong></div>
    <div class="card"><span class="muted">Stock balances at/below reorder level</span><strong>{{ $stats['low_stock'] }}</strong></div>
    <div class="card"><span class="muted">Assets in register</span><strong>{{ $stats['active_assets'] }}</strong></div>
    <div class="card"><span class="muted">Disposals awaiting approval</span><strong>{{ $stats['pending_disposals'] }}</strong></div>
</div>

<div class="content-grid">
    <section class="card">
        <div class="section-heading"><div><h2>Requisitions awaiting approval</h2><p class="muted">Approvers record decisions in the Requisitions submenu.</p></div><a class="button button-small" href="{{ route('procurement.workspace', ['section' => 'requisitions']) }}">Open requisitions</a></div>
        <div class="table-wrap"><table><thead><tr><th>Reference</th><th>Request</th><th>Requester</th><th>Needed by</th><th>Estimate</th></tr></thead><tbody>@forelse($requests as $pr)<tr><td><strong>{{ $pr->reference }}</strong></td><td>{{ $pr->title }}<br><span class="muted">{{ $pr->department_name ?: 'No department' }}</span></td><td>{{ $pr->requester_name ?: 'Former user' }}</td><td>{{ $pr->needed_by ?: '—' }}</td><td>{{ $pr->currency }} {{ number_format($pr->estimated_total,2) }}</td></tr>@empty<tr><td colspan="5" class="empty-state">No purchase requests are waiting for a decision.</td></tr>@endforelse</tbody></table></div>
        <div class="mt-4">{{ $requests->links() }}</div>
    </section>
    <section class="card">
        <div class="section-heading"><div><h2>Purchase orders awaiting receipt</h2><p class="muted">Receive deliveries against outstanding quantities in Goods Receipt.</p></div><a class="button button-small" href="{{ route('procurement.workspace', ['section' => 'goods-receipt']) }}">Open goods receipt</a></div>
        <div class="table-wrap"><table><thead><tr><th>Order</th><th>Supplier</th><th>Requisition</th><th>Expected</th><th>Total</th></tr></thead><tbody>@forelse($orders as $order)<tr><td><strong>{{ $order->reference }}</strong><br><span class="status-badge">{{ str_replace('_',' ', ucfirst($order->status)) }}</span></td><td>{{ $order->supplier_name }}</td><td>{{ $order->request_reference ?? '—' }}</td><td>{{ $order->expected_on ?: '—' }}</td><td>{{ $order->currency }} {{ number_format($order->total,2) }}</td></tr>@empty<tr><td colspan="5" class="empty-state">No purchase orders are waiting for delivery.</td></tr>@endforelse</tbody></table></div>
        <div class="mt-4">{{ $orders->links() }}</div>
    </section>
</div>


<div class="content-grid">
    <section class="card">
        <div class="section-heading"><div><h2>Stock at or below reorder level</h2><p class="muted">Review thresholds, locations and movements in Inventory.</p></div><a class="button button-small" href="{{ route('procurement.workspace', ['section' => 'inventory']) }}">Open inventory</a></div>
        <div class="table-wrap"><table><thead><tr><th>Item</th><th>Location</th><th>On hand</th><th>Reorder level</th></tr></thead><tbody>@forelse($stock as $balance)<tr><td>{{ $balance->sku }} — {{ $balance->item_name }}</td><td>{{ $balance->location_name }}</td><td>{{ number_format($balance->quantity,2) }} {{ $balance->unit }}</td><td>{{ number_format($balance->reorder_level,2) }}</td></tr>@empty<tr><td colspan="4" class="empty-state">No stock balance is at or below its reorder level.</td></tr>@endforelse</tbody></table></div>
        <div class="mt-4">{{ $stock->links() }}</div>
    </section>
    <section class="card">
        <div class="section-heading"><div><h2>Disposals awaiting approval</h2><p class="muted">Approvers decide independently in Transfers &amp; Disposal.</p></div><a class="button button-small" href="{{ route('procurement.workspace', ['section' => 'transfers-disposal']) }}">Open disposals</a></div>
        <div class="table-wrap"><table><thead><tr><th>Asset</th><th>Reason</th><th>Requested</th></tr></thead><tbody>@forelse($disposals as $disposal)<tr><td>{{ $disposal->asset_tag }} — {{ $disposal->asset_name }}</td><td>{{ $disposal->reason }}</td><td>{{ $disposal->created_at }}</td></tr>@empty<tr><td colspan="3" class="empty-state">No disposal requests are waiting for a decision.</td></tr>@endforelse</tbody></table></div>
        <div class="mt-4">{{ $disposals->links() }}</div>
    </section>
</div>

<section class="card"><h2>Procurement overview</h2><p class="muted">Purchase order spend by currency</p><div class="stats-grid">@forelse($spend as $row)<div class="card"><span class="muted">{{ $row->currency }} committed</span><strong>{{ number_format($row->total,2) }}</strong></div>@empty<p class="muted">No purchase orders have been issued.</p>@endforelse</div></section>

@if(count($links))
<section class="card overview-module-panel">
    <div class="section-heading"><div><h2>Records &amp; setup</h2><p class="muted">Each Procurement &amp; Assets submenu holds its own register and the forms allowed by your role.</p></div></div>
    <div class="overview-module-grid">
        @foreach($links as $link)
        <a class="module-summary" href="{{ route($link['route'], $link['parameters'] ?? []) }}">
            <span class="metric-icon"><x-ui.icon :name="$link['icon']" /></span>
            <span><strong>{{ $link['label'] }}</strong><small>Open {{ $link['label'] }}</small></span>
            <x-ui.icon name="chevron" />
        </a>
        @endforeach
    </div>
</section>
@endif
@endsection
