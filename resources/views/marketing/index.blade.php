<x-layouts.app>
@php
    $sections = [
        'overview' => ['label' => 'Overview', 'icon' => 'grid'],
        'campaigns' => ['label' => 'Campaigns', 'icon' => 'activity'],
        'landing-pages' => ['label' => 'Landing pages', 'icon' => 'file'],
        'affiliates' => ['label' => 'Affiliates &amp; referrals', 'icon' => 'users'],
        'consent' => ['label' => 'Contact preferences', 'icon' => 'check'],
    ];
    $sectionHref = fn (string $key): string => route('marketing.index', $key === 'overview' ? [] : ['section' => $key]);

    $statusMeta = [
        'planned' => ['label' => 'Planned', 'colour' => '#8a95a5'],
        'active' => ['label' => 'Active', 'colour' => '#449e37'],
        'paused' => ['label' => 'Paused', 'colour' => '#e0b326'],
        'completed' => ['label' => 'Completed', 'colour' => '#4285f4'],
    ];
    $statusTotal = array_sum($campaignChart['statuses']);
    $statusRows = [];
    $segments = [];
    $cursor = 0.0;
    foreach ($campaignChart['statuses'] as $status => $count) {
        if ($count < 1) {
            continue;
        }
        $meta = $statusMeta[$status] ?? ['label' => ucfirst(str_replace('_', ' ', $status)), 'colour' => '#b3aeb8'];
        $share = $statusTotal > 0 ? $count / $statusTotal * 100 : 0;
        $segments[] = $meta['colour'].' '.round($cursor, 2).'% '.round($cursor + $share, 2).'%';
        $cursor += $share;
        $statusRows[] = ['label' => $meta['label'], 'colour' => $meta['colour'], 'count' => $count, 'share' => round($share, 1)];
    }

    $channelLabels = ['email' => 'Email', 'sms' => 'SMS', 'digital' => 'Digital', 'event' => 'Event', 'referral' => 'Referral'];
    $channelRows = [];
    $channelScale = 1.0;
    foreach ($campaignChart['channels'] as $row) {
        $channelScale = max($channelScale, $row['budget'], $row['spend']);
    }
    foreach ($campaignChart['channels'] as $channel => $row) {
        if ($row['campaigns'] === 0 && $row['budget'] <= 0 && $row['spend'] <= 0) {
            continue;
        }
        $channelRows[] = [
            'label' => $channelLabels[$channel] ?? ucfirst($channel),
            'campaigns' => $row['campaigns'],
            'budget' => $row['budget'],
            'spend' => $row['spend'],
            'budget_width' => round($row['budget'] / $channelScale * 100, 1),
            'spend_width' => round($row['spend'] / $channelScale * 100, 1),
            'burn' => $row['budget'] > 0 ? round($row['spend'] / $row['budget'] * 100, 1) : null,
        ];
    }
    $donutLabel = $statusRows
        ? collect($statusRows)->map(fn ($row) => $row['label'].': '.$row['count'].' ('.$row['share'].'%)')->implode(', ')
        : 'No campaigns have been planned yet';
@endphp

<div class="page-heading">
    <div>
        <p class="eyebrow">Marketing &amp; Digital Analytics / Module 10</p>
        <h1>Marketing Dashboard</h1>
        <p class="muted">Plan acquisition campaigns, track lead attribution, tasks, budgets and consent. Campaign planning and attribution only; this module does not launch email or SMS messages.</p>
    </div>
    <div class="flex flex-wrap gap-2">
        <a class="button secondary" href="{{ $sectionHref('campaigns') }}"><x-ui.icon name="plus" />Plan a campaign</a>
        @can('marketing.analytics.view')
        <a class="button" href="{{ route('marketing.analytics.index') }}"><x-ui.icon name="chart" />Website &amp; app analytics</a>
        @endcan
    </div>
</div>

