@can('procurement.inventory.manage')
<div class="content-grid">
    <section class="card">
        <div class="section-heading"><div><h2>Stock items &amp; locations</h2><p class="muted">Create the catalogue and storage locations before receiving stock purchases.</p></div></div>
        <form method="post" action="{{ route('procurement.items.store') }}" class="stack-form">
            @csrf
            <h3>Stock item</h3>
            <div class="form-grid">
                <label>SKU<input name="sku" required maxlength="60"></label>
                <label>Name<input name="name" required maxlength="180"></label>
                <label>Category<input name="category" maxlength="100"></label>
                <label>Unit<input name="unit" value="each" maxlength="30" required></label>
                <label>Reorder level<input type="number" name="reorder_level" min="0" step="0.01" value="0" required></label>
            </div>
            <button class="button">Add stock item</button>
        </form>
        <form method="post" action="{{ route('procurement.locations.store') }}" class="stack-form">
            @csrf
            <h3>Stock location</h3>
            <div class="form-grid">
                <label>Code<input name="code" required maxlength="40"></label>
                <label>Name<input name="name" required maxlength="140"></label>
            </div>
            <label>Description<input name="description" maxlength="250"></label>
            <button class="button">Add location</button>
        </form>
    </section>
    <section class="card">
        <div class="section-heading"><div><h2>Transfer or adjust stock</h2><p class="muted">Movements are recorded with user, reference and reason. Negative balances are rejected.</p></div></div>
        <form method="post" action="{{ route('procurement.movements.store') }}" class="stack-form">
            @csrf
            <label>Stock item<select name="stock_item_id" required><option value="">Choose item</option>@foreach($stockItems as $item)<option value="{{ $item->id }}">{{ $item->sku }} — {{ $item->name }}</option>@endforeach</select></label>
            <div class="form-grid">
                <label>Movement<select name="movement_type"><option value="transfer">Transfer</option><option value="adjustment">Adjustment</option></select></label>
                <label>Quantity<input type="number" name="quantity" min="0.01" step="0.01" required></label>
                <label>From location<select name="from_location_id"><option value="">None</option>@foreach($stockLocations as $location)<option value="{{ $location->id }}">{{ $location->name }}</option>@endforeach</select></label>
                <label>To location<select name="to_location_id"><option value="">None</option>@foreach($stockLocations as $location)<option value="{{ $location->id }}">{{ $location->name }}</option>@endforeach</select></label>
                <label>Reference<input name="reference" maxlength="100"></label>
            </div>
            <label>Reason / notes<textarea name="notes" rows="2"></textarea></label>
            <button class="button button-primary">Record movement</button>
        </form>
    </section>
</div>
@endcan
