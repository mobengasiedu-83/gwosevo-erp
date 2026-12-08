@extends('layouts.app')

@section('content')
<div class="page-heading">
    <div>
        <p class="eyebrow">Procurement &amp; Assets / Top-level Module 8</p>
        <h1>My asset custody</h1>
        <p class="muted">Assets {{ $org->name }} has placed in your custody. Each handover stays pending until you accept the asset here.</p>
    </div>
    <div class="inline-actions">
        @can('procurement.assets.manage')
            <a class="button secondary" href="{{ route('procurement.workspace', ['section' => 'assignments']) }}">Asset custody register</a>
        @endcan
        <a class="button" href="{{ route('workspace.notifications.index') }}">Notifications</a>
    </div>
</div>

<section class="card">
    <div class="section-heading">
        <div>
            <h2>Handovers</h2>
            <p class="muted">{{ $pending }} asset(s) awaiting your acceptance · {{ $assets->count() }} in total.</p>
        </div>
    </div>
    @forelse($assets as $asset)
        <article class="card">
            <div class="section-heading">
                <div>
                    <h3>{{ $asset->asset_tag }} — {{ $asset->name }}</h3>
                    <p class="muted">{{ $asset->category ?: 'Uncategorised' }} · {{ $asset->location ?: 'No location recorded' }}</p>
                </div>
                @if($asset->custody_accepted_at)
                    <span class="status-badge good">Accepted {{ \Illuminate\Support\Carbon::parse($asset->custody_accepted_at)->format('M j, Y') }}</span>
                @else
                    <span class="status-badge warn">Awaiting your acceptance</span>
                @endif
            </div>
            <div class="form-grid">
                <p><span class="muted">Status</span><br>{{ str_replace('_', ' ', ucfirst($asset->status)) }}</p>
                <p><span class="muted">Serial number</span><br>{{ $asset->serial_number ?: '—' }}</p>
                <p><span class="muted">Acquired on</span><br>{{ $asset->acquired_on ?: '—' }}</p>
                <p><span class="muted">Purchase cost</span><br>{{ $asset->purchase_cost !== null ? $asset->currency.' '.number_format((float) $asset->purchase_cost, 2) : '—' }}</p>
                <p><span class="muted">Custody assigned</span><br>{{ $asset->custody_assigned_at ? \Illuminate\Support\Carbon::parse($asset->custody_assigned_at)->format('M j, Y H:i') : '—' }}</p>
                <p><span class="muted">Asset notes</span><br>{{ $asset->notes ?: '—' }}</p>
            </div>
            @if($asset->custody_acceptance_note)
                <p class="muted">Your acceptance note: {{ $asset->custody_acceptance_note }}</p>
            @endif
            @unless($asset->custody_accepted_at)
                @if($asset->status === 'disposed')
                    <p class="muted">This asset has been disposed, so there is nothing left to accept.</p>
                @else
                    <form method="post" action="{{ route('procurement.custody.accept', $asset->id) }}" class="stack-form">
                        @csrf
                        <label>Condition note (optional)<textarea name="note" rows="2" maxlength="500" placeholder="Condition on receipt, for example a scratch on the lid."></textarea></label>
                        <button class="button button-primary">Accept custody</button>
                    </form>
                @endif
            @endunless
        </article>
    @empty
        <div class="empty-state">
            <h3>Nothing in your custody</h3>
            <p>No asset is currently assigned to you. When an asset administrator assigns one, you will receive an email with its details.</p>
        </div>
    @endforelse
</section>
@endsection
