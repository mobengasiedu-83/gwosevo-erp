<x-layouts.app>
<div class="mb-6 flex flex-wrap items-end justify-between gap-4">
    <div>
        <p class="text-sm text-slate-500">Marketing &amp; Digital Analytics / Module 10</p>
        <h1 class="text-3xl font-bold">Website &amp; app analytics</h1>
        <p class="mt-1 max-w-3xl text-slate-600">Read-only Google Analytics 4 figures for this organization. The ERP asks Google for aggregate totals, channel groups and daily counts only. It never sends ERP data to Google Analytics, never requests visitor-level identifiers, and stores nothing that identifies an individual visitor.</p>
    </div>
    @if($canManage && $connections->isNotEmpty())
    <form method="POST" action="{{ route('marketing.analytics.sync') }}">@csrf
        @if($selected)<input type="hidden" name="connection" value="{{ $selected->id }}">@endif
        <button class="workspace-action workspace-action--primary">Load latest 28-day figures</button>
    </form>
    @endif
</div>

@if($connections->isEmpty())
<section class="rounded bg-white p-5 shadow-sm">
    <h2 class="text-xl font-semibold">No GA4 property is connected yet</h2>
    <p class="mt-2 text-sm text-slate-600">A property connection must exist before any analytics can be displayed. Configuration belongs to Integration &amp; API Management → <strong>Connector settings</strong> → Google Analytics 4, where an administrator saves the shared Google OAuth application and a role with Analytics &amp; Reporting manage access adds the GA4 property IDs.</p>
    @can('integrations.view')
    <a class="workspace-action mt-4 inline-flex" href="{{ route('integrations.sections', ['section' => 'connectors']) }}">Open connector settings</a>
    @endcan
</section>
@else

@if(! $configured)
<p class="mb-4 rounded border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">The shared Google OAuth application is not configured, so no figures can be requested yet. A super administrator configures it in Integration &amp; API Management → Connector settings.</p>
@endif

@if($connections->count() > 1)
<form method="GET" action="{{ route('marketing.analytics.index') }}" class="mb-5 flex flex-wrap items-end gap-3 rounded bg-white p-4 shadow-sm">
    <label class="text-sm">Product / property
        <select name="connection" class="mt-1 w-full min-w-64 rounded border-slate-300" onchange="this.form.submit()">
            <option value="">All connected properties</option>
            @foreach($connections as $connection)
            <option value="{{ $connection->id }}" @selected($selected?->id === $connection->id)>{{ $connection->product_name ?: 'GA4 Property '.$connection->property_id }}</option>
            @endforeach
        </select>
    </label>
    <noscript><button class="workspace-action">Apply filter</button></noscript>
    <p class="text-xs text-slate-500">Reports cover the last 28 complete days (up to yesterday).</p>
</form>
@endif

<section class="mb-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
    @foreach(['sessions' => 'Sessions', 'active_users' => 'Active users', 'conversions' => 'Key events'] as $metric => $label)
    @php
        $change = $summary['changes'][$metric];
    @endphp
    <div class="rounded bg-white p-4 shadow-sm">
        <p class="text-sm text-slate-500">{{ $label }}</p>
        <p class="mt-1 text-2xl font-semibold">{{ number_format($summary['totals'][$metric]) }}</p>
        <p class="mt-1 text-xs {{ $change !== null && $change < 0 ? 'text-rose-700' : 'text-slate-500' }}">
            @if($change === null)
            No comparable previous period (previous: {{ number_format($summary['previous'][$metric]) }})
            @else
            {{ $change > 0 ? '+' : '' }}{{ $change }}% vs previous 28 days ({{ number_format($summary['previous'][$metric]) }})
            @endif
        </p>
    </div>
    @endforeach
</section>

@if(count($summary['trend']) > 1)
@php
    $trendPoints = $summary['trend'];
    $peak = max(1, max(array_column($trendPoints, 'sessions')));
    $chartWidth = 640;
    $chartHeight = 160;
    $pointCount = count($trendPoints);
    $coordinates = [];
    foreach ($trendPoints as $index => $point) {
        $coordinates[] = round($index * ($chartWidth - 20) / max(1, $pointCount - 1) + 10, 1).','.round($chartHeight - 16 - ($point['sessions'] / $peak) * ($chartHeight - 32), 1);
    }
