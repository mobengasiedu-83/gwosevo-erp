<x-layouts.app>
<div class="page-heading">
    <div>
        <p class="eyebrow">Marketing &amp; Digital Analytics / Module 10</p>
        <h1>Search performance</h1>
        <p class="muted">Read-only Google Search Console figures for this organization's verified properties. The ERP asks Google for aggregate totals, daily counts, and the top queries and pages of one settled window. It never submits a sitemap, never requests indexing, never inspects a URL, and stores nothing that identifies a person searching.</p>
    </div>
    @if($canManage && $activeSites->isNotEmpty())
    <form method="POST" action="{{ route('marketing.search-performance.load') }}">@csrf
        @if($selected)<input type="hidden" name="site" value="{{ $selected->id }}">@endif
        <button class="workspace-action workspace-action--primary">Load latest settled 28-day figures</button>
    </form>
    @endif
</div>

@if($sites->isEmpty())
<section class="card">
    <div class="empty-state is-wide">
        <h3>No Search Console property is connected yet</h3>
        <p>Access is verified per property, because Search Console only reports a property the connected Google account can already read. A role with Analytics &amp; Reporting manage access adds the property in Integration &amp; API Management → <strong>Connector settings</strong> → Analytics &amp; Reporting → Google Search Console, then connects the Google account.</p>
        @can('integrations.view')
        <p><a class="button secondary" href="{{ route('integrations.sections', ['section' => 'connectors']) }}">Open connector settings</a></p>
        @endcan
    </div>
</section>
@else

@if(! $configured)
<p class="notice">The shared Google OAuth application is not configured, so no figures can be requested yet. A super administrator configures it in Integration &amp; API Management → Connector settings.</p>
@endif

@if($sites->contains(fn ($site) => ! $site->is_active))
<p class="notice">{{ $sites->where('is_active', false)->count() }} property connection(s) are disabled and excluded from this page. Their saved settings and stored snapshots are kept. Enable them in Integration &amp; API Management → Connector settings to include them again.</p>
@endif

@if($activeSites->count() > 1)
<nav class="admin-tabs" aria-label="Search Console properties">
    <a href="{{ route('marketing.search-performance.index') }}" @if($selected === null) aria-current="page" @endif><x-ui.icon name="grid" /><span>All properties</span></a>
    @foreach($activeSites as $site)
    <a href="{{ route('marketing.search-performance.index', ['site' => $site->id]) }}" @if($selected?->id === $site->id) aria-current="page" @endif><x-ui.icon name="chart" /><span>{{ $site->product_name ?: $site->site_url }}</span></a>
    @endforeach
</nav>
@endif

<section class="analytics-kpi-grid" data-reveal>
    @foreach($summary['tiles'] as $tile)
    <article class="analytics-kpi">
        <span>{{ $tile['label'] }}</span>
        <strong data-countup="{{ $tile['value'] }}" data-countup-decimals="{{ $tile['decimals'] }}"@if($tile['suffix'] !== '') data-countup-suffix="{{ $tile['suffix'] }}"@endif>{{ $tile['display'] }}</strong>
        @if($tile['delta'] !== null)
        <p class="analytics-kpi-delta {{ $tile['improved'] === true ? 'is-up' : ($tile['improved'] === false ? 'is-down' : '') }}">{{ $tile['delta'] > 0 ? '+' : '' }}{{ number_format($tile['delta'], 1) }}% vs previous window</p>
        @else
        <p class="analytics-kpi-compare">No previous window stored yet</p>
        @endif
    </article>
    @endforeach
</section>

