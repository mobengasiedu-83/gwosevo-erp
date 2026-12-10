<x-layouts.app>
@php
    $statusLabels = [
        'complete' => 'Every stored block for this period is present.',
        'partial' => 'Some properties have nothing stored for this period yet, so their figures are missing from the totals below.',
        'stale' => 'The stored figures are more than twelve hours old. Load them again if you need a current reading.',
        'empty' => 'Nothing is stored for this menu and period yet.',
        'missing' => 'Nothing is stored for this menu and period yet.',
        'unconfigured' => 'No GA4 property is in scope, so there is nothing to report.',
        'other-period' => 'Another period is stored for this property.',
    ];
    $boardStatus = $board['meta']['status'] ?? null;
    $overview = $board ? collect($board['blocks'])->firstWhere('kind', 'totals') : null;
    $breakdowns = $board ? collect($board['blocks'])->where('kind', '!=', 'totals')->values() : collect();
    $deltaClass = fn (?float $change) => $change === null ? '' : ($change > 0 ? 'is-up' : ($change < 0 ? 'is-down' : 'is-flat'));
    $tabUrl = fn (string $key) => route('marketing.analytics.index', array_filter([
        'tab' => $key,
        'connection' => $selected?->id,
        'platform' => $platform,
        'channel' => $channel,
        'from' => $period['from'],
        'to' => $period['to'],
    ], fn ($value) => $value !== null && $value !== ''));
    $platformUrl = fn (string $key) => route('marketing.analytics.index', array_filter([
        'tab' => $tab,
        'connection' => $selected?->id,
        'platform' => $key,
        'channel' => $channel,
        'from' => $period['from'],
        'to' => $period['to'],
    ], fn ($value) => $value !== null && $value !== ''));
    $exportUrl = route('marketing.analytics.export', array_filter([
        'tab' => $tab,
        'connection' => $selected?->id,
        'platform' => $platform,
        'channel' => $channel,
        'from' => $period['from'],
        'to' => $period['to'],
    ], fn ($value) => $value !== null && $value !== ''));
    $periodLabel = $period['from'].' to '.$period['to'];
@endphp
<div class="page-heading">
    <div>
        <p class="eyebrow">Marketing &amp; Digital Analytics / Module 10</p>
        <h1>Website &amp; app analytics</h1>
        <p class="muted">Read-only Google Analytics 4 reporting for this organization's mapped properties. The ERP asks Google for aggregate totals and breakdowns of the period you choose, stores what Google answered, and renders those stored figures. It never sends ERP data to Google Analytics, never asks for visitor-level identifiers, and keeps nothing that identifies an individual visitor.</p>
    </div>
    <div class="page-actions">
        @if(config('erp.features.marketing_analytics_automation', true))
        <a class="button secondary" href="{{ route('marketing.analytics.reports.index') }}">Reports &amp; sync health</a>
        @endif
        @if($board)
        <a class="button secondary" href="{{ $exportUrl }}">Export {{ $board['label'] }} (CSV)</a>
        @endif
        @if($board && $canManage && $activeConnections->isNotEmpty())
        <form method="POST" action="{{ route('marketing.analytics.load') }}">@csrf
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input type="hidden" name="from" value="{{ $period['from'] }}">
            <input type="hidden" name="to" value="{{ $period['to'] }}">
            @if($selected)<input type="hidden" name="connection" value="{{ $selected->id }}">@endif
            @if($platform)<input type="hidden" name="platform" value="{{ $platform }}">@endif
            @if($channel)<input type="hidden" name="channel" value="{{ $channel }}">@endif
            <button class="workspace-action workspace-action--primary">Load {{ $board['label'] }} for {{ $periodLabel }}</button>
        </form>
        @endif
    </div>
</div>

