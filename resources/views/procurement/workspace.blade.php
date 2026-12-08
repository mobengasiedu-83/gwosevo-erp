@extends('layouts.app')

@section('content')
<div class="page-heading">
    <div>
        <p class="eyebrow">Procurement &amp; Assets / Top-level Module 8</p>
        <h1>{{ $page['title'] }}</h1>
        <p class="muted">{{ $page['description'] }}</p>
    </div>
    {{-- A section can opt out of the header button by setting 'action' => false. --}}
    @if($page['action'] ?? true)
        <a class="button" href="{{ $page['action']['url'] ?? route('procurement.index') }}">{{ $page['action']['label'] ?? 'Procurement Dashboard' }}</a>
    @endif
</div>

@if($planned)
    <section class="card">
        <h2>Workflow setup required</h2>
        <p class="muted">This item is in the approved navigation, but the functional register marks its validation, approval and finance hand-off rules for business confirmation. No records can be created here yet.</p>
    </section>
@else
    @if(view()->exists($forms = 'procurement.sections.'.$section))
        @include($forms)
    @endif

    @if($section === 'approvals')
        <section class="card">
            <div class="section-heading"><div><h2>Record a decision</h2><p class="muted">Approvers decide on each request below. The requester cannot approve their own request.</p></div><a class="button button-small" href="{{ route('procurement.workspace', ['section' => 'requisitions']) }}">Submit a requisition</a></div>
        </section>
    @endif

    @php($table = in_array($section, ['requisitions', 'approvals'], true) ? 'procurement.tables.requisitions' : 'procurement.tables.'.$section)
    @if(view()->exists($table))
        @include($table)
    @else
        <section class="card">
            <div class="section-heading"><div><h2>{{ $page['table'] ?? 'Records' }}</h2></div></div>
            <div class="table-wrap">
                <table>
                    <thead><tr>@foreach($page['columns'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
                    <tbody>
                        @forelse($page['rows'] as $row)
                            <tr>@foreach($page['columns'] as $field => $label)<td>{{ data_get($row, $field) ?? '—' }}</td>@endforeach</tr>
                        @empty
                            <tr><td class="empty-state" colspan="{{ max(1, count($page['columns'])) }}">No records to show.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if(method_exists($page['rows'], 'links'))
                <div class="mt-4">{{ $page['rows']->links() }}</div>
            @endif
        </section>
    @endif
@endif
@endsection