<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>{{ $selected ? ($selected->product_name ?: $selected->site_url) : 'All connected properties' }}</h2>
            <p>
                @if($summary['period'])
                Reported window {{ $summary['period']['start']->toDateString() }} to {{ $summary['period']['end']->toDateString() }} · {{ $summary['reporting'] }} property(ies) reporting
                @else
                No snapshot is stored for {{ $selected ? 'this property' : 'these properties' }} yet
                @endif
                @if($summary['awaiting'] > 0) · {{ $summary['awaiting'] }} awaiting a first load @endif
            </p>
        </div>
    </div>
    @if($summary['reporting'] === 0)
    <p class="notice">No figures are stored yet. @if($canManage)Use “Load latest settled 28-day figures” above to request the first read-only window.@else Ask a user with the Analytics &amp; Reporting manage permission to load the first window.@endif Search Console itself lags by roughly two days, so the window ends three days ago.</p>
    @else
    <p class="muted">Totals are the provider's own aggregate figures for the whole window; low-volume searches may be withheld by Google, so the daily rows can add up to slightly less than the totals. Average CTR and average position are weighted by impressions across the properties in scope.</p>
    @endif
</section>
@php
    $snapshot = $selected ? $snapshots->get($selected->id) : null;
    $daily = is_array($snapshot?->daily) ? array_values($snapshot->daily) : [];
@endphp
@if($selected && count($daily) > 1)
@php
    $pointCount = count($daily);
    $peak = max(1, max(array_column($daily, 'clicks')));
    $totalClicks = array_sum(array_column($daily, 'clicks'));

    // Round the axis maximum up to a readable step so the gridline labels are whole numbers.
    $rawStep = $peak / 4;
    $magnitude = 10 ** max(0, (int) floor(log10(max(1, $rawStep))));
    $axisStep = max((int) ceil($peak / 4), (int) (ceil($rawStep / $magnitude) * $magnitude));
    $axisMax = $axisStep * 4;

    $chartWidth = 640;
    $chartHeight = 220;
    $paddingLeft = 46;
    $paddingRight = 14;
    $paddingTop = 16;
    $paddingBottom = 26;
    $plotWidth = $chartWidth - $paddingLeft - $paddingRight;
    $plotHeight = $chartHeight - $paddingTop - $paddingBottom;
    $stepX = $plotWidth / max(1, $pointCount - 1);
    $yFor = fn (int $value): float => round($paddingTop + $plotHeight - (min(max($value, 0), $axisMax) / $axisMax) * $plotHeight, 1);
    $shortNumber = function (int $value): string {
        if ($value >= 1000000) {
            return rtrim(rtrim(number_format($value / 1000000, 1, '.', ''), '0'), '.').'M';
        }
        if ($value >= 1000) {
            return rtrim(rtrim(number_format($value / 1000, 1, '.', ''), '0'), '.').'k';
        }

        return (string) $value;
    };

    $plot = [];
    foreach ($daily as $index => $point) {
        $plot[] = [
            'x' => round($paddingLeft + $index * $stepX, 1),
            'y' => $yFor((int) $point['clicks']),
            'date' => (string) $point['key'],
            'tick' => \Illuminate\Support\Carbon::parse($point['key'])->format('d M'),
            'clicks' => (int) $point['clicks'],
            'impressions' => (int) $point['impressions'],
            'ctr' => (float) $point['ctr'],
            'position' => (float) $point['position'],
        ];
    }
    $gridValues = [];
    for ($i = 0; $i <= 4; $i++) {
        $gridValues[] = $axisStep * $i;
    }
    $dateTicks = array_values(array_unique([0, intdiv($pointCount - 1, 2), $pointCount - 1]));
    $average = (int) round($totalClicks / max(1, $pointCount));
    $averageY = $yFor($average);
    $peakIndex = (int) array_search($peak, array_column($plot, 'clicks'), true);
    $areaPath = 'M'.$plot[0]['x'].','.($chartHeight - $paddingBottom)
        .' L'.collect($plot)->map(fn ($point) => $point['x'].','.$point['y'])->implode(' L')
        .' L'.$plot[$pointCount - 1]['x'].','.($chartHeight - $paddingBottom).' Z';
