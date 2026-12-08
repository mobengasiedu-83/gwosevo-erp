@can('procurement.assets.manage')
<section class="card" id="assign-asset">
    <div class="section-heading"><div><h2>Assign asset</h2><p class="muted">Hand an existing asset to an employee. The assignee is emailed the full asset details and must accept the custody in the ERP before the handover counts as confirmed. Leave location or notes blank to keep their current values.</p></div><a class="button button-small" href="{{ route('procurement.workspace', ['section' => 'asset-register']) }}">Register an asset</a></div>
    @if($assignableAssets->isEmpty())
        <p class="muted">No assignable assets yet. Register the asset under Asset Register first, then assign it here.</p>
    @else
        <form method="post" action="{{ route('procurement.assignments.store') }}" class="stack-form">
            @csrf
            <label>Asset<select name="asset_id" required>@foreach($assignableAssets as $asset)<option value="{{ $asset->id }}" @selected((string) old('asset_id') === (string) $asset->id)>{{ $asset->asset_tag }} — {{ $asset->name }}{{ $asset->assignee_name ? ' (with '.$asset->assignee_name.')' : ' (unassigned)' }}</option>@endforeach</select></label>
            <div class="form-grid">
                <label>Assign to employee<select name="assigned_to" required><option value="">Choose employee</option>@foreach($members as $member)<option value="{{ $member->id }}" @selected((string) old('assigned_to') === (string) $member->id)>{{ $member->name }}</option>@endforeach</select></label>
                <label>Location<input name="location" maxlength="160" value="{{ old('location') }}" placeholder="Keep current location"></label>
                <label>Status<select name="status">@foreach(['assigned', 'available', 'in_maintenance', 'retired'] as $status)<option value="{{ $status }}" @selected(old('status', 'assigned') === $status)>{{ ucfirst(str_replace('_', ' ', $status)) }}</option>@endforeach</select></label>
            </div>
            <label>Handover notes<textarea name="notes" rows="2" placeholder="Kept if left blank"></textarea></label>
            <button class="button button-primary">Assign asset</button>
        </form>
    @endif
</section>
@else
<section class="card"><p class="muted">Assignments are read-only for your role. Assigning an asset or changing custody needs the asset management permission.</p></section>
@endcan
