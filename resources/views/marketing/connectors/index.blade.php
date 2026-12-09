<x-layouts.app>
<div class="page-heading">
    <div>
        <p class="eyebrow">Marketing &amp; Digital Analytics / Module 10</p>
        <h1>Connector reporting</h1>
        <p class="muted">One reporting home for every measurement connector. Each read-only access check stores the figures it returned, so this dashboard can show the latest reading, the change since the previous one, and a trend line without contacting a provider while you read. Google Analytics keeps its own <a href="{{ route('marketing.analytics.index') }}">website and app analytics</a> screen, Search Console keeps <a href="{{ route('marketing.search-performance.index') }}">search performance</a>, and the lead-capture connectors report the leads they delivered into the CRM.</p>
    </div>
    <a class="button secondary" href="{{ route('marketing.insights.index') }}">Grouped connector insights</a>
</div>

<section class="analytics-kpi-grid" data-reveal>
    <article class="analytics-kpi">
        <span>Connections in scope</span>
        <strong data-countup="{{ $totals['connections'] }}">{{ number_format($totals['connections']) }}</strong>
        <p class="analytics-kpi-compare">connector accounts your role may read</p>
    </article>
    <article class="analytics-kpi">
        <span>Reporting figures</span>
        <strong data-countup="{{ $totals['reporting'] }}">{{ number_format($totals['reporting']) }}</strong>
        <p class="analytics-kpi-compare">{{ $totals['connections'] - $totals['reporting'] }} connection(s) have no stored reading yet</p>
    </article>
    <article class="analytics-kpi">
        <span>Stored readings</span>
        <strong data-countup="{{ $totals['snapshots'] }}">{{ number_format($totals['snapshots']) }}</strong>
        <p class="analytics-kpi-compare">every access check becomes one point in a trend</p>
    </article>
    <article class="analytics-kpi">
        <span>Leads captured · last 30 days</span>
        <strong data-countup="{{ $totals['leads'] }}">{{ number_format($totals['leads']) }}</strong>
        <p class="analytics-kpi-compare">from the lead-capture and import connectors below</p>
    </article>
</section>

@if($analytics !== null)
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Analytics &amp; reporting connectors</h2>
            <p>These two connectors keep a full reporting snapshot, so their figures live on their own screens instead of being repeated here.</p>
        </div>
    </div>
    <div class="connector-report-grid">
        <article class="analytics-kpi">
            <span>Google Analytics 4</span>
            <strong>{{ $analytics['ga4']['active'] }}<small class="muted"> / {{ $analytics['ga4']['configured'] }} active</small></strong>
            <p class="analytics-kpi-compare">28-day sessions, active users, key events and channel mix.</p>
            <a class="button secondary" href="{{ route('marketing.analytics.index') }}">Open website &amp; app analytics</a>
        </article>
        <article class="analytics-kpi">
            <span>Google Search Console</span>
            <strong>{{ $analytics['gsc']['active'] }}<small class="muted"> / {{ $analytics['gsc']['configured'] }} active</small></strong>
            <p class="analytics-kpi-compare">Settled clicks, impressions, CTR, average position, top queries and pages.</p>
            <a class="button secondary" href="{{ route('marketing.search-performance.index') }}">Open search performance</a>
        </article>
    </div>
</section>
@endif

