<x-layouts.app>
<div class="page-heading">
    <div>
        <p class="eyebrow">Marketing &amp; Digital Analytics / Module 10</p>
        <h1>Website &amp; app analytics</h1>
        <p class="muted">Read-only Google Analytics 4 figures for this organization. The ERP asks Google for aggregate totals, channel groups and daily counts only. It never sends ERP data to Google Analytics, never requests visitor-level identifiers, and stores nothing that identifies an individual visitor.</p>
    </div>
    @if($canManage && $connections->where('is_active', true)->isNotEmpty())
    <form method="POST" action="{{ route('marketing.analytics.sync') }}">@csrf
        @if($selected)<input type="hidden" name="connection" value="{{ $selected->id }}">@endif
        <button class="workspace-action workspace-action--primary">Load latest 28-day figures</button>
    </form>
    @endif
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

@if($connections->count() > 1)
<section class="card">
    <div class="section-heading">
        <div>
            <h2>Connected properties</h2>
            <p>Reports cover the last 28 complete days (up to yesterday).</p>
        </div>
        <form method="GET" action="{{ route('marketing.analytics.index') }}">
            <label class="sr-only" for="analytics-connection">Product / property</label>
            <select id="analytics-connection" name="connection" onchange="this.form.submit()">
                <option value="">All connected properties</option>
                @foreach($connections->where('is_active', true) as $connection)
                <option value="{{ $connection->id }}" @selected($selected?->id === $connection->id)>{{ $connection->product_name ?: 'GA4 Property '.$connection->property_id }}</option>
                @endforeach
            </select>
            <noscript><button class="button secondary">Apply filter</button></noscript>
        </form>
    </div>
</section>
@endif

<section class="analytics-kpi-grid" data-reveal>
    @foreach(['sessions' => 'Sessions', 'active_users' => 'Active users', 'conversions' => 'Key events'] as $metric => $label)
    @php
        $change = $summary['changes'][$metric];
        $deltaClass = $change === null ? '' : ($change > 0 ? 'is-up' : ($change < 0 ? 'is-down' : 'is-flat'));
        $arrow = $change === null ? '' : ($change > 0 ? '↑' : ($change < 0 ? '↓' : '→'));
    @endphp
    <article class="analytics-kpi">
        <span>{{ $label }}</span>
        <strong data-countup="{{ (int) $summary['totals'][$metric] }}">{{ number_format($summary['totals'][$metric]) }}</strong>
        @if($change === null)
        <p class="analytics-kpi-compare">No comparable previous period · previous 28 days {{ number_format($summary['previous'][$metric]) }}</p>
        @else
        <p class="analytics-kpi-delta {{ $deltaClass }}"><span aria-hidden="true">{{ $arrow }}</span>{{ $change > 0 ? '+' : '' }}{{ $change }}%</p>
        <p class="analytics-kpi-compare">against {{ number_format($summary['previous'][$metric]) }} in the previous 28 days</p>
        @endif
    </article>
    @endforeach
</section>

@if(count($summary['trend']) > 1)
@php
    $trendPoints = array_values($summary['trend']);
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
            'date' => $point['date'],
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
    <div class="analytics-chart" id="analytics-sessions-chart" data-line-chart data-average="{{ $average }}" tabindex="0" role="group" aria-label="Daily sessions chart. Hover a day or use the left and right arrow keys to read its figures.">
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
        <g data-point data-index="{{ $index }}" data-x="{{ $point['x'] }}" data-y="{{ $point['y'] }}" data-date="{{ $point['date'] }}" data-sessions="{{ $point['sessions'] }}" data-users="{{ $point['active_users'] }}">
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

@php
    $channelPalette = ['#449e37', '#4285f4', '#e0b326', '#ba1826', '#7a5cc4', '#2f9e8f', '#8a6b3f', '#c9c3cf'];
    $sessionTotal = (int) $summary['totals']['sessions'];
    $channelRows = [];
    $channelCursor = 0.0;
    foreach ($summary['channels'] as $index => $channel) {
        $share = $sessionTotal > 0 ? $channel['sessions'] / $sessionTotal * 100 : 0;
        // The ring is drawn with stroke segments, so each row keeps its own arc and start offset.
        $channelRows[] = [
            'label' => $channel['channel'],
            'colour' => $channelPalette[$index % count($channelPalette)],
            'sessions' => (int) $channel['sessions'],
            'share' => round($share, 1),
            'arc' => round(max($share - 0.7, 0.4), 2),
            'offset' => round($channelCursor + 0.35, 2),
            'active_users' => (int) $channel['active_users'],
            'conversions' => (int) $channel['conversions'],
        ];
        $channelCursor += $share;
    }
    $channelLabel = collect($channelRows)->map(fn ($row) => $row['label'].' '.$row['share'].'%')->implode(', ');