@endphp
<section class="mb-5 rounded bg-white p-5 shadow-sm">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="text-xl font-semibold">Daily sessions</h2>
        <p class="text-xs text-slate-500">{{ $trendPoints[0]['date'] }} to {{ $trendPoints[$pointCount - 1]['date'] }} · highest day {{ number_format($peak) }} sessions</p>
    </div>
    <svg viewBox="0 0 {{ $chartWidth }} {{ $chartHeight }}" role="img" aria-label="Daily sessions for the last 28 complete days" class="mt-4 h-40 w-full">
        <polyline fill="none" stroke="#449e37" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" points="{{ implode(' ', $coordinates) }}"/>
    </svg>
</section>
@endif

<section class="mb-5 rounded bg-white p-5 shadow-sm">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h2 class="text-xl font-semibold">Traffic acquisition by channel</h2>
        <p class="text-xs text-slate-500">{{ $summary['captured_at'] ? 'Stored snapshot from '.$summary['captured_at']->format('Y-m-d H:i') : 'No snapshot stored yet' }}</p>
    </div>
    @if($summary['channels'] === [])
    <p class="mt-3 text-sm text-slate-600">No channel data is stored yet. {{ $canManage ? 'Use “Load latest 28-day figures” to request the report from Google Analytics.' : 'A user with marketing.analytics.manage can request the read-only report from Google Analytics.' }}</p>
    @else
    <div class="mt-4 overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead class="bg-slate-100 text-slate-600"><tr><th class="p-3">Channel group</th><th class="p-3">Sessions</th><th class="p-3">Share</th><th class="p-3">Active users</th><th class="p-3">Key events</th></tr></thead>
            <tbody>
                @foreach($summary['channels'] as $channel)
                <tr class="border-t">
                    <td class="p-3">{{ $channel['channel'] }}</td>
                    <td class="p-3">{{ number_format($channel['sessions']) }}</td>
                    <td class="p-3">{{ $summary['totals']['sessions'] > 0 ? round($channel['sessions'] / $summary['totals']['sessions'] * 100, 1) : 0 }}%</td>
                    <td class="p-3">{{ number_format($channel['active_users']) }}</td>
                    <td class="p-3">{{ number_format($channel['conversions']) }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</section>

<section class="mb-5 rounded bg-white p-5 shadow-sm">
    <h2 class="text-xl font-semibold">Performance by product</h2>
    <p class="mb-4 mt-1 text-sm text-slate-500">Each row is one connected GA4 property. Sessions are summed across properties, so overlapping users are not de-duplicated.</p>
    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead class="bg-slate-100 text-slate-600"><tr><th class="p-3">Product</th><th class="p-3">Platform</th><th class="p-3">Sessions</th><th class="p-3">Active users</th><th class="p-3">Key events</th><th class="p-3">Sync</th><th class="p-3">Latest snapshot</th><th class="p-3">Google</th></tr></thead>
            <tbody>
                @foreach($summary['products'] as $product)
                <tr class="border-t">
                    <td class="p-3"><span class="font-semibold">{{ $product['name'] }}</span><small class="block text-slate-500">Property {{ $product['property_id'] }}</small></td>
                    <td class="p-3">{{ $product['platform'] ?: 'Not mapped' }}</td>
                    <td class="p-3">{{ number_format($product['sessions']) }}</td>
                    <td class="p-3">{{ number_format($product['active_users']) }}</td>
                    <td class="p-3">{{ number_format($product['conversions']) }}</td>
                    <td class="p-3">{{ $product['sync_frequency'] }}<small class="block text-slate-500">{{ $product['connected'] ? 'Google account connected' : 'Google account not connected' }}</small></td>
                    <td class="p-3">{{ $product['captured_at']?->format('Y-m-d H:i') ?: '—' }}</td>
                    <td class="p-3"><a class="text-sm font-medium text-indigo-700 hover:underline" rel="noopener" target="_blank" href="https://analytics.google.com/analytics/web/#/p{{ $product['property_id'] }}/reports/intelligenthome">Open</a></td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>

<section class="rounded bg-white p-5 shadow-sm">
    <h2 class="text-xl font-semibold">Property mapping and sync settings</h2>
    <p class="mb-4 mt-1 text-sm text-slate-500">Map each GA4 property to the product it measures so business users select a product name instead of a property ID. Scheduling only decides when the ERP stores a new read-only snapshot; it never changes anything in Google Analytics.</p>
    <div class="grid gap-4 xl:grid-cols-2">
        @foreach($connections as $connection)
        <article class="rounded border border-slate-200 p-4">
            <p class="font-semibold">GA4 Property {{ $connection->property_id }}</p>
            <p class="mt-1 text-sm text-slate-600">{{ filled($connection->refresh_token) ? 'Connected' : 'Google account not connected' }} · Last report: {{ $connection->last_reported_at?->format('Y-m-d H:i') ?: 'not run yet' }} · Last snapshot: {{ $connection->last_synced_at?->format('Y-m-d H:i') ?: 'not stored yet' }}</p>
            @if(filled($connection->last_error))
            <p class="mt-2 rounded bg-rose-50 p-2 text-xs text-rose-800">Last request error: {{ $connection->last_error }}</p>
            @endif
            @if($canManage)
            <form method="POST" action="{{ route('marketing.analytics.mapping', $connection->id) }}" class="mt-3 grid gap-3 sm:grid-cols-2">@csrf @method('PUT')
                <label class="text-sm sm:col-span-2">Product name<input name="product_name" maxlength="120" value="{{ old('product_name', $connection->product_name) }}" class="mt-1 w-full rounded border-slate-300" placeholder="mCini"></label>
                <label class="text-sm">Platform<select name="platform" class="mt-1 w-full rounded border-slate-300"><option value="">Not mapped</option>@foreach($platforms as $key => $label)<option value="{{ $key }}" @selected($connection->platform === $key)>{{ $label }}</option>@endforeach</select></label>
                <label class="text-sm">Sync frequency<select name="sync_frequency" required class="mt-1 w-full rounded border-slate-300">@foreach($frequencies as $key => $label)<option value="{{ $key }}" @selected($connection->sync_frequency === $key)>{{ $label }}</option>@endforeach</select></label>
                <label class="text-sm">Business owner<input name="business_owner" maxlength="120" value="{{ old('business_owner', $connection->business_owner) }}" class="mt-1 w-full rounded border-slate-300" placeholder="Marketing"></label>
                <label class="text-sm">Technical owner<input name="technical_owner" maxlength="120" value="{{ old('technical_owner', $connection->technical_owner) }}" class="mt-1 w-full rounded border-slate-300" placeholder="Commercial Technical"></label>
                <button class="workspace-action sm:col-span-2">Save mapping</button>
            </form>
            @else
            <dl class="mt-3 grid gap-1 text-sm text-slate-600">
                <div><dt class="inline font-medium">Product:</dt> <dd class="inline">{{ $connection->product_name ?: 'Not mapped' }}</dd></div>
                <div><dt class="inline font-medium">Platform:</dt> <dd class="inline">{{ $platforms[$connection->platform] ?? 'Not mapped' }}</dd></div>
                <div><dt class="inline font-medium">Business owner:</dt> <dd class="inline">{{ $connection->business_owner ?: 'Not assigned' }}</dd></div>
                <div><dt class="inline font-medium">Technical owner:</dt> <dd class="inline">{{ $connection->technical_owner ?: 'Not assigned' }}</dd></div>
                <div><dt class="inline font-medium">Sync:</dt> <dd class="inline">{{ $frequencies[$connection->sync_frequency] ?? 'On demand only' }}</dd></div>
            </dl>
            @endif
        </article>
        @endforeach
    </div>
    <p class="mt-4 text-xs text-slate-500">Google Analytics processing delays mean the newest days may still change. Conversions and revenue attribution, advertising cost, and return on investment need additional advertising or finance integrations that this module does not include.</p>
</section>
@endif
</x-layouts.app>