@if($connections->isEmpty())
<section class="card">
    <div class="empty-state is-wide">
        <h3>No GA4 property is connected yet</h3>
        <p>A property connection must exist before any analytics can be displayed. Configuration belongs to Integration &amp; API Management → <strong>Connector settings</strong> → Google Analytics 4, where an administrator saves the shared Google OAuth application and a role with Analytics &amp; Reporting manage access adds the GA4 property IDs.</p>
        @can('integrations.view')
        <p><a class="button secondary" href="{{ route('integrations.sections', ['section' => 'connectors']) }}">Open connector settings</a></p>
        @endcan
    </div>
</section>
@else

@if(! $configured)
<p class="notice">The shared Google OAuth application is not configured, so no figures can be requested yet. A super administrator configures it in Integration &amp; API Management → Connector settings.</p>
@endif

@if($connections->contains(fn ($connection) => ! $connection->is_active))
<p class="notice">{{ $connections->where('is_active', false)->count() }} GA4 property connection(s) are disabled and excluded from the figures on this page. Their saved settings and stored figures are kept. Enable them in Integration &amp; API Management → Connector settings to include them again.</p>
@endif

@if($periodNote)
<p class="notice">{{ $periodNote }}</p>
@endif

<nav class="admin-tabs" aria-label="Analytics reports">
    @foreach($tabs as $key => $label)
    <a href="{{ $tabUrl($key) }}" @if($key === $tab) aria-current="page" @endif><x-ui.icon name="{{ $key === 'realtime' ? 'clock' : 'chart' }}" /><span>{{ $label }}</span></a>
    @endforeach
</nav>

<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Period and scope</h2>
            <p>Google Analytics counts a day in the property's own timezone, and the newest day is still incomplete, so the default window is the last 28 complete days ending yesterday. One report may cover at most 366 days. Narrow the screen to one platform, one channel or one property; a stored read keeps its filters, so switching a filter back shows the figures that were stored for it.</p>
        </div>
    </div>
    <form method="GET" action="{{ route('marketing.analytics.index') }}" class="form-grid">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <div class="field"><label for="analytics-from">Start date</label><input id="analytics-from" type="date" name="from" value="{{ $period['from'] }}" max="{{ now()->subDay()->toDateString() }}"></div>
        <div class="field"><label for="analytics-to">End date</label><input id="analytics-to" type="date" name="to" value="{{ $period['to'] }}" max="{{ now()->subDay()->toDateString() }}"></div>
        <div class="field wide">
            <label for="analytics-connection">Product / property</label>
            <select id="analytics-connection" name="connection">
                <option value="">All enabled properties</option>
                @foreach($activeConnections as $connection)
                <option value="{{ $connection->id }}" @selected($selected?->id === $connection->id)>{{ $connection->label() }}</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="analytics-platform">Platform</label>
            <select id="analytics-platform" name="platform">
                <option value="">Every platform</option>
                <option value="website" @selected($platform === 'website')>Website</option>
                <option value="mobile_app" @selected($platform === 'mobile_app')>Mobile app</option>
            </select>
        </div>
        <div class="field">
            <label for="analytics-channel">Channel</label>
            <select id="analytics-channel" name="channel">
                <option value="">Every channel</option>
                @foreach($channels as $option)
                <option value="{{ $option }}" @selected($channel === $option)>{{ $option }}</option>
                @endforeach
            </select>
        </div>
        <div class="wide"><button class="button secondary">Show this period</button></div>
    </form>
    @if($platform !== null || $channel !== '')
    <p class="notice">Showing {{ $platform !== null ? mb_strtolower($platforms[$platform] ?? $platform) : 'every platform' }} and {{ $channel !== '' ? 'the '.$channel.' channel' : 'every channel' }}. The channel filter limits every figure except the channel breakdown itself, which keeps every channel so the mix can still be compared.</p>
    @endif
