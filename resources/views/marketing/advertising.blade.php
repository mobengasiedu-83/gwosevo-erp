<x-layouts.app>
<div class="page-heading">
    <div>
        <p class="eyebrow">Marketing &amp; Digital Analytics / Module 10</p>
        <h1>Advertising</h1>
        <p class="muted">Read-only Google Ads and Meta Ads performance for the advertising accounts mapped to this organization. The ERP stores the provider's own daily figures at three separate grains — campaign, ad group/ad set and ad — and never adds one grain to another, so a campaign total is not double counted by its ad groups. Costs stay in the account's own currency; a consolidated figure is shown only when every amount could be converted with an exchange rate Finance approved for that day. Nothing here creates a campaign, changes a budget, publishes an ad or sends a conversion back to a provider.</p>
    </div>
    @if($canManage && $accounts->isNotEmpty())
    <form method="POST" action="{{ route('marketing.advertising.sync') }}">@csrf
        <button class="workspace-action workspace-action--primary">Load latest settled {{ $windowDays }}-day figures</button>
    </form>
    @endif
</div>

@if($accounts->isEmpty())
<section class="card">
    <div class="empty-state is-wide">
        <h3>No advertising account reports into this page yet</h3>
        @if($unmapped->isNotEmpty())
        <p>{{ $unmapped->count() }} Google Ads or Meta Ads connection(s) are saved in Integration &amp; API Management but are not mapped for reporting. @if($canManage)Choose one below and add it to advertising reporting.@else Ask a user with the advertising mapping permission to add it.@endif</p>
        @else
        <p>A role with the Advertising connector manage permission adds a Google Ads or Meta Ads account with its read-only credentials in Integration &amp; API Management → <strong>Connector settings</strong> → Advertising. The credentials are stored encrypted, and this page then reads the account's campaigns without ever changing them.</p>
        @can('integrations.view')
        <p><a class="button secondary" href="{{ route('integrations.sections', ['section' => 'connectors']) }}">Open connector settings</a></p>
        @endcan
        @endif
    </div>
</section>
@endif

@if($accounts->isNotEmpty())
@if(! $canViewCost)
<p class="notice">Spend, CPC, CPM, CPA, ROAS and conversion value are hidden because your role does not hold <strong>ads.cost.view</strong>. Impressions, clicks, CTR and the campaigns behind them are still shown. Ask an Administrator to grant the cost permission through Administration → Roles &amp; Permissions.</p>
@endif

@if($disabledAccounts->isNotEmpty())
<p class="notice">{{ $disabledAccounts->count() }} mapped account(s) are disabled and excluded from these figures. Their stored facts are kept. Re-enable the account to report it again.</p>
@endif

@if($summary['consolidation']['missing'] !== [])
<p class="notice">No approved exchange rate covers {{ implode(', ', $summary['consolidation']['missing']) }} in the reported window, so a consolidated spend figure is unavailable. Each account still shows its own native currency amount. A role with the advertising mapping permission can save the approved rate below.</p>
@endif

@foreach($accountRows as $row)
@if($row['error'])
<p class="notice">{{ $row['label'] }}: {{ $row['error'] }} Stored figures from the last successful read are still shown.</p>
@endif
@endforeach

<nav class="admin-tabs" aria-label="Advertising reports">
    @foreach(['overview' => 'Overview', 'campaigns' => 'Campaigns', 'ad_groups' => 'Ad groups / ad sets', 'ads' => 'Ads', 'spend' => 'Spend', 'roas' => 'ROAS'] as $key => $label)
    <a href="{{ route('marketing.advertising.index', ['report' => $key]) }}" @if($report === $key) aria-current="page" @endif><span>{{ $label }}</span></a>
    @endforeach
</nav>