<nav class="admin-tabs" aria-label="Marketing sections">
@foreach($sections as $key => $meta)
<a href="{{ $sectionHref($key) }}" @if($section === $key) aria-current="page" @endif><x-ui.icon :name="$meta['icon']" /><span>{!! $meta['label'] !!}</span></a>
@endforeach
</nav>

<section class="stats-grid">
@foreach(['Campaigns' => $stats['campaigns'], 'Active campaigns' => $stats['active'], 'Attributed leads' => $stats['leads'] ?? 'CRM access required', 'Converted leads' => $stats['converted'] ?? 'CRM access required'] as $label => $value)
<article class="card"><span>{{ $label }}</span><strong>{{ $value }}</strong></article>
@endforeach
</section>

@if($section === 'overview')
<div class="content-grid">
    <section class="card">
        <h2>Campaign status mix</h2>
        <p class="muted">Every campaign in this organization, grouped by its current status.</p>
        @if($statusRows === [])
        <div class="empty-state"><h3>No campaigns yet</h3><p>The chart appears once the first campaign is planned.</p></div>
        @else
        <div class="marketing-donut-wrap">
            <div class="marketing-donut" style="background: conic-gradient({{ implode(', ', $segments) }});" role="img" aria-label="Campaign status mix — {{ $donutLabel }}">
                <span class="marketing-donut-hole"><strong>{{ $campaignChart['total'] }}</strong><small>{{ $campaignChart['total'] === 1 ? 'campaign' : 'campaigns' }}</small></span>
            </div>
            <ul class="marketing-legend">
                @foreach($statusRows as $row)
                <li><span class="marketing-legend-swatch" style="background: {{ $row['colour'] }}"></span><span>{{ $row['label'] }}</span><strong>{{ $row['count'] }}</strong><small>{{ $row['share'] }}%</small></li>
                @endforeach
            </ul>
        </div>
        @endif
    </section>

    <section class="card">
        <h2>Planned budget compared with actual spend</h2>
        <p class="muted">Budget and recorded spend per primary channel. These are planning values, not finance transactions.</p>
        @if($channelRows === [])
        <div class="empty-state"><h3>No channel figures yet</h3><p>Add a budget or record actual spend to compare channels.</p></div>
        @else
        <ul class="marketing-bar-list">
            <li class="marketing-bar-legend"><span class="marketing-legend-swatch is-budget"></span>Budget<span class="marketing-legend-swatch is-spend"></span>Actual spend</li>
            @foreach($channelRows as $row)
            <li>
                <div class="marketing-bar-head"><strong>{{ $row['label'] }}</strong><small>{{ $row['campaigns'] }} {{ $row['campaigns'] === 1 ? 'campaign' : 'campaigns' }}{{ $row['burn'] !== null ? ' · '.$row['burn'].'% of budget spent' : '' }}</small></div>
                <div class="marketing-bar-track"><span class="marketing-bar-fill is-budget" style="width: {{ $row['budget_width'] }}%"></span></div>
                <div class="marketing-bar-track"><span class="marketing-bar-fill is-spend" style="width: {{ $row['spend_width'] }}%"></span></div>
                <div class="marketing-bar-values"><span>Budget {{ number_format($row['budget'], 2) }}</span><span>Spent {{ number_format($row['spend'], 2) }}</span></div>
            </li>
            @endforeach
        </ul>
        <p class="marketing-bar-total">Organization totals: budget {{ number_format($campaignChart['budget'], 2) }} · actual spend {{ number_format($campaignChart['spend'], 2) }}</p>
        @endif
    </section>
</div>

