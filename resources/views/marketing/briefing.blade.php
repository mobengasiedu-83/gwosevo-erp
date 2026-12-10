<x-layouts.app>
@php
    $value = function (array $metric) use ($snapshot): string {
        if ($metric['value'] === null) {
            return '—';
        }
        return match ($metric['unit']) {
            'currency' => $metric['id'] === 'pipeline_amount'
                ? number_format((float) $metric['value'], 2)
                : $snapshot['base_currency'].' '.number_format((float) $metric['value'], 2),
            'ratio' => $metric['id'] === 'platform_roas'
                ? number_format((float) $metric['value'], 2).'×'
                : number_format(((float) $metric['value']) * 100, 1).' %',
            'hours' => number_format((float) $metric['value'], 1).' h',
            'count' => number_format((float) $metric['value']),
            default => number_format((float) $metric['value'], 2),
        };
    };
@endphp

<div class="page-heading">
    <div>
        <p class="eyebrow">Executive briefing / Module 10 · Phase 6</p>
        <h1>{{ $briefing->name }}</h1>
        <p class="muted">{{ $period['label'] }} · {{ $period['from'] }} to {{ $period['to'] }} · {{ $briefing->scopeLabel() }}</p>
    </div>
    <a class="button secondary" href="{{ route('marketing.intelligence.index', ['tab' => 'overview', 'product' => $briefing->product_name, 'from' => $period['from'], 'to' => $period['to']]) }}">Open the live board</a>
</div>

<p class="muted">This page was opened from its signed link, which expires after fourteen days. Reading it still needs <strong>executive.view</strong>, and the figures are the stored facts for the complete period above; opening the live board may show newer data.</p>

<section class="card">
    <h2>Key figures</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Metric</th><th>This period</th><th>Previous period</th><th>Change</th><th>Source</th></tr></thead>
            <tbody>
                @foreach($snapshot['metrics'] as $metric)
                <tr>
                    <td>{{ $metric['label'] }}</td>
                    <td>{{ $value($metric) }}</td>
                    <td>{{ $metric['previous'] === null ? '—' : number_format((float) $metric['previous'], 2) }}</td>
                    <td>{{ $metric['change_percent'] === null ? 'No comparable baseline' : (($metric['change_percent'] > 0 ? '+' : '').number_format((float) $metric['change_percent'], 1).' %') }}</td>
                    <td>{{ $metric['source']['label'] }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="muted">Platform conversions are the advertising platform's own count on its own attribution window and are never added to CRM won deals. Finance revenue is net of tax and issued credit notes.</p>
</section>

@if($insights->isNotEmpty())
<section class="card">
    <h2>Approved insight narrative</h2>
    @foreach($insights as $insight)
    <article>
        <p class="muted">Reviewed{{ $insight->reviewer ? ' by '.$insight->reviewer->name : '' }} · {{ $insight->reviewed_at?->toDateTimeString() }} · {{ $insight->model }} / {{ $insight->prompt_version }}</p>
        <p>{{ $insight->output['summary'] ?? '' }}</p>
        @foreach((array) ($insight->output['observations'] ?? []) as $observation)
        <p class="muted">• {{ $observation['claim'] ?? '' }} <code>{{ $observation['metric_id'] ?? '' }}</code> = {{ $observation['value'] ?? '' }}</p>
        @endforeach
        @foreach((array) ($insight->output['hypotheses'] ?? []) as $hypothesis)
        <p class="muted"><strong>Hypothesis:</strong> {{ $hypothesis['statement'] ?? '' }}</p>
        @endforeach
        @foreach((array) ($insight->output['recommendations'] ?? []) as $recommendation)
        <p class="muted"><strong>Recommendation for human review:</strong> {{ $recommendation['action'] ?? '' }}</p>
        @endforeach
        @if(! empty($insight->output['uncertainty']))<p class="muted"><strong>Uncertainty:</strong> {{ $insight->output['uncertainty'] }}</p>@endif
    </article>
    @endforeach
    <p class="muted">A hypothesis is not a finding. The ERP never changes a campaign, budget, message or customer record on a model's recommendation; a person decides.</p>
</section>
@endif

<section class="card">
    <h2>Delivery preference</h2>
    <p class="muted">You are {{ $optedOut ? 'opted out of' : 'subscribed to' }} executive briefing mail in this organization. Opting out stops the email only; your access is unchanged.</p>
    <form method="POST" action="{{ route('marketing.intelligence.briefings.opt-out') }}">
        @csrf
        <button class="button secondary">{{ $optedOut ? 'Receive briefing mail again' : 'Opt out of briefing mail' }}</button>
    </form>
</section>
</x-layouts.app>