@if($report === 'overview')
<section class="analytics-kpi-grid" data-reveal>
    @foreach($summary['tiles'] as $tile)
    <article class="analytics-kpi">
        <span>{{ $tile['label'] }}</span>
        <strong>{{ $tile['display'] }}</strong>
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
            <h2>Reported window</h2>
            <p>
                @if($period)
                {{ $period['start'] }} to {{ $period['end'] }} at the <strong>{{ str_replace('_', ' ', $level) }}</strong> grain · {{ $summary['rows'] }} row(s) stored
                @if($period['has_previous']) · compared with {{ $period['previous_start'] }} to {{ $period['previous_end'] }} @endif
                @else
                No advertising figures are stored yet
                @endif
            </p>
        </div>
    </div>
    @if($period === null)
    <p class="notice">No figures are stored for {{ $accounts->count() }} mapped account(s) yet. @if($canManage)Use “Load latest settled {{ $windowDays }}-day figures” above to request the first read-only window.@else Ask a user with the advertising mapping permission to load the window.@endif Both providers restate their last day or two, so the window ends {{ $lagDays }} day(s) ago.</p>
    @else
    <p class="muted">Totals are stored provider figures for the whole window. CTR, CPC, CPM, CPA and ROAS are computed from the two figures shown and read as <strong>N/A</strong> when a denominator is zero, because a rate over no clicks or no conversions is not a real result. Platform-reported conversions are each provider's own attribution; they are never added across Google Ads and Meta Ads as if they were unique sales.</p>
    @endif
</section>

@php
    $points = is_array($daily) ? $daily : [];
    $metric = $canViewCost ? 'spend' : 'clicks';
    $values = array_map(fn ($point) => (float) ($point[$metric] ?? 0), $points);
    $peak = max(1.0, $values === [] ? 0.0 : max($values));
    $chartWidth = 640;
    $chartHeight = 180;
    $chartPad = 14;
    $slot = $points === [] ? 0 : ($chartWidth - $chartPad * 2) / count($points);
    $barWidth = max(2, $slot * 0.62);
@endphp
@if(count($points) > 1)
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Daily {{ $metric }}</h2>
            <p>{{ $points[0]['date'] }} to {{ $points[count($points) - 1]['date'] }}, highest day {{ number_format($peak, $metric === 'spend' ? 2 : 0) }}. {{ $canViewCost ? 'Native currency totals per day; a mixed-currency day is charted from its converted amount.' : 'Clicks per day, because spend needs the ads.cost.view permission.' }}</p>
        </div>
    </div>
    <div class="analytics-chart">
        <svg viewBox="0 0 {{ $chartWidth }} {{ $chartHeight }}" role="img" aria-label="Daily {{ $metric }} from {{ $points[0]['date'] }} to {{ $points[count($points) - 1]['date'] }}.">
            <line x1="{{ $chartPad }}" x2="{{ $chartWidth - $chartPad }}" y1="{{ $chartHeight - 18 }}" y2="{{ $chartHeight - 18 }}" stroke="#e6e2ea" stroke-width="1"/>
            @foreach($points as $index => $point)
            @php
                $value = (float) ($point[$metric] ?? 0);
                $barHeight = max(1, (int) round($value / $peak * ($chartHeight - 42)));
                $x = $chartPad + $index * $slot + ($slot - $barWidth) / 2;
            @endphp
            <rect x="{{ round($x, 1) }}" y="{{ $chartHeight - 18 - $barHeight }}" width="{{ round($barWidth, 1) }}" height="{{ $barHeight }}" rx="2" fill="#449e37" opacity=".78">
                <title>{{ $point['date'] }}: {{ number_format($value, $metric === 'spend' ? 2 : 0) }}</title>
            </rect>
            @endforeach
            <text x="{{ $chartPad }}" y="{{ $chartHeight - 4 }}" font-size="10" fill="#847890">{{ $points[0]['date'] }}</text>
            <text x="{{ $chartWidth - $chartPad }}" y="{{ $chartHeight - 4 }}" text-anchor="end" font-size="10" fill="#847890">{{ $points[count($points) - 1]['date'] }}</text>
        </svg>
    </div>
</section>
@endif
@endif

