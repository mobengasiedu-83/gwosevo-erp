<x-layouts.app>
@php
    $metricValue = function (array $metric, array $snapshot): string {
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
    $targetValue = function (array $target, array $snapshot): string {
        return match ($target['unit']) {
            'currency' => $snapshot['base_currency'].' '.number_format((float) $target['value'], 2),
            'ratio' => ($target['id'] ?? '') === 'platform_roas'
                ? number_format((float) $target['value'], 2).'×'
                : number_format(((float) $target['value']) * 100, 1).' %',
            'hours' => number_format((float) $target['value'], 1).' h',
            'count' => number_format((float) $target['value']),
            default => number_format((float) $target['value'], 2),
        };
    };
    $change = function (?float $percent): string {
        if ($percent === null) {
            return 'No comparable baseline';
        }
        return ($percent > 0 ? '+' : '').number_format($percent, 1).' % vs the previous period';
    };
    $tabTitles = ['overview' => 'Executive overview', 'targets' => 'Targets', 'alerts' => 'Alerts', 'insights' => 'AI insights', 'briefings' => 'Briefings'];
@endphp

<div class="page-heading">
    <div>
        <p class="eyebrow">Marketing &amp; Digital Analytics / Module 10 · Phase 6</p>
        <h1>{{ $tabTitles[$tab] ?? 'Executive overview' }}</h1>
        <p class="muted">One organisation and product view over the figures the ERP already stores: GA4 daily totals, advertising campaign rows, CRM leads and opportunities, and Finance revenue facts. Nothing is estimated and no provider is contacted while the page loads, so the board still opens when a connector is down. <strong>Platform conversions</strong> are the ad platform's own count on its own window and are never added to <strong>CRM won deals</strong>.</p>
    </div>
</div>

@if($snapshot['freshness']['stale'])
<p class="notice">The newest stored marketing or Finance fact is {{ $snapshot['freshness']['hours'] }} hour(s) old, which is older than the {{ $snapshot['freshness']['stale_after_hours'] }}-hour freshness this board expects. The figures below are the last stored values; check the coverage table before drawing a conclusion.</p>
@elseif($snapshot['freshness']['newest_at'] === null)
<p class="notice">No marketing or Finance fact is stored for this organization yet, so every figure reads as unavailable. Load a connector, capture a lead or issue an invoice, then return here.</p>
@endif

<section class="card">
    <form method="GET" action="{{ route('marketing.intelligence.index') }}" class="form-grid">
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
    <p class="muted">The default period is the last 28 complete days. A product scope only counts a CRM record when a stored touch named that product, so a record is never guessed into a product. Coverage: {{ collect($snapshot['coverage'])->map(fn ($row) => $row['label'].' '.str_replace('_', ' ', $row['status']))->implode(' · ') }}.</p>
</section>

<nav class="admin-tabs" aria-label="Executive intelligence reports">
    @foreach($tabTitles as $key => $label)
        @if(in_array($key, $tabs, true))
        <a href="{{ route('marketing.intelligence.index', array_merge(request()->query(), ['tab' => $key])) }}" @if($tab === $key) aria-current="page" @endif><span>{{ $label }}</span></a>
        @endif
    @endforeach
</nav>

@if($tab === 'overview')
    @foreach($snapshot['groups'] as $group)
    <section class="card" data-reveal>
        <div class="section-heading"><div><h2>{{ $group['label'] }}</h2></div></div>
        <div class="analytics-kpi-grid">
            @foreach($group['metrics'] as $id)
            @php($metric = $snapshot['metrics'][$id])
            <article class="analytics-kpi">
                <span>{{ $metric['label'] }}</span>
                <strong>{{ $metricValue($metric, $snapshot) }}</strong>
                <p class="analytics-kpi-compare">{{ $change($metric['change_percent']) }}</p>
                @if($metric['target'] !== null)
                <p class="analytics-kpi-compare">
                    Target {{ $targetValue(['id' => $metric['id']] + $metric['target'], $snapshot) }}
                    @if($metric['target']['progress'] !== null)
                    · {{ number_format((float) $metric['target']['progress'], 0) }}% of target
                    @endif
                    @if($metric['target']['on_track'] !== null)
                    · {{ $metric['target']['on_track'] ? 'on track' : 'off track' }}
                    @endif
                </p>
                @endif
                <p class="muted">{{ $metric['note'] }}</p>
                <p class="muted"><a class="text-link" href="{{ route($metric['source']['route']) }}">Source: {{ $metric['source']['label'] }}</a></p>
            </article>
            @endforeach
        </div>
    </section>
    @endforeach

    <section class="card" data-reveal>
        <div class="section-heading">
            <div>
                <h2>Platform conversions and CRM wins</h2>
                <p>{{ $snapshot['platform_conversions']['note'] }}</p>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Figure</th><th>This period</th><th>Previous period</th></tr></thead>
                <tbody>
                    <tr>
                        <td>Platform conversions (advertising)</td>
                        <td>{{ $snapshot['metrics']['platform_conversions']['value'] === null ? '—' : number_format((float) $snapshot['metrics']['platform_conversions']['value']) }}</td>
                        <td>{{ $snapshot['metrics']['platform_conversions']['previous'] === null ? '—' : number_format((float) $snapshot['metrics']['platform_conversions']['previous']) }}</td>
                    </tr>
                    <tr>
                        <td>CRM won deals</td>
                        <td>{{ number_format((float) $snapshot['metrics']['won_deals']['value']) }}</td>
                        <td>{{ number_format((float) $snapshot['metrics']['won_deals']['previous']) }}</td>
                    </tr>
                    <tr>
                        <td>Finance revenue (net of tax and credit notes)</td>
                        <td>{{ $metricValue($snapshot['metrics']['won_revenue'], $snapshot) }}</td>
                        <td>{{ $snapshot['metrics']['won_revenue']['previous'] === null ? '—' : $snapshot['base_currency'].' '.number_format((float) $snapshot['metrics']['won_revenue']['previous'], 2) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card" data-reveal>
        <div class="section-heading">
            <div>
                <h2>Data coverage and freshness</h2>
                <p>Coverage distinguishes <strong>zero</strong> from <strong>nothing stored</strong>. A source marked missing has no row for this period, not a figure of zero.</p>
            </div>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Source</th><th>Status</th><th>Rows in period</th><th>Days covered</th><th>Newest row</th><th>Note</th></tr></thead>
                <tbody>
                    @foreach($snapshot['coverage'] as $row)
                    <tr>
                        <td>{{ $row['label'] }}</td>
                        <td>{{ ucfirst(str_replace('_', ' ', $row['status'])) }}</td>
                        <td>{{ number_format((int) $row['rows']) }}</td>
                        <td>{{ $row['days'] === null ? '—' : number_format((int) $row['days']) }}</td>
                        <td>{{ $row['last_at'] ?? '—' }}</td>
                        <td>{{ $row['note'] ?? '—' }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="muted">Newest stored fact: {{ $snapshot['freshness']['newest_at'] ?? 'none' }}. Money keeps its native currency in the source reports; a consolidated figure on this board appears only when Finance approved a rate for every amount in scope (base currency {{ $snapshot['base_currency'] }}).</p>
    </section>
@endif

@if($tab === 'targets')
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Targets for this scope</h2>
            <p>A target is stored per metric, product and period. The unique grain keeps one current target per period, and every save is written to the target history, so a revised number never erases what was agreed before. A <strong>down</strong> target such as cost per lead is reached when the figure falls, not rises.</p>
        </div>
    </div>
    @if($targets->isEmpty())
    <p class="notice">No target is set for {{ $product === '' ? 'the whole organization' : $product }} in a period overlapping {{ $period['from'] }} to {{ $period['to'] }}.</p>
    @else
    <div class="table-wrap">
        <table>
            <thead><tr><th>Metric</th><th>Product</th><th>Period</th><th>Target</th><th>Direction</th><th>Owner</th><th>History</th><th>Progress</th><th></th></tr></thead>
            <tbody>
                @foreach($targets as $target)
                @php($metric = $snapshot['metrics'][$target->metric] ?? null)
                <tr>
                    <td><strong>{{ $metricOptions[$target->metric]['label'] ?? $target->metric }}</strong></td>
                    <td>{{ $target->scopeLabel() }}</td>
                    <td>{{ $target->period_start?->toDateString() }} → {{ $target->period_end?->toDateString() }}</td>
                    <td>{{ $targetValue(['id' => $target->metric, 'value' => (float) $target->target, 'unit' => $target->unit], $snapshot) }}</td>
                    <td>{{ $target->direction === 'down' ? 'Lower is better' : 'Higher is better' }}</td>
                    <td>{{ $target->owner?->name ?? '—' }}</td>
                    <td>
                        @forelse($target->revisions->take(3) as $revision)
                        {{ $revision->changed_at?->toDateTimeString() }}:
                        {{ $revision->previous_target === null ? 'first set' : 'was '.number_format((float) $revision->previous_target, 2) }}<br>
                        @empty
                        No earlier value
                        @endforelse
                    </td>
                    <td>
                        @if($target->product_name !== $product)
                            <span class="muted">Select {{ $target->scopeLabel() }} to see progress</span>
                        @elseif($metric !== null && $metric['target'] !== null
                            && $metric['target']['period_start'] === $target->period_start?->toDateString()
                            && $metric['target']['period_end'] === $target->period_end?->toDateString())
                            {{ $metric['target']['progress'] === null ? 'N/A' : number_format((float) $metric['target']['progress'], 0).' %' }}
                            <br><span class="muted">{{ $metric['target']['on_track'] === null ? '' : ($metric['target']['on_track'] ? 'On track' : 'Off track') }}</span>
                        @elseif($metric !== null && $metric['target'] !== null)
                            <span class="muted">A later target covers this period</span>
                        @else
                            <span class="muted">Outside the selected period</span>
                        @endif
                    </td>
                    <td>
                        @if($canManage)
                        <form method="POST" action="{{ route('marketing.intelligence.targets.delete', $target->id) }}" data-confirm="Remove this target? Its history is deleted with it.">
                            @csrf @method('DELETE')
                            <button class="text-link">Remove</button>
                        </form>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</section>

@if($canManage)
<section class="card">
    <h2>Set a target</h2>
    <p class="muted">The unit is fixed by the metric, because a target in a different unit cannot be compared with the figure. Saving the same metric, product and period again replaces the current target and keeps the previous value in the history.</p>
    <form method="POST" action="{{ route('marketing.intelligence.targets.store') }}" class="form-grid">
        @csrf
        <label>Metric
            <select name="metric" required>
                @foreach($metricOptions as $key => $definition)
                <option value="{{ $key }}">{{ $definition['label'] }} ({{ $definition['unit'] }})</option>
                @endforeach
            </select>
        </label>
        <label>Product
            <select name="product_name">
                <option value="">Every product</option>
                @foreach($products as $name)
                <option value="{{ $name }}" @selected($product === $name)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <label>Period start<input type="date" name="period_start" value="{{ $period['from'] }}" required></label>
        <label>Period end<input type="date" name="period_end" value="{{ $period['to'] }}" required></label>
        <label>Target value<input type="number" name="target" step="0.000001" min="0" required></label>
        <label>Unit
            <select name="unit" required>
                @foreach($units as $unit)
                <option value="{{ $unit }}">{{ ucfirst($unit) }}</option>
                @endforeach
            </select>
        </label>
        <label>Direction
            <select name="direction" required>
                @foreach($directions as $direction)
                <option value="{{ $direction }}">{{ $direction === 'down' ? 'Lower is better' : 'Higher is better' }}</option>
                @endforeach
            </select>
        </label>
        <label>Owner user ID <span class="muted">optional, active organization member</span><input type="number" name="owner_id" min="1"></label>
        <button class="button button-primary">Save target</button>
    </form>
</section>
@else
<p class="notice">Setting a target needs <strong>executive.manage</strong>. A user with that permission can add one from this tab.</p>
@endif
@endif

@if($tab === 'alerts')
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Alert rules</h2>
            <p>A rule compares the last complete days with the complete window of the same length before it, because a partial day would make every morning look like a decline. It stays quiet below its minimum sample, cannot fire twice inside its cooldown, and the rule plus the window is unique — evaluating the same window again writes one alert.</p>
        </div>
    </div>
    @if($rules->isEmpty())
    <p class="notice">No alert rule is configured yet. A rule is evaluated by <code>marketing:evaluate-alerts</code>, which the scheduler runs every morning at 05:50.</p>
    @else
    <div class="table-wrap">
        <table>
            <thead><tr><th>Rule</th><th>Metric</th><th>Trigger</th><th>Minimum sample</th><th>Window / cooldown</th><th>Team</th><th>State</th><th></th></tr></thead>
            <tbody>
                @foreach($rules as $rule)
                <tr>
                    <td><strong>{{ $rule->name }}</strong><br><span class="muted">{{ $rule->product_name === '' ? 'Every product' : $rule->product_name }}</span></td>
                    <td>{{ $metricOptions[$rule->metric]['label'] ?? $rule->metric }}</td>
                    <td>{{ $rule->direction === 'drop' ? 'Falls' : 'Rises' }} by {{ rtrim(rtrim(number_format((float) $rule->threshold, 2), '0'), '.') }}%</td>
                    <td>{{ number_format((int) $rule->min_volume) }}</td>
                    <td>{{ $rule->window_days }} day(s) / {{ $rule->cooldown_minutes }} min</td>
                    <td>{{ $rule->team ?: '—' }}</td>
                    <td>{{ $rule->is_enabled ? 'Active' : 'Paused' }}<br><span class="muted">{{ $rule->last_evaluated_at?->toDateTimeString() ?? 'never evaluated' }}</span></td>
                    <td>
                        @if($canManageAlerts)
                        <form method="POST" action="{{ route('marketing.intelligence.alerts.toggle', $rule->id) }}">
                            @csrf @method('PUT')
                            <button class="text-link">{{ $rule->is_enabled ? 'Pause' : 'Resume' }}</button>
                        </form>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</section>

<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Alert history</h2>
            <p>One row per rule and complete window. The evidence keeps the observed value, the baseline and the sample, so the alert can be checked rather than trusted.</p>
        </div>
    </div>
    @if($alertEvents->isEmpty())
    <p class="notice">No executive alert has fired. That can also mean a rule has not been evaluated yet; the evaluation time is shown on each rule above.</p>
    @else
    <div class="table-wrap">
        <table>
            <thead><tr><th>Triggered</th><th>Rule</th><th>Window</th><th>Observed</th><th>Baseline</th><th>Change</th><th>Sample</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @foreach($alertEvents as $event)
                <tr>
                    <td>{{ $event->triggered_at?->toDateTimeString() }}</td>
                    <td>{{ $event->rule?->name ?? 'Rule #'.$event->alert_rule_id }}<br><span class="muted">{{ $metricOptions[$event->metric]['label'] ?? $event->metric }}</span></td>
                    <td>{{ $event->window_start?->toDateString() }} → {{ $event->window_end?->toDateString() }}</td>
                    <td>{{ $event->observed_value === null ? '—' : number_format((float) $event->observed_value, 2) }}</td>
                    <td>{{ $event->baseline_value === null ? '—' : number_format((float) $event->baseline_value, 2) }}</td>
                    <td>{{ $event->change_percent === null ? '—' : number_format((float) $event->change_percent, 1).' %' }}</td>
                    <td>{{ number_format((int) $event->sample_volume) }}</td>
                    <td>{{ ucfirst($event->status) }}<br><span class="muted">{{ $event->team ?: 'no team' }}</span></td>
                    <td>
                        @if($canManageAlerts && $event->status === 'open')
                        <form method="POST" action="{{ route('marketing.intelligence.alerts.acknowledge', $event->id) }}">
                            @csrf @method('PUT')
                            <button class="text-link">Acknowledge</button>
                        </form>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</section>
@endif

@if($tab === 'alerts' && $canManageAlerts)
<section class="card">
    <h2>Configure an alert rule</h2>
    <p class="muted">Thresholds are percentage changes, not absolute amounts. A traffic, spend or conversion rule names its minimum sample so a quiet metric cannot alert on a large relative move. Recipients are resolved again when the alert fires, so a deactivated account or a removed membership receives nothing.</p>
    <form method="POST" action="{{ route('marketing.intelligence.alerts.store') }}" class="form-grid">
        @csrf
        <label>Rule name<input name="name" required maxlength="160" placeholder="Paid traffic decline"></label>
        <label>Metric
            <select name="metric" required>
                @foreach($metricOptions as $key => $definition)
                <option value="{{ $key }}">{{ $definition['label'] }}</option>
                @endforeach
            </select>
        </label>
        <label>Product
            <select name="product_name">
                <option value="">Every product</option>
                @foreach($products as $name)
                <option value="{{ $name }}" @selected($product === $name)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <label>Direction
            <select name="direction" required>
                @foreach($alertDirections as $direction)
                <option value="{{ $direction }}">{{ $direction === 'drop' ? 'Falls by' : 'Rises by' }}</option>
                @endforeach
            </select>
        </label>
        <label>Threshold (%)<input type="number" name="threshold" step="0.01" min="0" max="1000" value="20" required></label>
        <label>Minimum sample<input type="number" name="min_volume" min="0" value="50" required></label>
        <label>Window (days)<input type="number" name="window_days" min="1" max="90" value="7" required></label>
        <label>Cooldown (minutes)<input type="number" name="cooldown_minutes" min="0" max="10080" value="720" required></label>
        <label>Responsible team<input name="team" maxlength="80" placeholder="Marketing"></label>
        <label>Recipient user IDs <span class="muted">comma separated, active members</span><input name="recipient_user_ids" maxlength="1000" placeholder="12, 24"></label>
        <button class="button button-primary">Save alert rule</button>
    </form>
</section>
@elseif($tab === 'alerts' && ! $canManageAlerts)
<p class="notice">Configuring, pausing and acknowledging alerts needs <strong>alerts.manage</strong>.</p>
@endif

@if($tab === 'insights')
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>AI insights</h2>
            <p>The model receives only the aggregate snapshot below: metric ids, values, units, periods and the report each came from. It never receives a lead, contact, customer, employee or credential. An answer is stored against the exact snapshot and its hash, validated against it, and then waits for a human reviewer; an answer that cites a metric or value the snapshot does not support is <strong>flagged</strong> and cannot be approved.</p>
        </div>
    </div>

    @if(! $aiConfigured)
    <p class="notice">The AI provider is not configured, so no narrative can be generated. An administrator sets <code>EXECUTIVE_AI_ENABLED</code>, <code>EXECUTIVE_AI_API_KEY</code>, <code>EXECUTIVE_AI_BASE_URL</code> and <code>EXECUTIVE_AI_MODEL</code>. Every figure on this board is deterministic and remains available without the provider.</p>
    @endif

    @if($canGenerate)
    <form method="POST" action="{{ route('marketing.intelligence.insights.store') }}" class="form-grid">
        @csrf
        <label>Product
            <select name="product_name">
                <option value="">Every product</option>
                @foreach($products as $name)
                <option value="{{ $name }}" @selected($product === $name)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <label>From<input type="date" name="from" value="{{ $period['from'] }}"></label>
        <label>To<input type="date" name="to" value="{{ $period['to'] }}"></label>
        <button class="button button-primary" @disabled(! $aiConfigured)>Generate insight</button>
    </form>
    <p class="muted">Generation is queued, so the request returns immediately. A restricted product is refused before the model is called, and an identical request inside ten minutes reuses the waiting run.</p>
    @endif

    <details>
        <summary>Aggregate snapshot available to the model</summary>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Metric id</th><th>Label</th><th>Unit</th><th>This period</th><th>Previous period</th><th>Source report</th></tr></thead>
                <tbody>
                    @foreach($snapshot['metrics'] as $metric)
                    <tr>
                        <td><code>{{ $metric['id'] }}</code></td>
                        <td>{{ $metric['label'] }}</td>
                        <td>{{ $metric['unit'] }}</td>
                        <td>{{ $metric['value'] === null ? 'unavailable' : number_format((float) $metric['value'], 4) }}</td>
                        <td>{{ $metric['previous'] === null ? 'unavailable' : number_format((float) $metric['previous'], 4) }}</td>
                        <td>{{ $metric['source']['label'] }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
</section>

<section class="card" data-reveal>
    <h2>Insight runs</h2>
    @if($runs->isEmpty())
    <p class="notice">No insight has been requested yet.</p>
    @else
    <div class="table-wrap">
        <table>
            <thead><tr><th>Requested</th><th>Scope</th><th>Status</th><th>Model / snapshot</th><th>Output and review</th></tr></thead>
            <tbody>
                @foreach($runs as $run)
                @php($output = is_array($run->output) ? $run->output : [])
                <tr>
                    <td>{{ $run->created_at?->toDateTimeString() }}<br><span class="muted">{{ $run->requester?->name ?? 'system' }}</span></td>
                    <td>{{ ($run->scope['product'] ?? '') === '' ? 'Every product' : ($run->scope['product'] ?? '—') }}<br><span class="muted">{{ $run->scope['from'] ?? '—' }} → {{ $run->scope['to'] ?? '—' }}</span></td>
                    <td>
                        {{ ucfirst(str_replace('_', ' ', $run->review_status)) }}
                        @if($run->reviewer)<br><span class="muted">by {{ $run->reviewer->name }}</span>@endif
                        @if($run->error)<br><span class="muted">{{ $run->error }}</span>@endif
                    </td>
                    <td>{{ $run->model ?? '—' }}<br><span class="muted">{{ $run->prompt_version ?? '—' }} · {{ substr((string) $run->snapshot_hash, 0, 12) }}</span></td>
                    <td>
                        @if($output !== [])
                            <p>{{ $output['summary'] ?? '' }}</p>
                            @foreach((array) ($output['observations'] ?? []) as $observation)
                            <p class="muted">• {{ $observation['claim'] ?? '' }} <code>{{ $observation['metric_id'] ?? '' }}</code> = {{ $observation['value'] ?? '' }}</p>
                            @endforeach
                            @foreach((array) ($output['hypotheses'] ?? []) as $hypothesis)
                            <p class="muted"><strong>Hypothesis:</strong> {{ $hypothesis['statement'] ?? '' }} ({{ implode(', ', (array) ($hypothesis['basis_metric_ids'] ?? [])) }})</p>
                            @endforeach
                            @foreach((array) ($output['recommendations'] ?? []) as $recommendation)
                            <p class="muted"><strong>Recommendation for review:</strong> {{ $recommendation['action'] ?? '' }}</p>
                            @endforeach
                            @if(! empty($output['uncertainty']))<p class="muted"><strong>Uncertainty:</strong> {{ $output['uncertainty'] }}</p>@endif
                        @else
                            <span class="muted">No output stored.</span>
                        @endif
                        @if(! empty($run->validation_issues))
                        <p class="notice">Validation issues: {{ implode(' ', (array) $run->validation_issues) }}</p>
                        @endif
                        @if($canReview && $run->awaitingReview())
                        <form method="POST" action="{{ route('marketing.intelligence.insights.review', $run->id) }}" class="stack-form">
                            @csrf @method('PUT')
                            <label>Review note<input name="note" maxlength="2000" placeholder="Why this is approved or rejected"></label>
                            <div class="reports-actions">
                                <button class="button button-primary" name="decision" value="approved" @disabled($run->review_status === 'flagged')>Approve</button>
                                <button class="button secondary" name="decision" value="rejected">Reject</button>
                            </div>
                        </form>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
    <p class="muted">Only an approved run may appear in a briefing. A flagged run keeps its issues so the reviewer can see which claim could not be traced, and it cannot be approved until it is regenerated. Nothing here changes a campaign, budget, message or customer record.</p>
</section>
@endif

@if($tab === 'briefings')
<section class="card" data-reveal>
    <div class="section-heading">
        <div>
            <h2>Briefing schedules</h2>
            <p>A weekly briefing covers the previous Monday to Sunday and a monthly briefing the previous calendar month, both complete in the schedule's own timezone. The recipients are resolved again when it is sent, and an occurrence is stored once per recipient, so a repeated scheduler run sends one mail, not two.</p>
        </div>
    </div>
    @if($briefings->isEmpty())
    <p class="notice">No briefing schedule is configured yet.</p>
    @else
    <div class="table-wrap">
        <table>
            <thead><tr><th>Briefing</th><th>Cadence</th><th>Timezone</th><th>Next run</th><th>Last sent</th><th>Recipients</th><th>State</th><th></th></tr></thead>
            <tbody>
                @foreach($briefings as $briefing)
                <tr>
                    <td><strong>{{ $briefing->name }}</strong><br><span class="muted">{{ $briefing->scopeLabel() }}{{ $briefing->include_insights ? ' · approved insights included' : '' }}</span></td>
                    <td>{{ ucfirst($briefing->cadence) }}{{ $briefing->cadence === 'weekly' ? ' · day '.$briefing->weekday : ' · day '.$briefing->day_of_month }}</td>
                    <td>{{ $briefing->timezone }}</td>
                    <td>{{ $briefing->next_run_at?->toDateTimeString() ?? '—' }}</td>
                    <td>{{ $briefing->last_sent_at?->toDateTimeString() ?? 'never' }}@if($briefing->last_error)<br><span class="muted">{{ $briefing->last_error }}</span>@endif</td>
                    <td>{{ count((array) $briefing->recipient_user_ids) }}</td>
                    <td>{{ $briefing->is_active ? 'Active' : 'Paused' }}</td>
                    <td>
                        @if($canManage)
                        <form method="POST" action="{{ route('marketing.intelligence.briefings.toggle', $briefing->id) }}">
                            @csrf @method('PUT')
                            <button class="text-link">{{ $briefing->is_active ? 'Pause' : 'Resume' }}</button>
                        </form>
                        @endif
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
    <p class="muted">The scheduler runs <code>marketing:deliver-briefings</code> every fifteen minutes. A briefing links to a signed page that also checks the reader's permission, so forwarding the mail to a colleague without <strong>executive.view</strong> opens nothing. You are {{ $optedOut ? 'opted out of' : 'subscribed to' }} briefing mail.</p>
    <form method="POST" action="{{ route('marketing.intelligence.briefings.opt-out') }}">
        @csrf
        <button class="button secondary">{{ $optedOut ? 'Receive briefing mail again' : 'Opt out of briefing mail' }}</button>
    </form>
</section>

<section class="card" data-reveal>
    <h2>Delivery log</h2>
    @if($deliveries->isEmpty())
    <p class="notice">No briefing has been delivered yet.</p>
    @else
    <div class="table-wrap">
        <table>
            <thead><tr><th>Created</th><th>Briefing</th><th>Occurrence</th><th>Recipient</th><th>Status</th><th>Sent</th></tr></thead>
            <tbody>
                @foreach($deliveries as $delivery)
                <tr>
                    <td>{{ $delivery->created_at?->toDateTimeString() }}</td>
                    <td>{{ $delivery->briefing?->name ?? 'Briefing #'.$delivery->executive_briefing_id }}</td>
                    <td>{{ $delivery->occurrence_key }}</td>
                    <td>{{ $delivery->recipient?->name ?? 'User #'.$delivery->recipient_id }}</td>
                    <td>{{ ucfirst($delivery->status) }}@if($delivery->error)<br><span class="muted">{{ $delivery->error }}</span>@endif</td>
                    <td>{{ $delivery->sent_at?->toDateTimeString() ?? '—' }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</section>
@if($canManage)
<section class="card">
    <h2>Schedule a briefing</h2>
    <form method="POST" action="{{ route('marketing.intelligence.briefings.store') }}" class="form-grid">
        @csrf
        <label>Briefing name<input name="name" required maxlength="160" placeholder="Weekly executive pack"></label>
        <label>Product
            <select name="product_name">
                <option value="">Every product</option>
                @foreach($products as $name)
                <option value="{{ $name }}" @selected($product === $name)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <label>Cadence
            <select name="cadence" required>
                @foreach($cadences as $cadence)
                <option value="{{ $cadence }}">{{ ucfirst($cadence) }}</option>
                @endforeach
            </select>
        </label>
        <label>Timezone
            <input name="timezone" list="executive-timezones" value="{{ config('erp.executive.briefing.timezone', 'UTC') }}" required>
            <datalist id="executive-timezones">
                @foreach($timezones as $timezone)
                <option value="{{ $timezone }}"></option>
                @endforeach
            </datalist>
        </label>
        <label>Weekday (1 = Monday)<input type="number" name="weekday" min="1" max="7" value="1" required></label>
        <label>Day of month<input type="number" name="day_of_month" min="1" max="28" value="1" required></label>
        <label>Recipient user IDs <span class="muted">comma separated, active members</span><input name="recipient_user_ids" required maxlength="1000" placeholder="12, 24"></label>
        <label class="checkbox"><input type="checkbox" name="include_insights" value="1" checked> Include approved AI insights</label>
        <button class="button button-primary">Save briefing</button>
    </form>
    <p class="muted">Briefings are sent at {{ (int) config('erp.executive.briefing.hour', 6) }}:00 in the chosen timezone. Only approved insights for the same product and period are included; a pending or flagged narrative is never distributed.</p>
</section>
@else
<p class="notice">Scheduling a briefing needs <strong>executive.manage</strong>.</p>
@endif
@endif
</x-layouts.app>