@endphp
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Daily clicks</h2>
            <p>{{ $plot[0]['date'] }} to {{ $plot[$pointCount - 1]['date'] }} · {{ number_format($totalClicks) }} clicks in total · highest day {{ number_format($peak) }} · average {{ number_format($average) }} per day</p>
        </div>
        <div class="analytics-chart-legend">
            <button type="button" data-chart-toggle="line" aria-pressed="true" aria-controls="search-clicks-chart"><i aria-hidden="true"></i>Clicks</button>
            <span><i class="is-area" aria-hidden="true"></i>Daily volume</span>
            <button type="button" data-chart-toggle="average" aria-pressed="true" aria-controls="search-clicks-chart"><i class="is-average" aria-hidden="true"></i>Average {{ number_format($average) }}</button>
        </div>
    </div>
    <div class="analytics-chart" id="search-clicks-chart" data-line-chart data-average="{{ $average }}" data-value-label="clicks" data-secondary-label="impressions" tabindex="0" role="group" aria-label="Daily organic search clicks chart. Hover a day or use the left and right arrow keys to read its figures.">
    <svg viewBox="0 0 {{ $chartWidth }} {{ $chartHeight }}" role="img" aria-label="Daily organic search clicks from {{ $plot[0]['date'] }} to {{ $plot[$pointCount - 1]['date'] }}. {{ number_format($totalClicks) }} clicks in total, highest day {{ number_format($peak) }} clicks, average {{ number_format($average) }} clicks per day.">
        <defs>
            <linearGradient id="search-clicks-fill" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stop-color="#449e37" stop-opacity=".26"/>
                <stop offset="100%" stop-color="#449e37" stop-opacity="0"/>
            </linearGradient>
        </defs>
        @foreach($gridValues as $gridValue)
        <line x1="{{ $paddingLeft }}" x2="{{ $chartWidth - $paddingRight }}" y1="{{ $yFor($gridValue) }}" y2="{{ $yFor($gridValue) }}" stroke="{{ $gridValue === 0 ? '#cbd5e1' : '#e9edf2' }}" stroke-width="1"/>
        <text x="{{ $paddingLeft - 8 }}" y="{{ $yFor($gridValue) + 3 }}" text-anchor="end" font-size="8" fill="#64748b">{{ $shortNumber($gridValue) }}</text>
        @endforeach
        <path class="analytics-area" d="{{ $areaPath }}" fill="url(#search-clicks-fill)" stroke="none"/>
        <line class="analytics-average" x1="{{ $paddingLeft }}" x2="{{ $chartWidth - $paddingRight }}" y1="{{ $averageY }}" y2="{{ $averageY }}" stroke="#a9b0bb" stroke-width="1.2" stroke-dasharray="4 4">
            <title>Average {{ number_format($average) }} clicks per day</title>
        </line>
        <circle class="analytics-peak-halo" cx="{{ $plot[$peakIndex]['x'] }}" cy="{{ $plot[$peakIndex]['y'] }}" r="9" fill="#449e37"/>
        <polyline class="analytics-line" pathLength="1" fill="none" stroke="#449e37" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" points="{{ collect($plot)->map(fn ($point) => $point['x'].','.$point['y'])->implode(' ') }}"/>
        @foreach($plot as $index => $point)
        <g data-point data-index="{{ $index }}" data-x="{{ $point['x'] }}" data-y="{{ $point['y'] }}" data-date="{{ $point['date'] }}" data-value="{{ $point['clicks'] }}" data-secondary="{{ $point['impressions'] }}">
            <circle cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="9" fill="transparent">
                <title>{{ $point['date'] }}: {{ number_format($point['clicks']) }} clicks, {{ number_format($point['impressions']) }} impressions, {{ number_format($point['ctr'], 2) }}% CTR, average position {{ number_format($point['position'], 1) }}</title>
            </circle>
            <circle class="analytics-point" cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="2.4" fill="#ffffff" stroke="#449e37" stroke-width="1.6"/>
            <text class="analytics-point-label {{ $index === $peakIndex ? 'is-peak' : '' }}" data-point-label x="{{ $point['x'] }}" y="{{ $point['y'] - ($index === $peakIndex ? 13 : 8) }}" text-anchor="middle" font-size="8.5" font-weight="600" fill="#334155">{{ $shortNumber($point['clicks']) }}</text>
        </g>
        @endforeach
        <g class="analytics-hover-layer" aria-hidden="true">
            <line data-chart-crosshair data-plot-top="{{ $paddingTop }}" data-plot-bottom="{{ $chartHeight - $paddingBottom }}" x1="{{ $plot[0]['x'] }}" x2="{{ $plot[0]['x'] }}" y1="{{ $paddingTop }}" y2="{{ $chartHeight - $paddingBottom }}" stroke="#449e37" stroke-width="1" stroke-dasharray="3 4" opacity=".55"/>
            <circle class="analytics-hover-dot" data-chart-dot cx="{{ $plot[0]['x'] }}" cy="{{ $plot[0]['y'] }}" r="4.6" fill="#449e37" stroke="#ffffff" stroke-width="2"/>
        </g>
        @foreach($dateTicks as $tickIndex)
        <text x="{{ $plot[$tickIndex]['x'] }}" y="{{ $chartHeight - 8 }}" text-anchor="{{ $tickIndex === 0 ? 'start' : ($tickIndex === $pointCount - 1 ? 'end' : 'middle') }}" font-size="8" fill="#64748b">{{ $plot[$tickIndex]['tick'] }}</text>
        @endforeach
    </svg>
    <div class="analytics-tooltip" data-chart-tooltip aria-hidden="true">
        <strong data-tooltip-value></strong>
        <small data-tooltip-date></small>
        <small data-tooltip-users></small>
    </div>
    <p class="sr-only" data-chart-live aria-live="polite"></p>
    </div>
    <details class="analytics-table">
        <summary>Show the daily numbers</summary>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Date</th><th>Clicks</th><th>Impressions</th><th>CTR</th><th>Average position</th></tr></thead>
                <tbody>
                    @foreach($plot as $point)
                    <tr>
                        <td>{{ $point['date'] }}</td>
                        <td>{{ number_format($point['clicks']) }}</td>
                        <td>{{ number_format($point['impressions']) }}</td>
                        <td>{{ number_format($point['ctr'], 2) }} %</td>
                        <td>{{ number_format($point['position'], 1) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
</section>


@endif

@if($selected && $snapshot)
@php
    $queries = is_array($snapshot->queries) ? $snapshot->queries : [];
    $pages = is_array($snapshot->pages) ? $snapshot->pages : [];
    $queryPeak = $queries === [] ? 1 : max(1, max(array_column($queries, 'clicks')));
    $pagePeak = $pages === [] ? 1 : max(1, max(array_column($pages, 'clicks')));
@endphp
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Top search queries</h2>
            <p>Ranked by clicks in the reported window. Google withholds queries it considers rare, so this list is never the complete picture of who found the site.</p>
        </div>
    </div>
    @if($queries === [])
    <p class="muted">The provider returned no query rows for this window. A new or very low-traffic property often has none.</p>
    @else
    <ul class="marketing-bar-list">
        @foreach($queries as $query)
        <li style="--bar-index: {{ $loop->index }}">
            <div class="marketing-bar-head"><strong>{{ $query['key'] }}</strong><small>{{ number_format($query['clicks']) }} clicks · {{ number_format($query['impressions']) }} impressions · {{ number_format($query['ctr'], 2) }} % CTR · position {{ number_format($query['position'], 1) }}</small></div>
            <div class="marketing-bar-track"><span class="marketing-bar-fill" style="width: {{ round($query['clicks'] / $queryPeak * 100, 1) }}%"></span></div>
        </li>
        @endforeach
    </ul>
    @endif
</section>

<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Top landing pages</h2>
            <p>Organic search clicks per page in the reported window. A page property reports the URLs Search Console lists for that property.</p>
        </div>
    </div>
    @if($pages === [])
    <p class="muted">The provider returned no page rows for this window.</p>
    @else
    <div class="table-wrap">
        <table>
            <thead><tr><th>Page</th><th>Clicks</th><th>Impressions</th><th>CTR</th><th>Average position</th><th>Click share</th></tr></thead>
            <tbody>
                @foreach($pages as $page)
                <tr>
                    <td class="break-all">{{ $page['key'] }}</td>
                    <td>{{ number_format($page['clicks']) }}</td>
                    <td>{{ number_format($page['impressions']) }}</td>
                    <td>{{ number_format($page['ctr'], 2) }} %</td>
                    <td>{{ number_format($page['position'], 1) }}</td>
                    <td><div class="marketing-bar-track"><span class="marketing-bar-fill" style="width: {{ round($page['clicks'] / $pagePeak * 100, 1) }}%"></span></div></td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</section>
@endif

<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Connected properties</h2>
            <p>Each row is one verified Search Console property. Access is checked against the property list Google returns for the connected account, not against a typed URL.</p>
        </div>
    </div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Property</th><th>Clicks</th><th>Impressions</th><th>CTR</th><th>Position</th><th>Window</th><th>Last load</th></tr></thead>
            <tbody>
                @foreach($summary['rows'] as $row)
                <tr>
                    <td>
                        <a href="{{ route('marketing.search-performance.index', ['site' => $row['id']]) }}">{{ $row['product_name'] ?: $row['site_url'] }}</a>
                        <small>{{ $row['product_name'] ? $row['site_url'] : ($row['last_checked_at'] ? 'Access checked '.$row['last_checked_at']->format('Y-m-d H:i') : 'Never checked') }}</small>
                    </td>
                    <td>{{ $row['clicks'] === null ? '—' : number_format($row['clicks']) }}</td>
                    <td>{{ $row['impressions'] === null ? '—' : number_format($row['impressions']) }}</td>
                    <td>{{ $row['ctr'] === null ? '—' : number_format($row['ctr'], 2).' %' }}</td>
                    <td>{{ $row['position'] === null ? '—' : number_format($row['position'], 1) }}</td>
                    <td>{{ $row['period_start'] && $row['period_end'] ? $row['period_start']->toDateString().' → '.$row['period_end']->toDateString() : '—' }}</td>
                    <td>{{ $row['captured_at'] ? $row['captured_at']->format('Y-m-d H:i') : 'Never' }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @foreach($summary['rows'] as $row)
    @if($row['error'])
    <p class="notice error">{{ $row['product_name'] ?: $row['site_url'] }}: {{ $row['error'] }}</p>
    @endif
    @endforeach
</section>

<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Where these figures come from</h2>
            <p>Search Console owns the search data. This screen only reads the stored snapshot, and the connector list owns the access.</p>
        </div>
    </div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Figure</th><th>Source</th><th>Notes</th></tr></thead>
            <tbody>
                <tr><td>Clicks, impressions, CTR, average position</td><td>Search Analytics API: one aggregate query per window, plus one for the window before it</td><td>The window ends three days ago because reporting lags; the previous window of the same length supplies the change.</td></tr>
                <tr><td>Daily series</td><td>Search Analytics API grouped by date</td><td>Withheld searches are missing from the daily rows, so the series can total slightly less than the aggregate figure.</td></tr>
                <tr><td>Top queries and pages</td><td>Search Analytics API grouped by query and by page, ten rows each</td><td>Ordered by clicks. Only stored figures are shown; nothing is estimated.</td></tr>
                <tr><td>Access and history</td><td>Integration &amp; API Management → Connector settings</td><td>The shared Google OAuth application is used with the read-only <code>webmasters.readonly</code> scope. Every load is stored for the scheduled review.</td></tr>
            </tbody>
        </table>
    </div>
    <p class="muted">This screen does not publish sitemaps, request indexing, inspect URLs or use the URL Inspection API, so no write scope is requested. Google Ads cost, revenue attribution and return on investment need advertising or finance connectors that this module does not include.</p>
</section>
@endif
</x-layouts.app>
