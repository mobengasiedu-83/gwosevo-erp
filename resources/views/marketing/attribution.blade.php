<x-layouts.app>
<div class="page-heading">
    <div>
        <p class="eyebrow">Marketing &amp; Digital Analytics / Module 10</p>
        <h1>Attribution</h1>
        <p class="muted">Which arrival earned a deal, and what Finance actually billed for it. The funnel starts from the leads captured in the period, so every stage below counts that same cohort and the rates relate to one another. Sessions are an aggregate of the stored Google Analytics 4 daily totals and are never matched to a person. A deal with no stored touch stays in its own <strong>unknown</strong> bucket instead of being folded into a channel. Money keeps its own currency, and a consolidated figure appears only when Finance approved a rate for every amount in scope.</p>
    </div>
    @if($canManage)
    <form method="POST" action="{{ route('marketing.attribution.refresh') }}">@csrf
        <button class="workspace-action workspace-action--primary">Refresh from Finance</button>
    </form>
    @endif
</div>

@if($freshness['computed_at'] === null)
<p class="notice">No credit has been computed for <strong>{{ $modelLabel }}</strong> in this organization yet. A won deal is credited when it closes, and the scheduled <code>marketing:reconcile-attribution</code> run re-prices every closed deal from Finance's documents. @if($canManage)Use <strong>Refresh from Finance</strong> to queue a run now.@else Ask a user with <strong>marketing.attribution.manage</strong> to queue a run.@endif</p>
@elseif($freshness['stale'])
<p class="notice">The newest credit for <strong>{{ $modelLabel }}</strong> was computed {{ $freshness['hours'] }} hour(s) ago on {{ $freshness['computed_at'] }}, which is older than the {{ $staleAfterHours }}-hour freshness this board expects. Finance changes after a deal closes are picked up by the scheduled reconciliation run.</p>
@endif

<section class="card">
    <form method="GET" action="{{ route('marketing.attribution.index') }}" class="form-grid">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <label>From
            <input type="date" name="from" value="{{ $period['from'] }}">
        </label>
        <label>To
            <input type="date" name="to" value="{{ $period['to'] }}">
        </label>
        <label>Product
            <select name="product">
                <option value="">Every product</option>
                @foreach($products as $name)
                <option value="{{ $name }}" @selected($product === $name)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <button class="button secondary">Apply period</button>
    </form>
    <p class="muted">The default period is the last 28 days and one report covers at most 366 days. A product scope only counts a lead when a stored touch named that product, so a lead is never assigned to a product by guesswork. {{ $lookbackDays }} day(s) of arrivals before a lead was created may claim it; a later visit cannot.</p>
</section>

<nav class="admin-tabs" aria-label="Attribution reports">
    @foreach(['funnel' => 'Funnel', 'credits' => 'Credit by model', 'reconciliation' => 'Finance reconciliation'] as $key => $label)
    <a href="{{ route('marketing.attribution.index', array_merge(request()->query(), ['tab' => $key, 'page' => null])) }}" @if($tab === $key) aria-current="page" @endif><span>{{ $label }}</span></a>
    @endforeach
</nav>


@if($tab === 'funnel')
<section class="analytics-kpi-grid" data-reveal>
    @foreach($funnel['stages'] as $stage)
    <article class="analytics-kpi">
        <span>{{ $stage['label'] }}</span>
        <strong>{{ $stage['value'] === null ? '—' : number_format($stage['value']) }}</strong>
        <p class="analytics-kpi-compare">{{ $stage['note'] }}</p>
    </article>
    @endforeach
</section>

