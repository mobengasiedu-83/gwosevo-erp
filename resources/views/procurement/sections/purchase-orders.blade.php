@can('procurement.orders.manage')
<section class="card">
    <div class="section-heading"><div><h2>Issue purchase order</h2><p class="muted">Only approved requisitions can become purchase orders. Stocked lines update inventory when received.</p></div></div>
    <form method="post" action="{{ route('procurement.orders.store') }}" class="stack-form">
        @csrf
        <div class="form-grid">
            <label>Approved request<select name="request_id" required><option value="">Choose request</option>@foreach($approvedRequests as $pr)<option value="{{ $pr->id }}">{{ $pr->reference }} — {{ $pr->title }} ({{ $pr->currency }} {{ number_format($pr->estimated_total,2) }})</option>@endforeach</select></label>
            <label>Supplier<select name="supplier_id" required><option value="">Choose supplier</option>@foreach($supplierOptions as $supplier)<option value="{{ $supplier->id }}">{{ $supplier->code }} — {{ $supplier->name }}</option>@endforeach</select></label>
            <label>Currency<input name="currency" value="GHS" maxlength="3" required></label>
            <label>Order date<input type="date" name="ordered_on" value="{{ today()->toDateString() }}" required></label>
            <label>Expected date<input type="date" name="expected_on"></label>
        </div>
        <h3>Order lines</h3>
        <div id="order-lines">
            <div class="form-grid order-line">
                <label>Description<input name="lines[0][description]" required maxlength="240"></label>
                <label>Stock item (optional)<select name="lines[0][stock_item_id]"><option value="">Non-stock purchase</option>@foreach($stockItems as $item)<option value="{{ $item->id }}">{{ $item->sku }} — {{ $item->name }}</option>@endforeach</select></label>
                <label>Quantity<input type="number" name="lines[0][quantity]" min="0.01" step="0.01" value="1" required></label>
                <label>Unit price<input type="number" name="lines[0][unit_price]" min="0" step="0.01" required></label>
            </div>
        </div>
        <button class="button" type="button" data-add-order-line>Add another line</button>
        <button class="button button-primary">Issue purchase order</button>
    </form>
</section>
<script>
document.querySelector('[data-add-order-line]')?.addEventListener('click', () => {
    const container = document.getElementById('order-lines');
    const index = container.querySelectorAll('.order-line').length;
    const row = container.querySelector('.order-line').cloneNode(true);
    row.querySelectorAll('[name]').forEach((field) => {
        field.name = field.name.replace('lines[0]', `lines[${index}]`);
        if (field.tagName === 'SELECT') field.selectedIndex = 0;
        else field.value = field.name.endsWith('[quantity]') ? '1' : '';
    });
    container.appendChild(row);
});
</script>
@else
<section class="card"><p class="muted">Purchase orders are read-only for your role. Issuing an order needs the purchase order permission.</p></section>
@endcan