</section>
@if($board)
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>{{ $board['label'] }}</h2>
            <p>{{ $board['coverage']['from'] }} to {{ $board['coverage']['to'] }} · {{ count($board['properties']) }} propert{{ count($board['properties']) === 1 ? 'y' : 'ies' }} in scope · {{ $board['meta']['blocks_loaded'] }} of {{ count($board['blocks']) }} stored block(s) present</p>
        </div>
        <p class="analytics-kpi-compare">{{ $board['meta']['captured_at'] ? 'Newest stored reading '.$board['meta']['captured_at']->format('Y-m-d H:i').' · '.$board['meta']['age_minutes'].' minutes old' : 'Nothing stored for this period yet' }}</p>
    </div>
    @if($boardStatus !== 'complete')
    <p class="notice {{ in_array($boardStatus, ['stale', 'partial'], true) ? 'error' : '' }}">{{ $statusLabels[$boardStatus] ?? $boardStatus }}
        @if($canManage && $activeConnections->isNotEmpty() && $boardStatus !== 'unconfigured')
        Use “Load {{ $board['label'] }} for {{ $periodLabel }}” to request the figures from Google Analytics.
        @endif
    </p>
    @endif
    <p class="muted">Figures are read from what the ERP stored. A load asks Google once and keeps the answer, so reading this screen never spends provider quota and never overwrites a stored figure. {{ count($board['properties']) > 1 ? 'Counts are added up across the properties in scope; a rate cannot be added, so it is left blank unless one property is in scope. Active users are counted by Google once per property, so someone who used two products is counted twice.' : '' }}</p>
</section>
@endif

@if($overview)
<section class="analytics-kpi-grid" data-reveal>
    @foreach($overview['metrics'] as $metric)
    @php
        $value = $overview['totals'][$metric['key']] ?? null;
        $previous = $overview['previous_totals'][$metric['key']] ?? null;
        $change = $overview['changes'][$metric['key']] ?? null;
    @endphp
    <article class="analytics-kpi">
        <span>{{ $metric['label'] }}</span>
        <strong @if($value !== null && $metric['format'] === 'int') data-countup="{{ (int) $value }}" @endif>{{ $formatMetric($metric['key'], $value) }}</strong>
        @if($change === null)
        <p class="analytics-kpi-compare">No comparable previous period · previous window {{ $formatMetric($metric['key'], $previous) }}</p>
        @else
        <p class="analytics-kpi-delta {{ $deltaClass($change) }}"><span aria-hidden="true">{{ $change > 0 ? '↑' : ($change < 0 ? '↓' : '→') }}</span>{{ $change > 0 ? '+' : '' }}{{ number_format($change, 1) }}%</p>
        <p class="analytics-kpi-compare">against {{ $formatMetric($metric['key'], $previous) }} in the previous period of the same length</p>
        @endif
    </article>
    @endforeach
</section>
@if($overview['status'] !== 'complete')
<p class="muted">Overview status: {{ $statusLabels[$overview['status']] ?? $overview['status'] }}</p>
@endif
@endif
@if($overview && count($overview['trend']) > 1)
@php
    $trendPoints = array_values($overview['trend']);
    $pointCount = count($trendPoints);
    $peak = max(1, max(array_column($trendPoints, 'sessions')));
    $totalSessions = array_sum(array_column($trendPoints, 'sessions'));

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
    foreach ($trendPoints as $index => $point) {
        $plot[] = [
            'x' => round($paddingLeft + $index * $stepX, 1),
            'y' => $yFor((int) $point['sessions']),
            'date' => (string) $point['date'],
            'tick' => \Illuminate\Support\Carbon::parse($point['date'])->format('d M'),
            'sessions' => (int) $point['sessions'],
            'active_users' => (int) ($point['active_users'] ?? 0),
        ];
    }
    $gridValues = [];
    for ($i = 0; $i <= 4; $i++) {
        $gridValues[] = $axisStep * $i;
    }
    $dateTicks = array_values(array_unique([0, intdiv($pointCount - 1, 2), $pointCount - 1]));
    $average = (int) round($totalSessions / max(1, $pointCount));
    $averageY = $yFor($average);
    $peakIndex = (int) array_search($peak, array_column($plot, 'sessions'), true);
    $areaPath = 'M'.$plot[0]['x'].','.($chartHeight - $paddingBottom)
        .' L'.collect($plot)->map(fn ($point) => $point['x'].','.$point['y'])->implode(' L')
        .' L'.$plot[$pointCount - 1]['x'].','.($chartHeight - $paddingBottom).' Z';