<section class="card">
    <div class="section-heading"><div><h2>Recent campaigns</h2><p>The five most recently planned campaigns. Open a campaign for tasks, spend and attributed leads.</p></div><a class="text-link" href="{{ $sectionHref('campaigns') }}">All campaigns<x-ui.icon name="arrow" /></a></div>
    @if($campaigns->isEmpty())
    <div class="empty-state"><h3>No campaigns have been planned</h3><p>Use “Plan a campaign” to record the objective, channel, dates and budget.</p></div>
    @else
    <div class="table-wrap"><table><thead><tr><th>Campaign</th><th>Channel</th><th>Status</th><th>Budget / actual</th><th>Owner</th></tr></thead><tbody>
    @foreach($campaigns->take(5) as $campaign)
    <tr><td><a href="{{ route('marketing.campaigns.show', $campaign) }}">{{ $campaign->name }}</a><small class="block muted">{{ \Illuminate\Support\Str::limit($campaign->objective, 70) ?: 'No objective recorded' }}</small></td><td>{{ ucfirst($campaign->channel) }}</td><td>{{ ucfirst($campaign->status) }}</td><td>{{ $campaign->budget ?? '—' }} / {{ $campaign->actual_spend }}</td><td>{{ $campaign->owner?->name ?: 'Unassigned' }}</td></tr>
    @endforeach
    </tbody></table></div>
    @endif
</section>
@endif

