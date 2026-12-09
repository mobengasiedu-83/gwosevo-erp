<x-layouts.app>
<div class="page-heading">
    <div>
        <p class="eyebrow">{{ $report['category_name'] ?: 'Connector' }} / Connector reporting</p>
        <h1>{{ $report['provider'] }}</h1>
        <p class="muted">{{ $report['label'] ?: $report['account'] }} · {{ $report['identifier'] }} <strong>{{ $report['account'] }}</strong>@if($report['retrieves']) · {{ $report['retrieves'] }}@endif</p>
    </div>
    <div class="connector-report-actions">
        <a class="button secondary" href="{{ route('marketing.connectors.index') }}">Back to reporting</a>
        @if($canRefresh)
        <form method="POST" action="{{ route('marketing.connectors.refresh', [$report['provider_key'], $report['id']]) }}">@csrf
            <button class="workspace-action workspace-action--primary">Load a new reading</button>
        </form>
        @endif
    </div>
</div>

@if($report['error'])
<p class="notice error">The last request failed: {{ $report['error'] }}</p>
@endif

@if(! $report['active'])
<p class="notice">This connection is disabled, so no scheduled check reads it. Stored readings and history are kept. Enable it in Integration &amp; API Management → Connector settings to resume reporting.</p>
@endif

<section class="analytics-kpi-grid" data-reveal>
    @forelse($report['tiles'] as $tile)
    <article class="analytics-kpi">
        <span>{{ $tile['label'] }}</span>
        <strong>{{ $tile['display'] }}</strong>
        @if($tile['delta'])
        <p class="analytics-kpi-delta {{ $tile['delta']['direction'] === 'up' ? 'is-up' : ($tile['delta']['direction'] === 'down' ? 'is-down' : '') }}">{{ $tile['delta']['percent'] > 0 ? '+' : '' }}{{ number_format($tile['delta']['percent'], 1) }}% vs {{ $tile['delta']['previous'] }}</p>
        @else
        <p class="analytics-kpi-compare">First stored reading of this figure</p>
        @endif
        @if($tile['spark'])
        <svg class="connector-spark" viewBox="0 0 100 26" role="img" aria-label="{{ $tile['label'] }} across {{ $tile['spark']['samples'] }} stored readings, from {{ $tile['spark']['first'] }} to {{ $tile['spark']['last'] }}">
            <polyline class="connector-spark-line" points="{{ $tile['spark']['points'] }}"/>
        </svg>
        @endif
    </article>
    @empty
    <article class="analytics-kpi">
        <span>No figures stored yet</span>
        <strong>—</strong>
        <p class="analytics-kpi-compare">@if($canRefresh)Use “Load a new reading” to request the first read-only snapshot.@else Ask a user with the manage permission for this connector group to load a reading.@endif</p>
    </article>
    @endforelse
</section>

@if($report['summary'])
<p class="notice">{{ $report['summary'] }}</p>
@endif
@if($report['rows'] !== [])
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Stored readings</h2>
            <p>{{ $report['samples'] }} reading(s) kept for this account; the table shows the most recent {{ count($report['rows']) }}. @if($report['latest_at']) Latest reading {{ $report['latest_at']->format('Y-m-d H:i') }}.@endif</p>
        </div>
    </div>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Captured</th>
                    <th>Source</th>
                    @foreach($report['columns'] as $column)<th>{{ $column }}</th>@endforeach
                </tr>
            </thead>
            <tbody>
                @foreach($report['rows'] as $row)
                <tr>
                    <td>{{ $row['captured_at'] ? $row['captured_at']->format('Y-m-d H:i') : '—' }}</td>
                    <td>{{ ['check' => 'Access check', 'dashboard' => 'Insight refresh', 'report' => 'Report refresh'][$row['source']] ?? $row['source'] }}</td>
                    @foreach($report['columns'] as $column)<td>{{ $row['values'][$column] ?? '—' }}</td>@endforeach
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <details class="analytics-table">
        <summary>Last check messages</summary>
        <ul>
            @foreach($report['rows'] as $row)
            <li><strong>{{ $row['captured_at'] ? $row['captured_at']->format('Y-m-d H:i') : 'Unknown time' }}</strong>: {{ $row['summary'] ?: 'No message was stored for this reading.' }}</li>
            @endforeach
        </ul>
    </details>
</section>
@else
<section class="card">
    <div class="empty-state is-wide">
        <h3>No reading is stored for this account</h3>
        <p>@if($canRefresh)Use “Load a new reading” above to call the documented read-only endpoint once. @else Ask a user with the manage permission for this connector group to load the first reading. @endif The integration check in Integration &amp; API Management also stores a reading, and every reading after that is kept so the trend line has data.</p>
    </div>
</section>
@endif

<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Where this report comes from</h2>
            <p>The connector list owns configuration and credentials; this screen only reads the stored account totals.</p>
        </div>
    </div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Item</th><th>Detail</th></tr></thead>
            <tbody>
                <tr><td>Connector</td><td>{{ $report['provider'] }} · {{ $report['category_name'] ?: 'Uncategorised' }}</td></tr>
                <tr><td>{{ $report['identifier'] }}</td><td>{{ $report['account'] }}</td></tr>
                <tr><td>Status</td><td>{{ $report['active'] ? 'Enabled' : 'Disabled' }} · last check {{ $report['last_checked_at'] ? $report['last_checked_at']->format('Y-m-d H:i') : 'never' }}</td></tr>
                <tr><td>Figures read</td><td>{{ $report['retrieves'] ?: 'Account-level totals for this connection.' }}</td></tr>
                @if($report['docs'])
                <tr><td>Provider API</td><td><a href="{{ $report['docs'] }}" target="_blank" rel="noopener noreferrer">Documented read-only endpoint</a></td></tr>
                @endif
                <tr><td>History</td><td>One row per distinct reading. A reading that matches the previous one is not stored twice, so a flat line means the figure genuinely did not move.</td></tr>
            </tbody>
        </table>
    </div>
    @if($canManageSettings)
    <p class="muted">Credentials, the account identifier and the enabled state belong to Integration &amp; API Management → Connector settings. <a href="{{ route('integrations.sections', ['section' => 'connectors']) }}">Open connector settings</a></p>
    @else
    <p class="muted">Credentials and the enabled state belong to Integration &amp; API Management → Connector settings, managed by a user with the manage permission for {{ $report['category_name'] ?: 'this connector group' }}.</p>
    @endif
</section>

</x-layouts.app>