@if($board !== null && in_array($report, ['campaigns', 'ad_groups', 'ads'], true))
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>{{ ['campaigns' => 'Campaigns', 'ad_groups' => 'Ad groups / ad sets', 'ads' => 'Ads'][$report] }}</h2>
            <p>One row per {{ str_replace('_', ' ', $level) }} for the reported window, with the change against the window before it. This grain only: a campaign row is never added to its ad groups, because both are the provider's own figures and adding them would count the same money twice.</p>
        </div>
        @if($period)
        <p class="muted">{{ $board->total() }} row(s) in this grain</p>
        @endif
    </div>
    @if($board->isEmpty())
    <p class="notice">No {{ str_replace('_', ' ', $level) }} rows are stored for the reported window. @if($canManage)Load the latest settled figures to request them.@else Ask a user with the advertising mapping permission to load them.@endif</p>
    @else
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>{{ str_replace('_', ' ', ucfirst($level)) }}</th>
                    <th>Provider</th>
                    @if($canViewCost)<th>Spend</th>@endif
                    <th>Impressions</th>
                    <th>Clicks</th>
                    <th>CTR</th>
                    @if($canViewCost)<th>CPC</th><th>CPM</th>@endif
                    <th>Conversions</th>
                    @if($canViewCost)<th>CPA</th><th>Value</th><th>ROAS</th>@endif
                    <th>Change</th>
                </tr>
            </thead>
            <tbody>
                @foreach($board as $row)
                <tr>
                    <td>
                        <strong>{{ $row['entity'] }}</strong><br>
                        <span class="muted">{{ $row['external_id'] }}{{ $row['parent'] ? ' · parent '.$row['parent'] : '' }}{{ $row['action_type'] ? ' · '.$row['action_type'] : '' }}</span>
                    </td>
                    <td>{{ $row['currency'] ?: 'not reported' }}</td>
                    @if($canViewCost)<td>{{ $row['spend'] === null ? '—' : number_format($row['spend'], 2) }}</td>@endif
                    <td>{{ number_format($row['impressions']) }}</td>
                    <td>{{ number_format($row['clicks']) }}</td>
                    <td>{{ $row['ctr'] === null ? 'N/A' : number_format($row['ctr'], 2).' %' }}</td>
                    @if($canViewCost)
                    <td>{{ $row['cpc'] === null ? 'N/A' : number_format($row['cpc'], 2) }}</td>
                    <td>{{ $row['cpm'] === null ? 'N/A' : number_format($row['cpm'], 2) }}</td>
                    @endif
                    <td>{{ number_format($row['conversions'], 2) }}</td>
                    @if($canViewCost)
                    <td>{{ $row['cpa'] === null ? 'N/A' : number_format($row['cpa'], 2) }}</td>
                    <td>{{ $row['conversion_value'] === null ? '—' : number_format($row['conversion_value'], 2) }}</td>
                    <td>{{ $row['roas'] === null ? 'N/A' : number_format($row['roas'], 2).' ×' }}</td>
                    @endif
                    <td>
                        @if($row['has_previous'] && $row['clicks_change'] !== null)
                        {{ $row['clicks_change'] > 0 ? '+' : '' }}{{ number_format($row['clicks_change'], 1) }} % clicks
                        @else
                        <span class="muted">No previous window</span>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $board->links() }}</div>
    @endif
</section>
@endif

