@can('procurement.assets.manage')
<div class="content-grid">
    <section class="card">
        <div class="section-heading"><div><h2>Register asset</h2><p class="muted">Record acquisition details and optional employee custody. The asset tag is generated automatically.</p></div></div>
        <form method="post" action="{{ route('procurement.assets.store') }}" class="stack-form">
            @csrf
            <div class="form-grid">
                <label>Asset name<input name="name" required maxlength="180"></label>
                <label>Category<select name="category"><option value="">Not specified</option>@foreach($assetCategories as $category)<option value="{{ $category->name }}" @selected(old('category') === $category->name)>{{ $category->name }}</option>@endforeach</select>@if($assetCategories->isEmpty())<span class="muted">Add a category in the Asset categories panel first.</span>@endif</label>
                <label>Serial number<input name="serial_number" maxlength="120"></label>
                <label>Acquired on<input name="acquired_on" type="date"></label>
                <label>Purchase cost<input name="purchase_cost" type="number" min="0" step="0.01"></label>
                <label>Currency<input name="currency" value="GHS" maxlength="3" required></label>
                <label>Location<input name="location" maxlength="160"></label>
                <label>Assign to employee<select name="assigned_to"><option value="">Unassigned</option>@foreach($members as $member)<option value="{{ $member->id }}">{{ $member->name }}</option>@endforeach</select></label>
            </div>
            <label>Notes<textarea name="notes" rows="2"></textarea></label>
            <button class="button button-primary">Register asset</button>
        </form>
    </section>
    <section class="card">
        <div class="section-heading"><div><h2>Asset categories</h2><p class="muted">Categories feed the register form dropdown, so the register stays consistently classified.</p></div></div>
        <form method="post" action="{{ route('procurement.asset-categories.store') }}" class="stack-form">
            @csrf
            <label>Category name<input name="name" required maxlength="100" placeholder="e.g. IT equipment"></label>
            <button class="button">Add category</button>
        </form>
        <div class="table-wrap"><table><thead><tr><th>Category</th><th>Assets</th></tr></thead><tbody>@forelse($assetCategories as $category)<tr><td>{{ $category->name }}</td><td>{{ $category->assets_count }}</td></tr>@empty<tr><td colspan="2" class="empty-state">No categories yet. Add the first one above.</td></tr>@endforelse</tbody></table></div>
    </section>
</div>
@else
<section class="card"><p class="muted">The asset register is read-only for your role. Registering assets, categories or custody changes needs the asset management permission.</p></section>
@endcan