@if($section === 'campaigns')
<section class="card">
    <h2>Plan a campaign</h2>
    <p class="muted">Record the objective, primary channel, owner, dates and optional budget. A new campaign starts as planned.</p>
    @can('marketing.manage')
    <form method="POST" action="{{ route('marketing.campaigns.store') }}" class="grid gap-3">@csrf
        <label class="text-sm">Campaign name<input name="name" required maxlength="160" class="mt-1 w-full rounded border-slate-300"></label>
        <label class="text-sm">Objective<textarea name="objective" rows="2" maxlength="5000" class="mt-1 w-full rounded border-slate-300" placeholder="What outcome is this campaign intended to achieve?"></textarea></label>
        <div class="grid gap-3 sm:grid-cols-2">
            <label class="text-sm">Primary channel<select name="channel" required class="mt-1 w-full rounded border-slate-300">@foreach(['email'=>'Email','sms'=>'SMS','digital'=>'Digital','event'=>'Event','referral'=>'Referral'] as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select></label>
            <label class="text-sm">Owner<select name="owner_id" class="mt-1 w-full rounded border-slate-300"><option value="">Unassigned</option>@foreach($owners as $owner)<option value="{{ $owner->id }}">{{ $owner->name }}</option>@endforeach</select></label>
            <label class="text-sm">Starts on<input type="date" name="starts_on" class="mt-1 w-full rounded border-slate-300"></label>
            <label class="text-sm">Ends on<input type="date" name="ends_on" class="mt-1 w-full rounded border-slate-300"></label>
            <label class="text-sm">Planned budget<input type="number" min="0" step="0.01" name="budget" class="mt-1 w-full rounded border-slate-300" placeholder="0.00"></label>
        </div>
        @if(auth()->user()->can('leads.view') && $sources)
        <fieldset class="rounded border p-3"><legend class="px-1 text-sm font-semibold">Optional CRM audience segment</legend>
            <p class="mb-2 text-xs text-slate-500">Filters are applied within your permitted CRM data scope. This saves a segment definition; it does not send messages.</p>
            <div class="grid gap-2 sm:grid-cols-3">
                <select name="audience_source" class="rounded border-slate-300"><option value="">Any lead source</option>@foreach($sources as $key=>$label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>
                <select name="audience_status" class="rounded border-slate-300"><option value="">Any lead status</option>@foreach(['new','assigned','qualified','converted','disqualified'] as $status)<option value="{{ $status }}">{{ ucfirst($status) }}</option>@endforeach</select>
                <select name="audience_industry" class="rounded border-slate-300"><option value="">Any industry</option>@foreach($industries as $industry)<option>{{ $industry }}</option>@endforeach</select>
            </div>
        </fieldset>
        @endif
        <button class="workspace-action workspace-action--primary">Save planned campaign</button>
    </form>
    @else
    <p class="text-sm text-slate-600">Ask an administrator to grant <code>marketing.manage</code> for campaign planning.</p>
    @endcan
</section>

<section class="card">
    <h2>Campaign register</h2>
    <p class="muted">Open a campaign to change its status, record actual spend, add tasks and review attributed leads.</p>
    <div class="table-wrap">
        <table><thead><tr><th>Campaign</th><th>Channel</th><th>Dates</th><th>Status</th><th>Budget / actual</th><th>Owner</th><th>Tasks</th></tr></thead>
        <tbody>
        @forelse($campaigns as $campaign)
        <tr>
            <td><a href="{{ route('marketing.campaigns.show', $campaign) }}">{{ $campaign->name }}</a><small class="block muted">{{ \Illuminate\Support\Str::limit($campaign->objective, 70) ?: 'No objective recorded' }}</small></td>
            <td>{{ ucfirst($campaign->channel) }}</td>
            <td>{{ $campaign->starts_on?->format('Y-m-d') ?: '—' }} – {{ $campaign->ends_on?->format('Y-m-d') ?: '—' }}</td>
            <td>{{ ucfirst($campaign->status) }}</td>
            <td>{{ $campaign->budget ?? '—' }} / {{ $campaign->actual_spend }}</td>
            <td>{{ $campaign->owner?->name ?: 'Unassigned' }}</td>
            <td>{{ $campaign->tasks_count }}</td>
        </tr>
        @empty
        <tr><td colspan="7">No campaigns have been planned.</td></tr>
        @endforelse
        </tbody></table>
    </div>
    <div class="mt-4">{{ $campaigns->links() }}</div>
</section>
@endif

@if($section === 'landing-pages')
<div class="content-grid">
<section class="card">
    <h2>Publish a landing page</h2>
    <p class="muted">Landing pages collect leads and optional channel-specific marketing consent.</p>
    @can('marketing.landing_pages.manage')
    <form method="POST" action="{{ route('marketing.landing-pages.store') }}" class="grid gap-3">@csrf
        <label class="text-sm">Campaign<select name="campaign_id" required class="mt-1 w-full rounded border-slate-300">@foreach($campaignOptions as $campaign)<option value="{{ $campaign->id }}">{{ $campaign->name }} · {{ ucfirst($campaign->status) }}</option>@endforeach</select></label>
        <label class="text-sm">Page title<input name="title" required maxlength="180" class="mt-1 w-full rounded border-slate-300"></label>
        <label class="text-sm">URL slug (optional)<input name="slug" maxlength="100" class="mt-1 w-full rounded border-slate-300" placeholder="generated-from-title"></label>
        <label class="text-sm">Intro<textarea name="description" rows="2" maxlength="5000" class="mt-1 w-full rounded border-slate-300"></textarea></label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_published" value="1" class="rounded">Publish page</label>
        <button class="workspace-action">Save landing page</button>
    </form>
    @else
    <p class="text-sm text-slate-600">Ask an administrator to grant <code>marketing.landing_pages.manage</code> to publish landing pages.</p>
    @endcan
</section>

<section class="card">
    <h2>Landing pages by campaign</h2>
    <p class="muted">Published pages are publicly reachable; drafts stay internal for review.</p>
    @php $landingCount = $campaignOptions->sum(fn ($campaign) => $campaign->landingPages->count()); @endphp
    @if($landingCount === 0)
    <div class="empty-state"><h3>No landing pages yet</h3><p>Publish a page to start collecting attributed leads.</p></div>
    @else
    <ul class="marketing-page-list">
        @foreach($campaignOptions as $campaign)
            @foreach($campaign->landingPages as $page)
            <li>
                <a href="{{ route('marketing.landing.show', $page->slug) }}">{{ $page->title }}</a>
                <small class="muted">{{ $page->is_published ? 'Published' : 'Draft' }} · Campaign: {{ $campaign->name }}</small>
            </li>
            @endforeach
        @endforeach
    </ul>
    @endif
</section>
</div>
@endif

@if($section === 'affiliates')
<section class="card">
    <h2>Affiliate and referral partners</h2>
    <p class="muted">Track referral attribution and the approved commission rate. No commission is calculated or paid in this module.</p>
    @can('marketing.affiliates.manage')
    <form method="POST" action="{{ route('marketing.affiliates.store') }}" class="grid gap-3 sm:grid-cols-2">@csrf
        <label class="text-sm">Partner name<input name="name" required maxlength="160" class="mt-1 w-full rounded border-slate-300"></label>
        <label class="text-sm">Referral code<input name="code" required maxlength="50" class="mt-1 w-full rounded border-slate-300"></label>
        <label class="text-sm">Email<input type="email" name="email" class="mt-1 w-full rounded border-slate-300"></label>
        <label class="text-sm">Approved commission (%)<input type="number" name="approved_commission_percent" min="0" max="100" step="0.01" class="mt-1 w-full rounded border-slate-300"></label>
        <label class="text-sm sm:col-span-2">Notes<textarea name="notes" rows="2" class="mt-1 w-full rounded border-slate-300"></textarea></label>
        <button class="workspace-action sm:col-span-2">Add affiliate</button>
    </form>
    @else
    <p class="text-sm text-slate-600">Ask an administrator to grant <code>marketing.affiliates.manage</code> to add referral partners.</p>
    @endcan
</section>

<section class="card">
    <h2>Referral partner register</h2>
    <p class="muted">Codes are used in lead source attribution; the approved rate is a recorded agreement, not an invoice.</p>
    <div class="table-wrap">
        <table><thead><tr><th>Partner</th><th>Code</th><th>Approved rate</th></tr></thead><tbody>
        @forelse($affiliates as $affiliate)
        <tr><td>{{ $affiliate->name }}</td><td>{{ $affiliate->code }}</td><td>{{ $affiliate->approved_commission_percent === null ? '—' : $affiliate->approved_commission_percent.'%' }}</td></tr>
        @empty
        <tr><td colspan="3">No referral partners yet.</td></tr>
        @endforelse
        </tbody></table>
    </div>
    <div class="mt-4">{{ $affiliates->links() }}</div>
</section>
@endif

@if($section === 'consent')
<section class="card">
    <h2>Marketing contact preferences</h2>
    <p class="muted">Record opt-in evidence or withdrawal by channel. SMS preferences also synchronize with Module 09 suppression.</p>
    @can('marketing.consent.manage')
    <form method="POST" action="{{ route('marketing.consents.store') }}" class="grid gap-3">@csrf
        <div class="grid gap-3 sm:grid-cols-2">
            <label class="text-sm">Channel<select name="channel" class="mt-1 w-full rounded border-slate-300"><option value="email">Email</option><option value="sms">SMS</option></select></label>
            <label class="text-sm">Status<select name="status" class="mt-1 w-full rounded border-slate-300"><option value="opted_in">Opted in</option><option value="withdrawn">Withdrawn / opted out</option></select></label>
        </div>
        <label class="text-sm">Email or phone<input name="destination" required maxlength="255" class="mt-1 w-full rounded border-slate-300"></label>
        <label class="text-sm">Evidence source<input name="source" required maxlength="120" class="mt-1 w-full rounded border-slate-300" placeholder="Signed form, web opt-in, support request"></label>
        <button class="workspace-action">Save contact preference</button>
    </form>
    @else
    <p class="text-sm text-slate-600">Ask an administrator to grant <code>marketing.consent.manage</code> to manage marketing preferences.</p>
    @endcan
</section>

<section class="card">
    <h2>Recorded preferences</h2>
    <p class="muted">A withdrawal blocks the channel; opt-in requires a recorded evidence source.</p>
    <div class="table-wrap">
        <table><thead><tr><th>Channel / destination</th><th>Preference</th><th>Evidence</th></tr></thead><tbody>
        @forelse($consents as $consent)
        <tr><td>{{ strtoupper($consent->channel) }} · {{ $consent->destination }}</td><td>{{ $consent->status === 'opted_in' ? 'Opted in' : 'Withdrawn' }}</td><td>{{ $consent->source }}</td></tr>
        @empty
        <tr><td colspan="3">No marketing consent records yet.</td></tr>
        @endforelse
        </tbody></table>
    </div>
    <div class="mt-4">{{ $consents->links() }}</div>
</section>
@endif
</x-layouts.app>
