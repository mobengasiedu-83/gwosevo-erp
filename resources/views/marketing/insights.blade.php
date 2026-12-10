@php($totals = $board['totals'])
<x-layouts.app>
<div class="page-heading">
    <div>
        <p class="eyebrow">Marketing &amp; Digital Analytics / Module 10</p>
        <h1>Connector insights</h1>
        <p class="muted">Read-only figures for this organization's measurement connectors, grouped by the connector group that owns the permission. Every number comes from the last access check stored with the connection: the ERP only reads account totals from the provider, never writes to it, and never stores a credential in a snapshot. Google Analytics keeps its own <a href="{{ route('marketing.analytics.index') }}">Website &amp; app analytics</a> screen because it stores a full 28-day history.</p>
    </div>
    @if($canRefresh && $totals['accounts'] > 0)
    <form method="POST" action="{{ route('marketing.insights.refresh') }}">@csrf
        @if($category)<input type="hidden" name="category" value="{{ $category }}">@endif
        <button class="workspace-action workspace-action--primary">{{ $category ? 'Refresh '.$categories[$category].' figures' : 'Refresh figures for my groups' }}</button>
    </form>
    @endif
</div>

<nav class="admin-tabs" aria-label="Connector groups">
    <a href="{{ route('marketing.insights.index') }}" @if($category === null) aria-current="page" @endif><x-ui.icon name="grid" /><span>All groups</span></a>
    @foreach($categories as $key => $name)
    <a href="{{ route('marketing.insights.category', $key) }}" @if($category === $key) aria-current="page" @endif><x-ui.icon name="chart" /><span>{{ $name }}</span></a>
    @endforeach
</nav>

@if($categories === [])
<section class="card">
    <div class="empty-state is-wide">
        <h3>No connector group is visible to your role</h3>
        <p>This dashboard shows the connector groups your role may read. An Administrator grants those with the connector category permissions in Administration → Roles and permissions; the matching connections are then added in Integration &amp; API Management → Connector settings.</p>
    </div>
</section>
@else

<section class="analytics-kpi-grid" data-reveal>
    <article class="analytics-kpi">
        <span>Connected accounts</span>
        <strong data-countup="{{ $totals['accounts'] }}">{{ number_format($totals['accounts']) }}</strong>
        <p class="analytics-kpi-compare">across {{ count($board['groups']) }} connector group(s)</p>
    </article>
    <article class="analytics-kpi">
        <span>Accounts reporting figures</span>
        <strong data-countup="{{ $totals['reporting'] }}">{{ number_format($totals['reporting']) }}</strong>
        <p class="analytics-kpi-compare">{{ $totals['accounts'] - $totals['reporting'] }} connection(s) have no stored snapshot yet</p>
    </article>
    <article class="analytics-kpi">
        <span>Metrics tracked</span>
        <strong data-countup="{{ $totals['metrics'] }}">{{ number_format($totals['metrics']) }}</strong>
        <p class="analytics-kpi-compare">distinct figures stored by the access checks</p>
    </article>
    <article class="analytics-kpi">
        <span>Failing checks</span>
        <strong data-countup="{{ $totals['failing'] }}">{{ number_format($totals['failing']) }}</strong>
        <p class="analytics-kpi-compare">{{ $totals['checked_at'] ? 'Latest check '.$totals['checked_at']->format('Y-m-d H:i') : 'No access check stored yet' }}</p>
    </article>
</section>