<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Step conversion</h2>
            <p>Each rate divides one stage of the cohort above by the stage before it. A zero denominator reads <strong>N/A</strong> because a rate over nothing is not a result. Sessions are the only aggregate stage: Google Analytics 4 cannot name the person behind them, so the session-to-lead rate is an order-of-magnitude ratio, not a matched journey.</p>
        </div>
    </div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Step</th><th>Rate</th></tr></thead>
            <tbody>
                @foreach(['session_to_lead' => 'Session → lead', 'lead_to_qualified' => 'Lead → qualified', 'qualified_to_opportunity' => 'Qualified → opportunity', 'opportunity_to_won' => 'Opportunity → won', 'lead_to_win' => 'Lead → won'] as $key => $label)
                <tr>
                    <td>{{ $label }}</td>
                    <td>{{ $funnel['rates'][$key] === null ? 'N/A' : number_format($funnel['rates'][$key] * 100, 1).' %' }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Money for this cohort</h2>
            <p>Revenue is Finance's own net amount for the won deals in the cohort, with any issued credit note subtracted; tax is never attributed. Spend is read at the campaign grain only, because the ad group and ad grains hold the same money again. Native amounts stay per currency and the consolidated figure uses the rates Finance approved for the base currency <strong>{{ $funnel['base_currency'] }}</strong>.</p>
        </div>
    </div>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Figure</th><th>Native amounts</th><th>Consolidated ({{ $funnel['base_currency'] }})</th></tr></thead>
            <tbody>
                <tr>
                    <td><strong>Advertising spend</strong><br><span class="muted">{{ $funnel['spend']['note'] }}</span></td>
                    <td>
                        @forelse($funnel['spend']['currencies'] as $currency => $amount)
                        {{ $currency }} {{ number_format($amount, 2) }}@if(! $loop->last)<br>@endif
                        @empty
                        —
                        @endforelse
                    </td>
                    <td>{{ $funnel['spend']['converted'] === null ? 'Unavailable' : number_format($funnel['spend']['converted'], 2) }}</td>
                </tr>
                <tr>
                    <td><strong>Won revenue</strong><br><span class="muted">{{ $funnel['revenue']['note'] }}</span></td>
                    <td>
                        @forelse($funnel['revenue']['currencies'] as $currency => $amount)
                        {{ $currency }} {{ number_format($amount, 2) }}@if(! $loop->last)<br>@endif
                        @empty
                        —
                        @endforelse
                    </td>
                    <td>{{ $funnel['revenue']['converted'] === null ? 'Unavailable' : number_format($funnel['revenue']['converted'], 2) }}</td>
                </tr>
                <tr>
                    <td><strong>Cost per lead</strong></td>
                    <td colspan="2">{{ $funnel['cost_per_lead'] === null ? 'N/A' : number_format($funnel['cost_per_lead'], 2).' '.$funnel['base_currency'] }}</td>
                </tr>
                <tr>
                    <td><strong>Cost per won deal</strong></td>
                    <td colspan="2">{{ $funnel['cost_per_win'] === null ? 'N/A' : number_format($funnel['cost_per_win'], 2).' '.$funnel['base_currency'] }}</td>
                </tr>
                <tr>
                    <td><strong>Return on investment</strong></td>
                    <td colspan="2">{{ $funnel['roi'] === null ? 'N/A' : number_format($funnel['roi'] * 100, 1).' %' }}</td>
                </tr>
            </tbody>
        </table>
    </div>
    <p class="muted">{{ $funnel['unattributed'] }} lead(s) in this cohort carry no stored marketing touch. Open pipeline for the cohort is {{ number_format($funnel['pipeline'], 2) }} in the deals' own currencies and is not revenue.</p>
</section>
@endif

@if($tab === 'credits')
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Credit by model</h2>
            <p>One model at a time. <strong>First touch</strong> keeps the earliest permitted arrival, while <strong>Last non-direct touch</strong> keeps the latest arrival that still carried marketing evidence and skips a direct visit. Two models are never added together, because that would credit the same deal twice. <strong>Booked</strong> is the issued invoice's net amount; <strong>collected</strong> is a posted payment's amount less the tax share it carried.</p>
        </div>
    </div>
    <p class="muted">
        Model:
        @foreach($models as $version => $includesDirect)
        <a href="{{ route('marketing.attribution.index', array_merge(request()->query(), ['tab' => 'credits', 'model' => $version, 'page' => null])) }}">{{ $version === $model ? '● ' : '' }}{{ config('erp.attribution.models.'.$version.'.label', $version) }}</a>@if(! $loop->last) · @endif
        @endforeach
        <br>
        Basis:
        @foreach($bases as $option)
        <a href="{{ route('marketing.attribution.index', array_merge(request()->query(), ['tab' => 'credits', 'basis' => $option, 'page' => null])) }}">{{ $option === $basis ? '● ' : '' }}{{ ucfirst($option) }}</a>@if(! $loop->last) · @endif
        @endforeach
    </p>

    <div class="analytics-kpi-grid">
        <article class="analytics-kpi">
            <span>Credited deals</span>
            <strong>{{ number_format($credits['summary']['deals']) }}</strong>
            <p class="analytics-kpi-compare">Won deals closed inside the period</p>
        </article>
        <article class="analytics-kpi">
            <span>Credited revenue</span>
            <strong>
                @forelse($credits['summary']['credited'] as $currency => $amount)
                {{ $currency }} {{ number_format($amount, 2) }}@if(! $loop->last)<br>@endif
                @empty
                —
                @endforelse
            </strong>
            <p class="analytics-kpi-compare">Net of tax and issued credit notes</p>
        </article>
        <article class="analytics-kpi">
            <span>Unknown</span>
            <strong>
                @forelse($credits['summary']['unknown'] as $currency => $amount)
                {{ $currency }} {{ number_format($amount, 2) }}@if(! $loop->last)<br>@endif
                @empty
                —
                @endforelse
            </strong>
            <p class="analytics-kpi-compare">{{ $credits['summary']['unknown_deals'] }} deal(s) with no stored touch</p>
        </article>
    </div>

    @if($credits['rows'] === [])
    <p class="notice">No deal was credited for <strong>{{ $modelLabel }}</strong> on the {{ $basis }} basis in this period. A won deal is credited when it closes; check the period, the product scope and whether Finance has issued an invoice for the deal.</p>
    @else
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Deal</th>
                    <th>Lead</th>
                    <th>Closed</th>
                    <th>Source</th>
                    <th>Medium</th>
                    <th>Campaign</th>
                    <th>Content / term</th>
                    <th>Position</th>
                    <th>Touch captured</th>
                    <th>Consent</th>
                    <th>Revenue</th>
                </tr>
            </thead>
            <tbody>
                @foreach($credits['rows'] as $row)
                <tr>
                    <td>
                        <strong>{{ $row['deal'] }}</strong><br>
                        <span class="muted">{{ $row['name'] }}</span>{{ $row['product'] ? ' · '.$row['product'] : '' }}
                    </td>
                    <td>{{ $row['lead'] ?: '—' }}</td>
                    <td>{{ $row['closed_at'] ?: '—' }}</td>
                    @if($row['unknown'])
                    <td colspan="6"><strong>Unknown</strong> — no stored touch claimed this deal</td>
                    @else
                    <td>{{ $row['source'] ?: 'direct' }}</td>
                    <td>{{ $row['medium'] ?: '—' }}</td>
                    <td>{{ $row['campaign'] ?: '—' }}</td>
                    <td>{{ $row['content'] ?: '—' }}{{ $row['term'] ? ' / '.$row['term'] : '' }}</td>
                    <td>{{ $row['position'] ?: '—' }}<br><span class="muted">{{ $row['intake'] }}</span></td>
                    <td>{{ $row['touch_at'] ?: '—' }}</td>
                    @endif
                    <td>{{ $row['consent'] }}</td>
                    <td>{{ $row['revenue'] === null || $row['currency'] === null ? 'No Finance amount' : $row['currency'].' '.number_format($row['revenue'], 2) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $rows->links() }}</div>
    @endif
</section>
@endif


@if($tab === 'reconciliation')
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Finance reconciliation</h2>
            <p>Each row compares one model's credit with the Finance documents behind it, for one basis. <strong>Credited</strong> is what the attribution rows say the deal earned; <strong>Finance</strong> is the net amount in the revenue facts rebuilt from issued invoices, posted payments and issued credit notes. The variance is credited minus Finance, so a zero variance means the model spread exactly the money Finance recognises. Amounts are compared per currency and never converted to force a match.</p>
        </div>
    </div>
    @if($reconciliation === [])
    <p class="notice">No deal was credited in this period, so there is nothing to reconcile against Finance.</p>
    @else
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Model</th>
                    <th>Basis</th>
                    <th>Deals</th>
                    <th>Credited</th>
                    <th>Finance</th>
                    <th>Variance</th>
                    <th>Result</th>
                </tr>
            </thead>
            <tbody>
                @foreach($reconciliation as $row)
                <tr>
                    <td><strong>{{ $row['model_label'] }}</strong><br><span class="muted">{{ $row['model'] }}</span></td>
                    <td>{{ ucfirst($row['basis']) }}</td>
                    <td>{{ number_format($row['deals']) }}{{ $row['unknown_deals'] > 0 ? ' · '.$row['unknown_deals'].' unknown' : '' }}</td>
                    <td>
                        @forelse($row['credited'] as $currency => $amount)
                        {{ $currency }} {{ number_format($amount, 2) }}@if(! $loop->last)<br>@endif
                        @empty
                        —
                        @endforelse
                    </td>
                    <td>
                        @forelse($row['finance'] as $currency => $amount)
                        {{ $currency }} {{ number_format($amount, 2) }}@if(! $loop->last)<br>@endif
                        @empty
                        —
                        @endforelse
                    </td>
                    <td>
                        @forelse($row['variance'] as $currency => $amount)
                        {{ $currency }} {{ number_format($amount, 2) }}@if(! $loop->last)<br>@endif
                        @empty
                        —
                        @endforelse
                    </td>
                    <td>{{ $row['reconciled'] ? 'Reconciled' : 'Variance to review' }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="muted">A deal with no stored touch is counted in the <strong>unknown</strong> column and still carries its Finance amount, so the reconciliation covers every won deal rather than only the attributed ones. If a variance persists, confirm that the deal is linked to its invoice in Finance and then queue a refresh, because the figures here are read from stored facts rather than recomputed while the page loads.</p>
    @endif
</section>
@endif
</x-layouts.app>

