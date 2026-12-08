@can('procurement.requests.create')
<section class="card">
    <div class="section-heading"><div><h2>Raise a purchase request</h2><p class="muted">Describe the business need. A different user with approval permission decides on the request.</p></div></div>
    <form method="post" action="{{ route('procurement.requests.store') }}" class="stack-form">
        @csrf
        <div class="form-grid">
            <label>Request title<input name="title" required maxlength="180"></label>
            <label>Department<select name="department_name"><option value="">Not specified</option>@foreach($departmentOptions as $department)<option value="{{ $department->name }}" @selected(old('department_name') === $department->name)>{{ $department->name }}</option>@endforeach</select>@if($departmentOptions->isEmpty())<span class="muted">No active departments yet — add them under Organization structure.</span>@endif</label>
            <label>Needed by<input type="date" name="needed_by" min="{{ today()->toDateString() }}"></label>
            <label>Currency<input name="currency" value="GHS" maxlength="3" required></label>
            <label>Estimated total<input type="number" name="estimated_total" min="0.01" step="0.01" required></label>
        </div>
        <label>Business need<textarea name="description" rows="3" maxlength="5000"></textarea></label>
        <button class="button button-primary">Submit for approval</button>
    </form>
</section>
@else
<section class="card"><p class="muted">You can review requests, but submitting a new one needs the requisition permission.</p></section>
@endcan