@forelse($board['groups'] as $groupKey => $group)
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>{{ $group['name'] }}</h2>
            <p>{{ $group['reporting'] }} of {{ $group['accounts'] }} connection(s) report figures · {{ $group['metrics'] }} distinct metric(s) stored @if($group['checked_at']) · latest check {{ $group['checked_at']->format('Y-m-d H:i') }}@endif</p>
        </div>
        <a class="button secondary" href="{{ route('marketing.insights.category', $groupKey) }}">Compare accounts</a>
    </div>

    @foreach($group['providers'] as $provider)
    @continue($provider['accounts'] === [])
    <div class="connector-provider-block">
        <div class="section-heading">
            <div>
                <h3>{{ $provider['name'] }}</h3>
                <p>{{ $provider['retrieves'] }} · <a href="{{ $provider['docs'] }}" target="_blank" rel="noopener noreferrer">Provider API documentation</a></p>
            </div>
            @if($provider['failing'] > 0)
            <span class="analytics-kpi-delta is-down">{{ $provider['failing'] }} failing check(s)</span>
            @endif
        </div>
        <div class="connector-report-grid">
            @foreach($provider['accounts'] as $account)
            @php($summary = $summaries[$account['id']] ?? null)
            <article class="analytics-kpi connector-report-card">
                <span>{{ $account['label'] ?: $account['identifier'] }}</span>
                <a class="connector-report-link" href="{{ route('marketing.connectors.show', [$provider['key'], $account['id']]) }}">Open report</a>
                @if($summary && $summary['tiles'] !== [])
                <dl class="connector-report-figures">
                    @foreach(array_slice($summary['tiles'], 0, 3) as $tile)
                    <div><dt>{{ $tile['label'] }}</dt><dd>{{ $tile['display'] }}</dd></div>
                    @endforeach
                </dl>
                @else
                <p class="analytics-kpi-compare">No figures stored yet. Run an access check in Integration &amp; API Management, or open the report to load them.</p>
                @endif
                @if($summary && $summary['spark'])
                <svg class="connector-spark" viewBox="0 0 100 26" role="img" aria-label="Trend of {{ $summary['headline'] }} across {{ $summary['spark']['samples'] }} stored readings">
                    <polyline class="connector-spark-line" points="{{ $summary['spark']['points'] }}"/>
                </svg>
                @endif
                <p class="analytics-kpi-compare">
                    @if($summary && $summary['change'])
                    <span class="analytics-kpi-delta {{ $summary['change']['direction'] === 'up' ? 'is-up' : ($summary['change']['direction'] === 'down' ? 'is-down' : '') }}">{{ $summary['change']['percent'] > 0 ? '+' : '' }}{{ number_format($summary['change']['percent'], 1) }}%</span>
                    vs previous reading
                    @elseif($summary && $summary['captured_at'])
                    Reading stored {{ $summary['captured_at']->format('Y-m-d H:i') }}
                    @else
                    Never checked
                    @endif
                    · {{ $account['active'] ? 'Enabled' : 'Disabled' }}
                </p>
            </article>
            @endforeach
        </div>
        @foreach($provider['accounts'] as $account)
        @if($account['error'])
        <p class="notice error">{{ $account['label'] ?: $account['identifier'] }}: {{ $account['error'] }}</p>
        @endif
        @endforeach
    </div>
    @endforeach
</section>
@empty
<section class="card">
    <div class="empty-state is-wide">
        <h3>No measurement connector is visible to your role</h3>
        <p>This dashboard shows the connector groups your role may read. An Administrator grants those with the connector category permissions in Administration → Roles and permissions; the accounts themselves are added in Integration &amp; API Management → Connector settings.</p>
    </div>
</section>
@endforelse
@if($leads !== [])
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Lead capture &amp; CRM import</h2>
            <p>These connectors do not expose an account total. Their report is the volume actually delivered into this organization's CRM, counted from the stored leads by source.</p>
        </div>
    </div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Connector</th><th>Mappings</th><th>Leads · last 30 days</th><th>Leads · all time</th><th>Notes</th></tr></thead>
            <tbody>
                @foreach($leads as $lead)
                <tr>
                    <td><strong>{{ $lead['name'] }}</strong></td>
                    <td>{{ $lead['active'] }} active / {{ $lead['connections'] }} configured</td>
                    @if($lead['lead_permission'])
                    <td>{{ number_format($lead['captured_recent']) }}</td>
                    <td>{{ number_format($lead['captured_total']) }}</td>
                    @else
                    <td colspan="2">Your role cannot read CRM leads</td>
                    @endif
                    <td>{{ $lead['note'] }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="muted">Lead counts come from the CRM lead records these connectors created (source {{ collect($leads)->flatMap(fn ($lead) => $lead['sources'])->unique()->implode(', ') }}). Open the CRM lead screens for the individual records, owners and follow-up state.</p>
</section>
@endif

<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>How the readings are built</h2>
            <p>Same rule everywhere: the ERP reads, stores a small snapshot, and never writes to a provider.</p>
        </div>
    </div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Step</th><th>Where</th><th>What happens</th></tr></thead>
            <tbody>
                <tr><td>Configure</td><td>Integration &amp; API Management → Connector settings</td><td>A manager saves the provider credentials or app settings for an account identifier. Credentials are encrypted and never rendered.</td></tr>
                <tr><td>Read</td><td>Integration check, insight refresh, or a report refresh</td><td>The documented read-only endpoint is called once; only account-level figures are kept.</td></tr>
                <tr><td>Store</td><td>Latest reading on the connection, full history in the reporting store</td><td>Identical consecutive readings are skipped so the trend stays honest.</td></tr>
                <tr><td>Report</td><td>This dashboard and each connection report</td><td>Latest figures, change against the previous reading, trend line and the stored reading history.</td></tr>
            </tbody>
        </table>
    </div>
    <p class="muted">A metric the provider stops returning is omitted rather than shown as zero, so an empty slot can also mean the provider no longer exposes that figure for this account or plan. No credential, invitation link or personal record is ever stored in a reading.</p>
</section>


</x-layouts.app>