@endphp
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Daily sessions</h2>
            <p>{{ $plot[0]['date'] }} to {{ $plot[$pointCount - 1]['date'] }} · {{ number_format($totalSessions) }} sessions in total · highest day {{ number_format($peak) }} · average {{ number_format($average) }} per day</p>
        </div>
        <div class="analytics-chart-legend">
            <button type="button" data-chart-toggle="line" aria-pressed="true" aria-controls="analytics-sessions-chart"><i aria-hidden="true"></i>Sessions</button>
            <span><i class="is-area" aria-hidden="true"></i>Daily volume</span>
            <button type="button" data-chart-toggle="average" aria-pressed="true" aria-controls="analytics-sessions-chart"><i class="is-average" aria-hidden="true"></i>Average {{ number_format($average) }}</button>
        </div>
    </div>
    <div class="analytics-chart" id="analytics-sessions-chart" data-line-chart data-average="{{ $average }}" data-value-label="sessions" data-secondary-label="active users" tabindex="0" role="group" aria-label="Daily sessions chart. Hover a day or use the left and right arrow keys to read its figures.">
    <svg viewBox="0 0 {{ $chartWidth }} {{ $chartHeight }}" role="img" aria-label="Daily sessions from {{ $plot[0]['date'] }} to {{ $plot[$pointCount - 1]['date'] }}. {{ number_format($totalSessions) }} sessions in total, highest day {{ number_format($peak) }} sessions, average {{ number_format($average) }} sessions per day.">
        <defs>
            <linearGradient id="analytics-sessions-fill" x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stop-color="#449e37" stop-opacity=".3"/>
                <stop offset="100%" stop-color="#449e37" stop-opacity="0"/>
            </linearGradient>
        </defs>
        @foreach($gridValues as $gridValue)
        <line x1="{{ $paddingLeft }}" x2="{{ $chartWidth - $paddingRight }}" y1="{{ $yFor($gridValue) }}" y2="{{ $yFor($gridValue) }}" stroke="{{ $gridValue === 0 ? '#cbd5e1' : '#e9edf2' }}" stroke-width="1"/>
        <text x="{{ $paddingLeft - 8 }}" y="{{ $yFor($gridValue) + 3 }}" text-anchor="end" font-size="8" fill="#64748b">{{ $shortNumber($gridValue) }}</text>
        @endforeach
        <path class="analytics-area" d="{{ $areaPath }}" fill="url(#analytics-sessions-fill)" stroke="none"/>
        <line class="analytics-average" x1="{{ $paddingLeft }}" x2="{{ $chartWidth - $paddingRight }}" y1="{{ $averageY }}" y2="{{ $averageY }}" stroke="#a9b0bb" stroke-width="1.2" stroke-dasharray="4 4">
            <title>Average {{ number_format($average) }} sessions per day</title>
        </line>
        <circle class="analytics-peak-halo" cx="{{ $plot[$peakIndex]['x'] }}" cy="{{ $plot[$peakIndex]['y'] }}" r="9" fill="#449e37"/>
        <polyline class="analytics-line" pathLength="1" fill="none" stroke="#449e37" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" points="{{ collect($plot)->map(fn ($point) => $point['x'].','.$point['y'])->implode(' ') }}"/>
        @foreach($plot as $index => $point)
        <g data-point data-index="{{ $index }}" data-x="{{ $point['x'] }}" data-y="{{ $point['y'] }}" data-date="{{ $point['date'] }}" data-value="{{ $point['sessions'] }}" data-secondary="{{ $point['active_users'] }}">
            <circle cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="9" fill="transparent">
                <title>{{ $point['date'] }}: {{ number_format($point['sessions']) }} sessions, {{ number_format($point['active_users']) }} active users</title>
            </circle>
            <circle class="analytics-point" cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="2.4" fill="#ffffff" stroke="#449e37" stroke-width="1.6"/>
            <text class="analytics-point-label {{ $index === $peakIndex ? 'is-peak' : '' }}" data-point-label x="{{ $point['x'] }}" y="{{ $point['y'] - ($index === $peakIndex ? 13 : 8) }}" text-anchor="middle" font-size="8.5" font-weight="600" fill="#334155">{{ $shortNumber($point['sessions']) }}</text>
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
                <thead><tr><th>Date</th><th>Sessions</th><th>Active users</th></tr></thead>
                <tbody>
                    @foreach($plot as $point)
                    <tr>
                        <td>{{ $point['date'] }}</td>
                        <td>{{ number_format($point['sessions']) }}</td>
                        <td>{{ number_format($point['active_users']) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
</section>
@endif

@if($tab === 'audience')
<p class="muted">Google withholds demographic detail below its privacy threshold. A row it suppresses is listed as “(other)” and marked as withheld, so the visible rows can add up to less than the total in the footer.</p>
@endif

@foreach($breakdowns as $block)
<section class="card" data-reveal data-analytics-block="{{ $block['key'] }}">
    <div class="section-heading">
        <div>
            <h2>{{ $block['title'] }}</h2>
            <p>{{ $block['dimension_label'] }} · {{ count($block['rows']) }} row(s) · {{ $block['properties'] }} propert{{ $block['properties'] === 1 ? 'y' : 'ies' }} reporting</p>
        </div>
        <p class="analytics-kpi-compare">{{ $block['captured_at'] ? 'Stored '.$block['captured_at']->format('Y-m-d H:i') : 'Nothing stored for this period yet' }}</p>
    </div>
    @if($block['status'] !== 'complete')
    <p class="muted">{{ $statusLabels[$block['status']] ?? $block['status'] }}</p>
    @endif
    @if($block['rows'] === [] && $block['totals'] === null)
    <p class="muted">Google returned no rows for this breakdown in the chosen period, so there is nothing to show. {{ $canManage ? 'Load the report again to ask for the period you are looking at.' : 'A user with the Analytics & Reporting manage permission can load the report for this period.' }}</p>
    @else
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>{{ $block['dimension_label'] }}</th>
                    @foreach($block['metrics'] as $metric)
                    <th>{{ $metric['label'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach($block['rows'] as $row)
                <tr>
                    <td>{{ $row['key'] }}@if($row['withheld']) <small class="muted">(withheld by Google)</small>@endif</td>
                    @foreach($block['metrics'] as $metric)
                    <td>{{ $formatMetric($metric['key'], $row['values'][$metric['key']] ?? null) }}</td>
                    @endforeach
                </tr>
                @endforeach
            </tbody>
            @if($block['totals'] !== null)
            <tfoot>
                <tr>
                    <th>All rows in scope</th>
                    @foreach($block['metrics'] as $metric)
                    <th>{{ $formatMetric($metric['key'], $block['totals'][$metric['key']] ?? null) }}</th>
                    @endforeach
                </tr>
            </tfoot>
            @endif
        </table>
    </div>
    @endif
    @foreach($block['warnings'] as $warning)
    <p class="notice">{{ $warning }}</p>
    @endforeach
</section>
@endforeach
@if($comparison)
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Product comparison</h2>
            <p>{{ $comparison['coverage']['from'] }} to {{ $comparison['coverage']['to'] }} · one line per property · properties are never added together here, because a combined line would hide which product lost traffic</p>
        </div>
    </div>
    @if($comparison['meta']['status'] === 'unconfigured')
    <p class="notice">No enabled GA4 property is in scope, so there is nothing to compare yet.</p>
    @else
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Product</th>
                    @foreach($comparison['metrics'] as $metric)
                    <th>{{ $metric['label'] }}</th>
                    @endforeach
                    <th>Period shown</th>
                    <th>Stored</th>
                    <th>Google</th>
                </tr>
            </thead>
            <tbody>
                @foreach($comparison['rows'] as $row)
                <tr>
                    <td><span class="font-semibold">{{ $row['label'] }}</span><small>Property {{ $row['property_id'] }} · {{ $platforms[$row['platform']] ?? 'Not mapped' }}</small></td>
                    @foreach($comparison['metrics'] as $metric)
                    @php
                        $rowValue = $row['totals'][$metric['key']] ?? null;
                        $rowChange = $row['changes'][$metric['key']] ?? null;
                    @endphp
                    <td>
                        {{ $formatMetric($metric['key'], $rowValue) }}
                        @if($rowChange !== null)<small class="analytics-kpi-delta {{ $deltaClass($rowChange) }}">{{ $rowChange > 0 ? '+' : '' }}{{ number_format($rowChange, 1) }}%</small>@endif
                    </td>
                    @endforeach
                    <td>{{ $row['coverage'] ? $row['coverage']['from'].' to '.$row['coverage']['to'] : 'Nothing stored' }}<small>{{ $statusLabels[$row['status']] ?? $row['status'] }}</small></td>
                    <td>{{ $row['captured_at']?->format('Y-m-d H:i') ?: '—' }}</td>
                    <td>{{ ucfirst(str_replace('_', ' ', $row['validation_status'])) }}@if(filled($row['validation_message']))<small>{{ $row['validation_message'] }}</small>@endif</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="muted">Active users are counted by Google once per property, so a person who used two products appears in both lines. A line that shows another period has nothing stored for the chosen dates, and its own period is named instead so it is never mistaken for this one.</p>
    @endif
    @foreach($comparison['warnings'] as $warning)
    <p class="notice">{{ $warning }}</p>
    @endforeach
</section>
@endif
@if($tab === 'realtime')
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Realtime activity</h2>
            <p>Google's “last 30 minutes” view, read live for one property at a time. Nothing here is stored, so a refresh always asks Google again and the figures describe the moment they were read.</p>
        </div>
        @if($realtimeTarget && $canRealtime && $configured)
        <form method="POST" action="{{ route('marketing.analytics.realtime') }}">@csrf
            <input type="hidden" name="connection" value="{{ $realtimeTarget->id }}">
            <button class="workspace-action">Refresh realtime figures</button>
        </form>
        @endif
    </div>
    @if(! $configured)
    <p class="notice">The shared Google OAuth application is not configured, so realtime activity cannot be read yet. A super administrator configures it in Integration &amp; API Management → Connector settings.</p>
    @elseif($activeConnections->isEmpty())
    <p class="notice">No enabled GA4 property is in scope, so there is no realtime activity to read.</p>
    @elseif($realtimeTarget === null)
    <p class="notice">Realtime activity describes one property at a time, and no single property is selected yet. Open the tab once per property:</p>
    <ul class="analytics-bar-list">
        @foreach($activeConnections as $connection)
        <li><a href="{{ route('marketing.analytics.index', ['tab' => 'realtime', 'connection' => $connection->id]) }}">{{ $connection->label() }}</a><span></span><small>Property {{ $connection->property_id }}</small></li>
        @endforeach
    </ul>
    @elseif(! $canRealtime)
    <p class="notice">Reading live activity needs the Analytics &amp; Reporting realtime permission. Your role can read the stored reports on the other tabs; ask an administrator for the realtime permission if you need it.</p>
    @else
    @php
        $realtimeMeta = $realtime['meta'] ?? null;
        $realtimeTotals = $realtime['totals'] ?? null;
        $realtimeRows = $realtime['rows'] ?? [];
    @endphp
    <p class="muted">{{ $realtimeTarget->label() }} · property {{ $realtimeTarget->property_id }} · {{ $realtimeMeta['coverage'] ?? 'Last 30 minutes' }} · {{ $realtimeMeta && $realtimeMeta['captured_at'] ? 'read '.$realtimeMeta['captured_at']->format('Y-m-d H:i:s') : 'not read yet' }}{{ $realtimeMeta ? ' · held for up to 30 seconds so a reload does not repeat the request' : '' }}</p>
    @if($realtimeMeta === null)
    <p class="notice">Realtime activity has not been read for this property. Use “Refresh realtime figures” to read it now.</p>
    @elseif($realtimeMeta['status'] === 'failed')
    @foreach((array) ($realtimeMeta['warnings'] ?? []) as $warning)
    <p class="notice error">{{ $warning }}</p>
    @endforeach
    @else
    <section class="analytics-kpi-grid">
        @foreach(['activeUsers', 'screenPageViews', 'keyEvents'] as $metricKey)
        <article class="analytics-kpi">
            <span>{{ \App\Domain\Integrations\GoogleAnalyticsReportingService::METRICS[$metricKey]['label'] }}</span>
            <strong>{{ $formatMetric($metricKey, $realtimeTotals[$metricKey] ?? null) }}</strong>
            <p class="analytics-kpi-compare">In the last 30 minutes across every screen</p>
        </article>
        @endforeach
    </section>
    @if($realtimeRows === [])
    <p class="muted">Nobody is on the property right now, so Google returned no active screens. That is a real answer, not a missing one.</p>
    @else
    <div class="table-wrap">
        <table>
            <thead><tr><th>Screen</th><th>Active users</th><th>Views</th><th>Key events</th></tr></thead>
            <tbody>
                @foreach($realtimeRows as $row)
                <tr>
                    <td>{{ $row['key'] }}</td>
                    @foreach(['activeUsers', 'screenPageViews', 'keyEvents'] as $metricKey)
                    <td>{{ $formatMetric($metricKey, $row['values'][$metricKey] ?? null) }}</td>
                    @endforeach
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
    @foreach((array) ($realtimeMeta['warnings'] ?? []) as $warning)
    <p class="notice">{{ $warning }}</p>
    @endforeach
    @endif
    @endif
</section>
@endif
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Property mapping and sync settings</h2>
            <p>Map each GA4 property to the product it measures so people pick a product name instead of a property ID. These names, owners, and the sync frequency are labels inside this system only: the Google connection stays read-only, and scheduling only decides when a new read-only report is stored.</p>
        </div>
    </div>
    <div class="content-grid">
        @foreach($connections as $connection)
        <article class="card" data-reveal>
            <h3>{{ $connection->display_name ?: ($connection->product_name ?: 'GA4 property '.$connection->property_id) }}</h3>
            <p class="muted">{{ $connection->is_active ? 'Enabled' : 'Disabled' }} · {{ filled($connection->refresh_token) ? 'Google account connected' : 'Google account not connected' }} · Last loaded: {{ $connection->last_reported_at?->format('Y-m-d H:i') ?: 'not loaded yet' }}@if($connection->last_synced_at) · Last stored report: {{ $connection->last_synced_at->format('Y-m-d H:i') }}@endif</p>
            <dl class="mapping-facts">
                <div><dt>Property ID</dt><dd>{{ $connection->property_id }}</dd></div>
                <div><dt>Timezone</dt><dd>{{ $connection->timezone ?: 'UTC' }}</dd></div>
                <div><dt>Currency</dt><dd>{{ $connection->currency ?: 'USD' }}</dd></div>
                <div><dt>Google check</dt><dd>{{ ucfirst(str_replace('_', ' ', $connection->validation_status ?: 'unverified')) }}{{ $connection->validated_at ? ' on '.$connection->validated_at->format('Y-m-d H:i') : '' }}</dd></div>
                <div><dt>Sync</dt><dd>{{ $frequencies[$connection->sync_frequency] ?? 'On demand only' }}</dd></div>
            </dl>
            @if(! $connection->is_active)
            <p class="notice">This connection is disabled, so it is excluded from the figures above and from scheduled loads. Enable it in Integration &amp; API Management → Connector settings to include it again; its saved settings and stored reports are kept.</p>
            @endif
            @if(filled($connection->validation_message))
            <p class="notice {{ $connection->validation_status === 'warning' || $connection->validation_status === 'invalid' ? 'error' : '' }}">{{ $connection->validation_message }}</p>
            @endif
            @if(filled($connection->last_error))
            <p class="notice error">Last request error: {{ $connection->last_error }}</p>
            @endif
            @if($canMap && filled($connection->refresh_token) && $configured)
            <form method="POST" action="{{ route('marketing.analytics.validate', $connection->id) }}">@csrf
                <p class="analytics-kpi-compare">Asking Google to check this property shows which of the approved report fields it can answer, before an empty report has to explain itself.</p>
                <button class="button secondary">Check this property with Google</button>
            </form>
            @endif
            @if($canMap)
            <form method="POST" action="{{ route('marketing.analytics.mapping', $connection->id) }}" class="form-grid">@csrf @method('PUT')
                <div class="field wide"><label for="product-name-{{ $connection->id }}">Product name</label><input id="product-name-{{ $connection->id }}" name="product_name" maxlength="120" value="{{ old('product_name', $connection->product_name) }}" placeholder="mCini"></div>
                <div class="field wide"><label for="display-name-{{ $connection->id }}">Display name on reports</label><input id="display-name-{{ $connection->id }}" name="display_name" maxlength="120" value="{{ old('display_name', $connection->display_name) }}" placeholder="Website"></div>
                <div class="field"><label for="platform-{{ $connection->id }}">Platform</label><select id="platform-{{ $connection->id }}" name="platform"><option value="">Not mapped</option>@foreach($platforms as $key => $label)<option value="{{ $key }}" @selected($connection->platform === $key)>{{ $label }}</option>@endforeach</select></div>
                <div class="field"><label for="sync-frequency-{{ $connection->id }}">Sync frequency</label><select id="sync-frequency-{{ $connection->id }}" name="sync_frequency" required>@foreach($frequencies as $key => $label)<option value="{{ $key }}" @selected($connection->sync_frequency === $key)>{{ $label }}</option>@endforeach</select></div>
                <div class="field"><label for="business-owner-{{ $connection->id }}">Business owner</label><input id="business-owner-{{ $connection->id }}" name="business_owner" maxlength="120" value="{{ old('business_owner', $connection->business_owner) }}" placeholder="Marketing"></div>
                <div class="field"><label for="technical-owner-{{ $connection->id }}">Technical owner</label><input id="technical-owner-{{ $connection->id }}" name="technical_owner" maxlength="120" value="{{ old('technical_owner', $connection->technical_owner) }}" placeholder="Commercial Technical"></div>
                <div class="wide"><button class="button">Save mapping</button><p class="analytics-kpi-compare">On demand only means the scheduled command leaves this property alone; its figures are read when someone loads this menu.</p></div>
            </form>
            @else
            <dl class="mapping-facts">
                <div><dt>Product</dt><dd>{{ $connection->product_name ?: 'Not mapped' }}</dd></div>
                <div><dt>Display name</dt><dd>{{ $connection->display_name ?: 'Not set' }}</dd></div>
                <div><dt>Platform</dt><dd>{{ $platforms[$connection->platform] ?? 'Not mapped' }}</dd></div>
                <div><dt>Business owner</dt><dd>{{ $connection->business_owner ?: 'Not assigned' }}</dd></div>
                <div><dt>Technical owner</dt><dd>{{ $connection->technical_owner ?: 'Not assigned' }}</dd></div>
            </dl>
            @endif
        </article>
        @endforeach
    </div>
    <p class="muted">Google Analytics keeps processing the newest days, so the most recent stored figures may still change slightly. A property that has no connected Google account is listed here but contributes no figures until it is connected in Integration &amp; API Management → Connector settings.</p>
</section>
@endif
</x-layouts.app>