@if($report === 'spend')
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Spend by day</h2>
            <p>Native provider spend per day, plus the converted amount where an approved rate covers the account currency and day. A missing rate leaves the converted column empty instead of inventing a figure.</p>
        </div>
    </div>
    @if(! $canViewCost)
    <p class="notice">Spend needs the <strong>ads.cost.view</strong> permission. Ask an Administrator to grant it through Administration → Roles &amp; Permissions.</p>
    @elseif($daily === [])
    <p class="notice">No daily spend is stored for the reported window yet.</p>
    @else
    <div class="table-wrap">
        <table>
            <thead><tr><th>Date</th><th>Impressions</th><th>Clicks</th><th>Spend</th></tr></thead>
            <tbody>
                @foreach($daily as $point)
                <tr>
                    <td>{{ $point['date'] }}</td>
                    <td>{{ number_format($point['impressions']) }}</td>
                    <td>{{ number_format($point['clicks']) }}</td>
                    <td>{{ $point['spend'] === null ? 'Not convertible' : number_format($point['spend'], 2) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</section>
@endif

@if($report === 'roas')
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Platform-reported ROAS</h2>
            <p>Conversion value divided by spend at the campaign grain, using each provider's own attribution window and action type. A provider's conversion value is not audited revenue: Google Ads and Meta Ads count different events over different windows, so their values are never added as if they were the same sales.</p>
        </div>
    </div>
    @if(! $canViewCost)
    <p class="notice">ROAS needs the <strong>ads.cost.view</strong> permission, because it divides conversion value by spend.</p>
    @elseif($board === null || $board->isEmpty())
    <p class="notice">No campaign figures are stored for the reported window yet.</p>
    @else
    <div class="table-wrap">
        <table>
            <thead><tr><th>Campaign</th><th>Currency</th><th>Action type</th><th>Spend</th><th>Conversion value</th><th>ROAS</th></tr></thead>
            <tbody>
                @foreach($board as $row)
                <tr>
                    <td><strong>{{ $row['entity'] }}</strong><br><span class="muted">{{ $row['external_id'] }}</span></td>
                    <td>{{ $row['currency'] ?: 'not reported' }}</td>
                    <td>{{ $row['action_type'] ?: '—' }}</td>
                    <td>{{ $row['spend'] === null ? '—' : number_format($row['spend'], 2) }}</td>
                    <td>{{ $row['conversion_value'] === null ? '—' : number_format($row['conversion_value'], 2) }}</td>
                    <td>{{ $row['roas'] === null ? 'N/A' : number_format($row['roas'], 2).' ×' }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $board->links() }}</div>
    @endif
</section>
@endif

<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Connected advertising accounts</h2>
            <p>One row per mapped account with the currency, timezone and attribution window its figures are stored under, and when they were last read. A failing account keeps its earlier figures and shows the provider error here.</p>
        </div>
    </div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Account</th><th>Provider</th><th>Product</th><th>Currency / timezone</th><th>Attribution</th><th>Stored rows</th><th>Last read</th><th>Status</th></tr></thead>
            <tbody>
                @foreach($accountRows as $row)
                <tr>
                    <td><strong>{{ $row['label'] }}</strong><br><span class="muted">{{ $row['identifier'] }}</span></td>
                    <td>{{ $row['provider_label'] }}</td>
                    <td>{{ $row['product'] ?: '—' }}</td>
                    <td>{{ $row['currency'] ?: 'not read yet' }}{{ $row['timezone'] ? ' · '.$row['timezone'] : '' }}</td>
                    <td>{{ str_replace(['_', '+'], [' ', ' + '], $row['attribution']) }}</td>
                    <td>
                        @if($row['facts'] > 0)
                        {{ number_format($row['facts']) }} fact(s)<br>
                        <span class="muted">{{ collect($row['levels'])->map(fn ($count, $level) => str_replace('_', ' ', $level).' '.$count)->implode(' · ') }}</span>
                        @else
                        <span class="muted">No figures stored yet</span>
                        @endif
                    </td>
                    <td>{{ $row['last_synced_at']?->format('Y-m-d H:i') ?? 'never' }}</td>
                    <td>
                        @if(! $row['active'])
                        <span class="status-badge">Disabled</span>
                        @elseif($row['error'])
                        <span class="status-badge">Failing</span><br><span class="muted">{{ $row['error'] }}</span>
                        @elseif($row['last_synced_at'])
                        <span class="status-badge">Current</span>
                        @else
                        <span class="status-badge">Awaiting first load</span>
                        @endif
                        @if($row['missing_fx'] !== [])
                        <br><span class="muted">No rate for {{ implode(', ', $row['missing_fx']) }}</span>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

@endif

@if($canManage && ($unmapped->isNotEmpty() || $accounts->isNotEmpty()))
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Reporting mapping</h2>
            <p>A mapping adds the saved connector account to this page and records the product it belongs to and the attribution window its conversions are read with. The credentials stay on the connector connection in Module 21, so no token is entered twice. Changing a Meta window changes the meaning of a conversion, so it is named explicitly instead of assumed.</p>
        </div>
    </div>

    @php($providerNames = ['google_ads' => 'Google Ads', 'meta_ads' => 'Meta Ads'])

    @if($unmapped->isEmpty())
    <p class="muted">Every saved Google Ads and Meta Ads connection is already part of advertising reporting.</p>
    @else
    <h3>Saved connections not yet mapped</h3>
    <div class="content-grid">
        @foreach($unmapped as $connection)
        <form method="POST" action="{{ route('marketing.advertising.accounts.save') }}" class="card" style="padding:16px">
            @csrf
            @method('PUT')
            <input type="hidden" name="connection" value="{{ $connection->id }}">
            <p><strong>{{ $connection->label ?: $connection->account_identifier }}</strong><br>
                <span class="muted">{{ $providerNames[$connection->provider] ?? $connection->provider }} · {{ $connection->account_identifier }}{{ $connection->is_active ? '' : ' · disabled' }}</span></p>
            <div class="form-grid">
                <label>Product<input name="product_name" maxlength="120" placeholder="Optional product"></label>
                <label>Attribution window
                    <select name="attribution_window">
                        @foreach(\App\Models\AdAccount::attributionOptions((string) $connection->provider) as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <button class="button button-small">Add to reporting</button>
        </form>
        @endforeach
    </div>
    @endif

    @if($accounts->isNotEmpty())
    <h3>Mapped accounts</h3>
    <div class="content-grid">
        @foreach($accounts as $account)
        <form method="POST" action="{{ route('marketing.advertising.accounts.save') }}" class="card" style="padding:16px">
            @csrf
            @method('PUT')
            <input type="hidden" name="connection" value="{{ $account->marketing_platform_connection_id }}">
            <p><strong>{{ $account->displayName() }}</strong><br>
                <span class="muted">{{ $providerNames[$account->provider] ?? $account->provider }}</span></p>
            <div class="form-grid">
                <label>Product<input name="product_name" maxlength="120" value="{{ $account->product_name }}" placeholder="Optional product"></label>
                <label>Attribution window
                    <select name="attribution_window">
                        @foreach(\App\Models\AdAccount::attributionOptions((string) $account->provider) as $value => $label)
                        <option value="{{ $value }}" @selected($account->attribution_window === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <button class="button button-small">Save mapping</button>
        </form>
        @endforeach
    </div>
    @endif
</section>
@endif

@if($canManage && $canViewCost)
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Approved exchange rates</h2>
            <p>Spend is stored in the account's own currency. A consolidated figure uses the newest rate Finance approved for that currency on or before the day the cost was incurred, and the rate, its date and its source are kept with each converted row. A currency with no approved rate leaves the consolidated figure unavailable rather than filled with a guess.</p>
        </div>
    </div>
    <form method="POST" action="{{ route('marketing.advertising.fx-rates.store') }}" class="form-grid">
        @csrf
        <label>Reporting currency<input name="base_currency" value="{{ $baseCurrency }}" maxlength="3" required></label>
        <label>Account currency<input name="quote_currency" maxlength="3" placeholder="USD" required></label>
        <label>Rate date<input type="date" name="rate_date" value="{{ now()->toDateString() }}" required></label>
        <label>Rate (1 account currency = ? reporting currency)<input type="number" name="rate" step="0.00000001" min="0.00000001" required></label>
        <label>Source<input name="source" maxlength="60" placeholder="Finance approved"></label>
        <div><button class="button button-small">Save rate</button></div>
    </form>
    @if($rates->isNotEmpty())
    <div class="table-wrap" style="margin-top:18px">
        <table>
            <thead><tr><th>Date</th><th>Pair</th><th>Rate</th><th>Source</th></tr></thead>
            <tbody>
                @foreach($rates as $rate)
                <tr>
                    <td>{{ $rate->rate_date->toDateString() }}</td>
                    <td>1 {{ $rate->quote_currency }} = {{ rtrim(rtrim(number_format((float) $rate->rate, 8, '.', ''), '0'), '.') }} {{ $rate->base_currency }}</td>
                    <td>{{ number_format((float) $rate->rate, 6) }}</td>
                    <td>{{ $rate->source }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @else
    <p class="muted">No approved rate is stored yet. An account that reports in {{ $baseCurrency }} needs none; any other currency stays native until its rate is saved.</p>
    @endif
</section>
@endif

<p class="muted">This page is read-only towards every provider: it loads campaigns, ad groups/ad sets and ads with read-only credentials, and no request can create, pause, edit, budget or publish anything. Google Ads is read with GAQL and Meta with the Marketing API Insights endpoint, both pinned to a documented API version.</p>
</x-layouts.app>