@foreach($board['groups'] as $groupKey => $group)
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>{{ $group['name'] }}</h2>
            <p>{{ $group['accounts'] }} connection(s) · {{ $group['reporting'] }} reporting figures · {{ $group['metrics'] }} metric(s) tracked</p>
        </div>
        <p class="analytics-kpi-compare">{{ $group['checked_at'] ? 'Latest check '.$group['checked_at']->format('Y-m-d H:i') : 'No access check stored yet' }}</p>
    </div>

    @if($category === null)
    <div class="table-wrap">
        <table>
            <thead><tr><th>Platform</th><th>Connections</th><th>Reporting</th><th>Headline figures</th><th>Failing</th><th>Last check</th><th></th></tr></thead>
            <tbody>
                @foreach($group['providers'] as $provider)
                <tr>
                    <td>
                        <span class="font-semibold">{{ $provider['name'] }}</span>
                        <small>{{ $provider['identifier'] }} · {{ $provider['priority'] }} priority</small>
                    </td>
                    <td>{{ count($provider['accounts']) }}</td>
                    <td>{{ $provider['reporting'] }}</td>
                    <td>
                        @forelse(array_slice($provider['totals'], 0, 2) as $total)
                        <small>{{ $total['label'] }}: <strong>{{ $total['display'] }}</strong></small>
                        @empty
                        <small>{{ $provider['accounts'] === [] ? 'Not connected' : ($provider['reporting'] === 0 ? 'No snapshot stored' : 'One account only') }}</small>
                        @endforelse
                    </td>
                    <td>{{ $provider['failing'] > 0 ? $provider['failing'] : '—' }}</td>
                    <td>{{ $provider['checked_at'] ? $provider['checked_at']->diffForHumans() : 'Never' }}</td>
                    <td><a href="{{ route('marketing.insights.category', $groupKey) }}#provider-{{ $provider['key'] }}">Details</a></td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @else
    @if($group['accounts'] === 0)
    <div class="empty-state">
        <h3>No {{ $group['name'] }} connection yet</h3>
        <p>Register a connection in Integration &amp; API Management → Connector settings → {{ $group['name'] }}, then run <strong>Check access</strong> so this board has figures to show.</p>
    </div>
    @else
    @foreach($group['providers'] as $provider)
    @include('marketing.partials.insight-provider', ['provider' => $provider])
    @endforeach
    @endif
    @endif
</section>
@endforeach

@php($boardCovers = [
    'analytics' => 'site visits, event volumes, CDN traffic and bounce rates',
    'seo_insights' => 'search clicks, domain rank, authority and Core Web Vitals',
    'advertising' => 'spend, impressions, clicks and reported leads',
    'social_analytics' => 'followers, reach, engagement, watch time and delivery bandwidth',
])
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Where each figure comes from</h2>
            <p>The connector list owns configuration; these boards only read the snapshot each access check stores.</p>
        </div>
    </div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Connector group</th><th>Dashboard</th><th>Configuration</th></tr></thead>
            <tbody>
                <tr>
                    <td>Google Analytics 4</td>
                    <td><a href="{{ route('marketing.analytics.index') }}">Website &amp; app analytics</a> — 28-day sessions, active users, key events and channel mix</td>
                    <td>Integration &amp; API Management → Connector settings → Google Analytics 4</td>
                </tr>
                <tr>
                    <td>Google Search Console</td>
                    <td><a href="{{ route('marketing.search.index') }}">Search performance and SEO</a> — settled clicks, impressions, CTR, average position, queries, pages, devices, countries, sitemaps and sampled URL inspection</td>
                    <td>Integration &amp; API Management → Connector settings → Analytics &amp; Reporting → Google Search Console</td>
                </tr>
                @foreach($categories as $key => $name)
                <tr>
                    <td>{{ $name }}</td>
                    <td><a href="{{ route('marketing.insights.category', $key) }}">Open the {{ $name }} board</a> — {{ $boardCovers[$key] ?? 'stored access-check figures' }}</td>
                    <td>Integration &amp; API Management → Connector settings → {{ $name }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="muted">Lead Capture and CRM Import connectors do not report marketing figures: their records become CRM leads, which are reviewed on the CRM lead screens. A figure the provider retires is omitted rather than shown as zero, so an empty slot can also mean the provider no longer returns that metric for this account or plan.</p>
</section>
@endif
</x-layouts.app>

