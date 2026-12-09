@php
    // One standalone dialog per platform. Each connector owns its credentials, connections and
    // add form so a platform is configured on its own instead of inside a shared group dialog.
    $platformDialogId = 'platform-'.\Illuminate\Support\Str::slug($providerKey).'-dialog';
    $platformConnections = $marketingPlatformConnections->where('provider', $providerKey);
@endphp
<dialog id="{{ $platformDialogId }}" class="connector-dialog" data-connector-dialog aria-labelledby="{{ $platformDialogId }}-title">
    <div class="connector-dialog-panel">
        <header class="connector-dialog-header">
            <div>
                <span class="connector-dialog-eyebrow">{{ $categoryName }} · read-only connector</span>
                <h2 id="{{ $platformDialogId }}-title">{{ $definition['name'] }}</h2>
                <p>{{ $definition['retrieves'] }}. Priority: {{ $definition['priority'] }} · <a class="underline" href="{{ $definition['docs'] }}" target="_blank" rel="noopener noreferrer">{{ $definition['name'] }} API documentation</a></p>
            </div>
            <button type="button" class="connector-dialog-close workspace-action" data-connector-close aria-label="Close {{ $definition['name'] }} settings">Close</button>
        </header>
        <div class="connector-dialog-body">
            <p class="rounded-lg bg-slate-50 p-3 text-sm text-slate-600">This configuration only reads {{ $definition['name'] }}. Credentials are encrypted at rest and are never displayed again after saving. <strong>Check access</strong> verifies them with {{ $definition['name'] }} and keeps only a small figure snapshot (account totals for the last seven complete days where the provider reports at that grain). Nothing is ever written back to {{ $definition['name'] }}.</p>
            @can('marketing.analytics.view')
            <p class="mt-2 rounded-lg bg-slate-50 p-3 text-sm text-slate-600"><a class="underline" href="{{ route('marketing.insights.category', $definition['category']) }}">Open the {{ $categoryName }} dashboard</a> to compare the stored figures across accounts, or the <a class="underline" href="{{ route('marketing.connectors.index') }}">Connector Reporting dashboard</a> for a per-account report page and reading history.</p>
            @endcan

            <h3 class="mt-5 text-lg font-semibold">{{ $definition['name'] }} connections</h3>
            <p class="mt-1 text-sm text-slate-500">{{ $platformConnections->count() }} connection(s) registered for this organization.</p>

            @if($platformConnections->isEmpty())
            <p class="mt-3 text-sm text-slate-500">No {{ $definition['name'] }} connection is registered for this organization.</p>
            @else
            <div class="mt-4 space-y-3">

                @foreach($platformConnections as $connection)
                @php($figures = is_array($connection->last_summary['figures'] ?? null) ? $connection->last_summary['figures'] : [])
                <article class="rounded-xl border border-slate-200 p-4">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div>
                            <p class="font-semibold break-all">{{ $connection->account_identifier }}</p>
                            <p class="mt-1 text-sm text-slate-600">{{ filled($connection->label) ? $connection->label.' · ' : '' }}{{ $connection->last_checked_at ? 'Checked '.$connection->last_checked_at->diffForHumans() : 'Never checked' }}</p>
                        </div>
                        <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $connection->is_active ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">{{ $connection->is_active ? 'Enabled' : 'Disabled' }}</span>
                    </div>
                    @if(filled($connection->last_error))<p class="mt-2 text-sm text-rose-700">Last check: {{ $connection->last_error }}</p>@endif
                    @if(filled($connection->last_summary['summary'] ?? null))<p class="mt-2 text-sm text-slate-600">{{ $connection->last_summary['summary'] }}</p>@endif
                    @if($figures !== [])
                    <div class="mt-3 grid gap-2 sm:grid-cols-2">@foreach($figures as $figureLabel => $figureValue)<div class="rounded bg-slate-50 p-2"><p class="text-xs text-slate-500">{{ $figureLabel }}</p><p class="text-sm font-semibold">{{ $figureValue }}</p></div>@endforeach</div>
                    @endif
                    <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2">
                        <form method="POST" action="{{ route('integrations.marketing-platforms.check', $connection->id) }}">@csrf<button class="workspace-action workspace-action--primary">Check access</button></form>
                        @if($canManageProvider)
                        <form method="POST" action="{{ route('integrations.connections.status', ['provider' => 'marketing_platform', 'connectionId' => $connection->id]) }}" @if($connection->is_active) data-confirm="Disable this {{ $definition['name'] }} connection? The saved credentials are kept and no report is read while it is disabled." @endif>@csrf @method('PUT')<button class="text-sm font-medium {{ $connection->is_active ? 'text-amber-700' : 'text-emerald-700' }} hover:underline">{{ $connection->is_active ? 'Disable connection' : 'Enable connection' }}</button></form>
                        <form method="POST" action="{{ route('integrations.marketing-platforms.destroy', $connection->id) }}" data-confirm="Permanently remove this {{ $definition['name'] }} connection and its encrypted credentials? Use Disable to pause it without deleting the credentials.">@csrf @method('DELETE')<button class="text-sm font-medium text-rose-700 hover:underline">Remove connection</button></form>
                        @endif
                    </div>
                    @if($canManageProvider)
                    <details class="mt-3">
                        <summary class="cursor-pointer text-sm font-medium text-slate-700">Replace credentials</summary>
                        <form method="POST" action="{{ route('integrations.marketing-platforms.credentials.update', $connection->id) }}" class="mt-3 space-y-3">@csrf @method('PUT')
                            @foreach($definition['fields'] as $field => $config)
                            <label class="block text-sm">{{ $config['label'] }}<input type="password" name="credentials[{{ $field }}]" maxlength="2000" autocomplete="new-password" class="mt-1 w-full rounded-lg border-slate-300" placeholder="Leave blank to keep the saved value">@if(filled($config['help'] ?? null))<span class="mt-1 block text-xs text-slate-500">{{ $config['help'] }}</span>@endif</label>
                            @endforeach
                            <p class="text-xs text-slate-500">Blank fields keep the value already stored. At least one field must change; saved values are never shown back to you.</p>
                            <button class="workspace-action">Save credentials</button>
                        </form>
                    </details>
                    @endif
                </article>
                @endforeach
            </div>
            @endif

            @if($canManageProvider)
            <details class="mt-5">
                <summary class="cursor-pointer text-sm font-medium text-slate-700">Add {{ $definition['name'] }} connection</summary>
                <form method="POST" action="{{ route('integrations.marketing-platforms.store') }}" class="mt-3 space-y-3">@csrf @method('PUT')
                    <input type="hidden" name="provider" value="{{ $providerKey }}">
                    <label class="block text-sm">{{ $definition['identifier']['label'] }}<input name="account_identifier" required maxlength="190" placeholder="{{ $definition['identifier']['placeholder'] }}" class="mt-1 w-full rounded-lg border-slate-300"><span class="mt-1 block text-xs text-slate-500">{{ $definition['identifier']['help'] }}</span></label>
                    @foreach($definition['fields'] as $field => $config)
                    <label class="block text-sm">{{ $config['label'] }}<input type="password" name="credentials[{{ $field }}]" maxlength="2000" autocomplete="new-password" class="mt-1 w-full rounded-lg border-slate-300" @required($config['required'] ?? false)>@if(filled($config['help'] ?? null))<span class="mt-1 block text-xs text-slate-500">{{ $config['help'] }}</span>@endif</label>
                    @endforeach
                    <label class="block text-sm">Display label (optional)<input name="label" maxlength="120" placeholder="e.g. UK storefront" class="mt-1 w-full rounded-lg border-slate-300"></label>
                    <p class="text-xs text-slate-500">Secrets are encrypted at rest and are never rendered back in this screen. Use Check access after saving to confirm the values work.</p>
                    <button class="workspace-action">Save {{ $definition['name'] }} connection</button>
                </form>
            </details>
            @else
            <p class="mt-5 text-sm text-slate-600">A user with the {{ $categoryName }} manage permission (for example <code>integrations.category.{{ $definition['category'] }}.manage</code>) can add, rotate, disable, enable, remove or check this connection.</p>
            @endif
        </div>
    </div>
</dialog>
