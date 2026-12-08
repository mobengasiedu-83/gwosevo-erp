<x-layouts.app>
<div class="page-heading"><div><p class="eyebrow">Customer Experience / Call Records</p><h1>Call Records</h1><p class="muted">Searchable call metadata, customer matches, outcomes and follow-up ownership.</p></div><a class="button" href="{{ route('contact-centre.index') }}">Contact Centre</a></div>
<section class="card mb-5">
    <div class="min-w-0 max-w-full overflow-x-auto p-1">
        <form class="flex w-max items-center gap-2" role="search" aria-label="Filter call records">
            <label for="call-record-search">Search</label>
            <div class="w-52">
                <input id="call-record-search" name="search" value="{{ request('search') }}" placeholder="Number, customer or outcome">
            </div>
            <label for="call-record-queue">Queue</label>
            <div class="w-32">
                <select id="call-record-queue" name="queue">
                    <option value="">All queues</option>
                    @foreach($queues as $queue)
                        <option value="{{ $queue }}" @selected(request('queue') === $queue)>{{ $queue }}</option>
                    @endforeach
                </select>
            </div>
            <label for="call-record-direction">Direction</label>
            <div class="w-36">
                <select id="call-record-direction" name="direction">
                    <option value="">All directions</option>
                    @foreach(['inbound', 'outbound'] as $direction)
                        <option value="{{ $direction }}" @selected(request('direction') === $direction)>{{ ucfirst($direction) }}</option>
                    @endforeach
                </select>
            </div>
            <label for="call-record-status">Outcome</label>
            <div class="w-36">
                <select id="call-record-status" name="status">
                    <option value="">All outcomes</option>
                    @foreach(['answered', 'missed', 'abandoned'] as $status)
                        <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="workspace-action workspace-action--compact">Filter</button>
        </form>
    </div>
</section>
<section class="card"><div class="table-wrap"><table><thead><tr><th>Time</th><th>Direction / number</th><th>Customer</th><th>Queue / agent</th><th>Status / wait / duration</th><th>Outcome / follow-up</th></tr></thead><tbody>@forelse($calls as $call)<tr><td>{{ $call->started_at?->format('d M Y H:i') }}</td><td>{{ ucfirst($call->direction) }}<small class="block">{{ $call->direction==='inbound'?$call->from_number:$call->to_number }}</small></td><td>{{ $call->contact?->first_name ? trim($call->contact->first_name.' '.$call->contact->last_name) : ($call->account?->name ?: 'Unmatched') }}</td><td>{{ $call->queue ?: '—' }}<small class="block">{{ $call->agent?->name ?: '—' }}</small></td><td>{{ ucfirst($call->status) }}<small class="block">Wait {{ $call->wait_seconds }}s · Duration {{ $call->duration_seconds }}s</small></td><td>{{ $call->disposition ?: '—' }}<small class="block">{{ $call->follow_up_at?->format('d M Y H:i') ?: 'No follow-up' }}</small></td></tr>@empty<tr><td colspan="6">No calls match these filters.</td></tr>@endforelse</tbody></table></div><div class="mt-4">{{ $calls->links() }}</div></section>
</x-layouts.app>
