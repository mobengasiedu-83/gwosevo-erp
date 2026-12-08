<section class="card">
    <div class="section-heading"><div><h2>{{ $page['table'] ?? 'Stock balances' }}</h2><p class="muted">Balances at or below the item reorder level are reviewed from the Procurement Dashboard.</p></div></div>
    <div class="table-wrap">
        <table>
            <thead><tr>@foreach($page['columns'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse($page['rows'] as $row)
                    <tr>@foreach($page['columns'] as $field => $label)<td>{{ data_get($row, $field) ?? '—' }}</td>@endforeach</tr>
                @empty
                    <tr><td class="empty-state" colspan="{{ max(1, count($page['columns'])) }}">No stock on hand yet. Receive a stocked purchase order or record an adjustment.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $page['rows']->links() }}</div>
</section>

<section class="card">
    <div class="section-heading"><div><h2>Recent movements</h2><p class="muted">Receipts, transfers and adjustments by item and location.</p></div></div>
    <div class="table-wrap"><table><thead><tr><th>Time</th><th>Item</th><th>Movement</th><th>Quantity</th><th>Route / reference</th></tr></thead><tbody>@forelse($movements as $movement)<tr><td>{{ $movement->created_at }}</td><td>{{ $movement->sku }} — {{ $movement->item_name }}</td><td>{{ ucfirst($movement->movement_type) }}</td><td>{{ number_format($movement->quantity,2) }}</td><td>{{ $movement->from_name ?: '—' }} → {{ $movement->to_name ?: '—' }}<br>{{ $movement->reference ?: '' }}</td></tr>@empty<tr><td colspan="5" class="empty-state">No inventory movements.</td></tr>@endforelse</tbody></table></div>
    <div class="mt-4">{{ $movements->links() }}</div>
</section>