@endphp
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Traffic acquisition by channel</h2>
            <p>GA4 default channel group for the last 28 complete days.</p>
        </div>
        <p class="analytics-kpi-compare">{{ $summary['captured_at'] ? 'Stored snapshot from '.$summary['captured_at']->format('Y-m-d H:i') : 'No snapshot stored yet' }}</p>
    </div>
    @if($summary['channels'] === [])
    <p class="muted">No channel data is stored yet. {{ $canManage ? 'Use “Load latest 28-day figures” to request the report from Google Analytics.' : 'A user with marketing.analytics.manage can request the read-only report from Google Analytics.' }}</p>
    @else
    <div class="analytics-chart-grid">
        <div class="marketing-donut is-interactive" data-donut="channels" role="img" aria-label="Sessions by channel group — {{ $channelLabel }}">
            <svg class="marketing-donut-svg" viewBox="0 0 168 168" aria-hidden="true" focusable="false">
                <g>
                    @foreach($channelRows as $index => $row)
                    <circle class="marketing-donut-segment" data-segment="{{ $index }}" cx="84" cy="84" r="71" pathLength="100" stroke="{{ $row['colour'] }}" stroke-dasharray="{{ $row['arc'] }} {{ round(100 - $row['arc'], 2) }}" stroke-dashoffset="-{{ $row['offset'] }}"/>
                    @endforeach
                </g>
            </svg>
            <span class="marketing-donut-hole"><strong data-donut-value>{{ number_format($sessionTotal) }}</strong><small data-donut-label>sessions</small></span>
        </div>
        <ul class="analytics-bar-list">
            @foreach($channelRows as $index => $row)
            <li data-channel-index="{{ $index }}" data-channel-value="{{ number_format($row['sessions']) }}" data-channel-label="{{ $row['label'] }}" style="--bar-index: {{ $index }}">
                <span>{{ $row['label'] }}</span>
                <span class="analytics-bar-track"><span style="width: {{ $row['share'] }}%; background: {{ $row['colour'] }}"></span></span>
                <small>{{ number_format($row['sessions']) }} sessions · {{ $row['share'] }}%</small>
            </li>
            @endforeach
        </ul>
    </div>

    <h3 class="mt-6">Channel detail</h3>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Channel group</th><th>Sessions</th><th>Share</th><th>Active users</th><th>Key events</th></tr></thead>
            <tbody>
                @foreach($channelRows as $index => $row)
                <tr data-channel-index="{{ $index }}">
                    <td>{{ $row['label'] }}</td>
                    <td>{{ number_format($row['sessions']) }}</td>
                    <td>{{ $row['share'] }}%</td>
                    <td>{{ number_format($row['active_users']) }}</td>
                    <td>{{ number_format($row['conversions']) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</section>

@php
    $productScale = max(1, (int) collect($summary['products'])->max('sessions'));
@endphp
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Performance by product</h2>
            <p>Each row is one enabled GA4 property connection; disabled connections are excluded. Sessions are summed across properties, so overlapping users are not de-duplicated.</p>
        </div>
    </div>
    @if($summary['products'] !== [])
    <ul class="marketing-bar-list">
        @foreach($summary['products'] as $product)
        <li style="--bar-index: {{ $loop->index }}">
            <div class="marketing-bar-head"><strong>{{ $product['name'] }}</strong><small>{{ number_format($product['sessions']) }} sessions · {{ number_format($product['active_users']) }} active users · {{ number_format($product['conversions']) }} key events</small></div>
            <div class="marketing-bar-track"><span class="marketing-bar-fill" style="width: {{ $product['sessions'] > 0 ? round($product['sessions'] / $productScale * 100, 1) : 0 }}%"></span></div>
        </li>
        @endforeach
    </ul>
    <h3 class="mt-6">Product detail</h3>
    @endif
    <div class="table-wrap">
        <table>
            <thead><tr><th>Product</th><th>Platform</th><th>Sessions</th><th>Active users</th><th>Key events</th><th>Sync</th><th>Latest snapshot</th><th>Google</th></tr></thead>
            <tbody>
                @foreach($summary['products'] as $product)
                <tr>
                    <td><span class="font-semibold">{{ $product['name'] }}</span><small>Property {{ $product['property_id'] }}</small></td>
                    <td>{{ $product['platform'] ?: 'Not mapped' }}</td>
                    <td>{{ number_format($product['sessions']) }}</td>
                    <td>{{ number_format($product['active_users']) }}</td>
                    <td>{{ number_format($product['conversions']) }}</td>
                    <td>{{ $product['sync_frequency'] }}<small>{{ $product['connected'] ? 'Google account connected' : 'Google account not connected' }}</small></td>
                    <td>{{ $product['captured_at']?->format('Y-m-d H:i') ?: '—' }}</td>
                    <td><a rel="noopener" target="_blank" href="https://analytics.google.com/analytics/web/#/p{{ $product['property_id'] }}/reports/intelligenthome">Open</a></td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Property mapping and sync settings</h2>
            <p>Map each GA4 property to the product it measures so business users select a product name instead of a property ID. Scheduling only decides when the ERP stores a new read-only snapshot; it never changes anything in Google Analytics.</p>
        </div>
    </div>
    <div class="content-grid">
        @foreach($connections as $connection)
        <article class="card">
            <h3>GA4 Property {{ $connection->property_id }}</h3>
            <p class="muted">{{ $connection->is_active ? 'Enabled' : 'Disabled' }} · {{ filled($connection->refresh_token) ? 'Connected' : 'Google account not connected' }} · Last report: {{ $connection->last_reported_at?->format('Y-m-d H:i') ?: 'not run yet' }} · Last snapshot: {{ $connection->last_synced_at?->format('Y-m-d H:i') ?: 'not stored yet' }}</p>
            @if(! $connection->is_active)
            <p class="notice">This connection is disabled, so it is excluded from the dashboard totals and from scheduled snapshots. Enable it in Integration &amp; API Management → Connector settings to resume reporting.</p>
            @endif
            @if(filled($connection->last_error))
            <p class="notice error">Last request error: {{ $connection->last_error }}</p>
            @endif
            @if($canManage)
            <form method="POST" action="{{ route('marketing.analytics.mapping', $connection->id) }}" class="form-grid">@csrf @method('PUT')
                <div class="field wide"><label for="product-name-{{ $connection->id }}">Product name</label><input id="product-name-{{ $connection->id }}" name="product_name" maxlength="120" value="{{ old('product_name', $connection->product_name) }}" placeholder="mCini"></div>
                <div class="field"><label for="platform-{{ $connection->id }}">Platform</label><select id="platform-{{ $connection->id }}" name="platform"><option value="">Not mapped</option>@foreach($platforms as $key => $label)<option value="{{ $key }}" @selected($connection->platform === $key)>{{ $label }}</option>@endforeach</select></div>
                <div class="field"><label for="sync-frequency-{{ $connection->id }}">Sync frequency</label><select id="sync-frequency-{{ $connection->id }}" name="sync_frequency" required>@foreach($frequencies as $key => $label)<option value="{{ $key }}" @selected($connection->sync_frequency === $key)>{{ $label }}</option>@endforeach</select></div>
                <div class="field"><label for="business-owner-{{ $connection->id }}">Business owner</label><input id="business-owner-{{ $connection->id }}" name="business_owner" maxlength="120" value="{{ old('business_owner', $connection->business_owner) }}" placeholder="Marketing"></div>
                <div class="field"><label for="technical-owner-{{ $connection->id }}">Technical owner</label><input id="technical-owner-{{ $connection->id }}" name="technical_owner" maxlength="120" value="{{ old('technical_owner', $connection->technical_owner) }}" placeholder="Commercial Technical"></div>
                <div class="wide"><button class="button">Save mapping</button></div>
            </form>
            @else
            <dl class="mapping-facts">
                <div><dt>Product</dt><dd>{{ $connection->product_name ?: 'Not mapped' }}</dd></div>
                <div><dt>Platform</dt><dd>{{ $platforms[$connection->platform] ?? 'Not mapped' }}</dd></div>
                <div><dt>Business owner</dt><dd>{{ $connection->business_owner ?: 'Not assigned' }}</dd></div>
                <div><dt>Technical owner</dt><dd>{{ $connection->technical_owner ?: 'Not assigned' }}</dd></div>
                <div><dt>Sync</dt><dd>{{ $frequencies[$connection->sync_frequency] ?? 'On demand only' }}</dd></div>
            </dl>
            @endif
        </article>
        @endforeach
    </div>
    <p class="muted">Google Analytics processing delays mean the newest days may still change. Conversions and revenue attribution, advertising cost, and return on investment need additional advertising or finance integrations that this module does not include.</p>
</section>
@endif
</x-layouts.app>
