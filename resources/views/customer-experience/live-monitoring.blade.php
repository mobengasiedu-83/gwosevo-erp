<x-layouts.app>
<div class="page-heading"><div><p class="eyebrow">Customer Experience / Live Monitoring</p><h1>Live Monitoring</h1><p class="muted">Last reported agent state from signed PBX activity events.</p></div><a class="button" href="{{ route('contact-centre.index') }}">Contact Centre</a></div>
<section class="stats-grid mb-5"><article class="card"><span class="muted">Mapped extensions</span><strong>{{ $extensions->total() }}</strong></article><article class="card"><span class="muted">Available</span><strong>{{ (int) ($availability['available'] ?? 0) }}</strong></article><article class="card"><span class="muted">Busy</span><strong>{{ (int) ($availability['busy'] ?? 0) }}</strong></article><article class="card"><span class="muted">PBX activity last received</span><strong class="text-base">{{ $lastActivity?->diffForHumans() ?: 'Waiting for activity' }}</strong></article></section>
<section class="card mb-5">
    <h2>Agent activity</h2>
    @if($extensions->isNotEmpty() && $lastActivity === null)
        <p class="muted mb-3">Live Monitoring updates when the PBX activity relay sends a signed event for a mapped extension. Completed calls can arrive independently through call history sync.</p>
    @endif
    <div class="table-wrap">
        <table>
            <thead><tr><th>Agent</th><th>Extension</th><th>Queue</th><th>Last reported availability</th><th>Last activity</th><th>PBX connection</th></tr></thead>
            <tbody>
                @forelse($extensions as $extension)
                    <tr>
                        <td>{{ $extension->user?->name ?: 'Unmapped' }}</td>
                        <td>{{ $extension->extension }}</td>
                        <td>{{ $extension->queue ?: '—' }}</td>
                        <td>{{ ucfirst($extension->availability ?: 'unknown') }}</td>
                        <td>{{ $extension->activity_at?->diffForHumans() ?: 'Waiting for activity' }}</td>
                        <td>
                            {{ $extension->connection?->name }} · #{{ $extension->connection_id }}
                            @if(!$extension->connection?->is_active)
                                <small class="block">Signed events disabled</small>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6">No extensions have been mapped to PBX agents.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div><div class="mt-4">{{ $extensions->links() }}</div>
</section>
<section class="card"><h2>Recent calls</h2><div class="table-wrap"><table><thead><tr><th>Started</th><th>Direction / number</th><th>Queue / agent</th><th>Customer</th><th>Status</th></tr></thead><tbody>@forelse($calls as $call)<tr><td>{{ $call->started_at?->format('d M Y H:i:s') }}</td><td>{{ ucfirst($call->direction) }} · {{ $call->direction==='inbound'?$call->from_number:$call->to_number }}</td><td>{{ $call->queue ?: '—' }} · {{ $call->agent?->name ?: '—' }}</td><td>{{ $call->contact?->first_name ? trim($call->contact->first_name.' '.$call->contact->last_name) : ($call->account?->name ?: 'Unmatched') }}</td><td>{{ ucfirst($call->status) }}</td></tr>@empty<tr><td colspan="5">No calls have been received or logged.</td></tr>@endforelse</tbody></table></div><div class="mt-4">{{ $calls->links() }}</div></section>
<p class="muted mt-4">This screen refreshes every 30 seconds. Check Last activity to see when each extension last reported its state.</p>
<script>window.setTimeout(() => window.location.reload(), 30000);</script>
</x-layouts.app>
