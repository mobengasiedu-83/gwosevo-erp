@php($accounts = $provider['accounts'])
<article class="insight-provider mt-5 rounded-xl border border-slate-200 p-4" data-reveal id="provider-{{ $provider['key'] }}">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h3 class="text-lg font-semibold">{{ $provider['name'] }}</h3>
            <p class="mt-1 text-sm text-slate-600">{{ $provider['retrieves'] }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ $provider['identifier'] }} · {{ $provider['priority'] }} priority · <a class="underline" href="{{ $provider['docs'] }}" target="_blank" rel="noopener noreferrer">Provider API documentation</a></p>
        </div>
        <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">{{ count($accounts) }} connection(s)</span>
    </div>

    @if($accounts === [])
    <p class="mt-3 text-sm text-slate-500">No {{ $provider['name'] }} connection is registered for this organization.</p>
    @else
    @if($provider['totals'] !== [])
    <div class="analytics-kpi-grid mt-4">
        @foreach($provider['totals'] as $total)
        @php($totalValue = $total['value'] ?? null)
        <article class="analytics-kpi">
            <span>{{ $total['label'] }}</span>
            <strong @if($totalValue !== null) data-countup="{{ $totalValue }}" data-countup-decimals="{{ floor($totalValue) === $totalValue ? 0 : 2 }}" @endif>{{ $total['display'] }}</strong>
            <p class="analytics-kpi-compare">{{ $total['accounts'] }} accounts combined</p>
        </article>
        @endforeach
    </div>
    @elseif($provider['reporting'] === 0)
    <p class="notice">No figures are stored yet. @if($canRefresh)Use “Refresh figures” above, or <strong>Check access</strong> in Integration &amp; API Management → Connector settings, to request the first read-only snapshot.@else Ask a user with the manage permission for this connector group to run an access check.@endif</p>
    @endif

    @if($provider['headline'] && count($provider['headline']['rows']) > 1)
    <h4 class="mt-5 text-sm font-semibold">{{ $provider['headline']['label'] }} by account</h4>
    <ul class="marketing-bar-list mt-2">
        @foreach($provider['headline']['rows'] as $row)
        <li style="--bar-index: {{ $loop->index }}">
            <div class="marketing-bar-head"><strong>{{ $row['label'] ?: $row['identifier'] }}</strong><small>{{ $row['display'] }}</small></div>
            <div class="marketing-bar-track"><span class="marketing-bar-fill" style="width: {{ $row['share'] }}%"></span></div>
        </li>
        @endforeach
    </ul>
    @endif

    <div class="table-wrap mt-4">
        <table>
            <thead><tr><th>Connection</th><th>Last check</th>@foreach($provider['columns'] as $column)<th>{{ $column }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach($accounts as $account)
                @php($values = collect($account['tiles'])->keyBy('label'))
                <tr>
                    <td>
                        <span class="font-semibold break-all">{{ $account['label'] ?: $account['identifier'] }}</span>
                        <small>{{ $account['label'] ? $account['identifier'] : $provider['identifier'] }}</small>
                        @if($account['reporting'])
                        <small><a href="{{ route('marketing.connectors.show', [$provider['key'], $account['id']]) }}">Open report</a></small>
                        @endif
                    </td>
                    <td>
                        {{ $account['checked_at'] ? $account['checked_at']->format('Y-m-d H:i') : 'Never checked' }}
                        <small>{{ $account['active'] ? 'Enabled' : 'Disabled' }}</small>
                    </td>
                    @foreach($provider['columns'] as $column)
                    <td>{{ $values->get($column)['display'] ?? '—' }}</td>
                    @endforeach
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @foreach($accounts as $account)
    @if($account['error'])
    <p class="notice error">{{ $account['label'] ?: $account['identifier'] }}: {{ $account['error'] }}</p>
    @endif
    @endforeach

    <details class="analytics-table">
        <summary>Last check messages</summary>
        <ul>
            @foreach($accounts as $account)
            <li><strong>{{ $account['label'] ?: $account['identifier'] }}</strong>: {{ $account['summary'] ?: 'No message is stored yet.' }}</li>
            @endforeach
        </ul>
    </details>
    @endif
</article>
