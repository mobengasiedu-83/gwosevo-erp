@php
    $marketingCategoryName = $connectorCategories[$marketingCategory] ?? 'Marketing';
    $marketingProviders = array_filter($marketingPlatformCatalog, fn ($definition) => $definition['category'] === $marketingCategory);
@endphp
<dialog id="{{ $marketingDialogId }}" class="connector-dialog" data-connector-dialog aria-labelledby="{{ $marketingDialogId }}-title">
    <div class="connector-dialog-panel">
        <header class="connector-dialog-header"><div><span class="connector-dialog-eyebrow">{{ $marketingEyebrow }}</span><h2 id="{{ $marketingDialogId }}-title">{{ $marketingTitle }}</h2><p>{{ $marketingDescription }}</p></div><button type="button" class="connector-dialog-close workspace-action" data-connector-close aria-label="Close {{ $marketingCategoryName }} connectors">Close</button></header>
        <div class="connector-dialog-body">
            <p class="rounded-lg bg-slate-50 p-3 text-sm text-slate-600">Every platform in this group is read-only. Credentials are encrypted at rest and are never displayed again after saving. <strong>Check access</strong> verifies them with the provider and keeps only a small figure snapshot (account totals for the last seven complete days where the provider reports at that grain).</p>
            @can('marketing.analytics.view')
            <p class="mt-2 rounded-lg bg-slate-50 p-3 text-sm text-slate-600"><a class="underline" href="{{ route('marketing.insights.category', $marketingCategory) }}">Open the {{ $marketingCategoryName }} dashboard</a> to compare the stored figures across accounts and refresh every connection in this group in one step.</p>
            @endcan

            @foreach($marketingProviders as $providerKey => $definition)
            @php($providerConnections = $marketingPlatformConnections->where('provider', $providerKey))
            <section class="mt-5 rounded-xl border border-slate-200 p-4" aria-labelledby="marketing-{{ $providerKey }}-title">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 id="marketing-{{ $providerKey }}-title" class="text-lg font-semibold">{{ $definition['name'] }}</h3>
                        <p class="mt-1 text-sm text-slate-600">{{ $definition['retrieves'] }}</p>
                        <p class="mt-1 text-xs text-slate-500">Priority: {{ $definition['priority'] }} · <a class="underline" href="{{ $definition['docs'] }}" target="_blank" rel="noopener noreferrer">Provider API documentation</a></p>
                    </div>
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">{{ $providerConnections->count() }} connection(s)</span>
                </div>

                @if($providerConnections->isEmpty())
                <p class="mt-3 text-sm text-slate-500">No {{ $definition['name'] }} connection is registered for this organization.</p>
                @else
                <div class="mt-4 space-y-3">
                    @foreach($providerConnections as $connection)
                    @php($figures = is_array($connection->last_summary['figures'] ?? null) ? $connection->last_summary['figures'] : [])
                    <article class="rounded-lg border border-slate-200 p-3">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <p class="font-medium break-all">{{ $connection->account_identifier }}</p>
                                <p class="text-xs text-slate-500">{{ filled($connection->label) ? $connection->label.' · ' : '' }}{{ $connection->last_checked_at ? 'Checked '.$connection->last_checked_at->diffForHumans() : 'Never checked' }}</p>
                            </div>
                            <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $connection->is_active ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">{{ $connection->is_active ? 'Enabled' : 'Disabled' }}</span>
                        </div>
                        @if(filled($connection->last_error))<p class="mt-2 text-sm text-rose-700">Last check: {{ $connection->last_error }}</p>@endif
                        @if(filled($connection->last_summary['summary'] ?? null))<p class="mt-2 text-sm text-slate-600">{{ $connection->last_summary['summary'] }}</p>@endif
                        @if($figures !== [])
                        <div class="mt-2 grid gap-2 sm:grid-cols-2">@foreach($figures as $figureLabel => $figureValue)<div class="rounded bg-slate-50 p-2"><p class="text-xs text-slate-500">{{ $figureLabel }}</p><p class="text-sm font-semibold">{{ $figureValue }}</p></div>@endforeach</div>
                        @endif
                        <div class="mt-3 flex flex-wrap items-center gap-3">
                            <form method="POST" action="{{ route('integrations.marketing-platforms.check', $connection->id) }}">@csrf<button class="text-sm font-medium text-emerald-700 hover:underline">Check access</button></form>
                            @if($marketingCanManage)
                            <form method="POST" action="{{ route('integrations.connections.status', ['provider' => 'marketing_platform', 'connectionId' => $connection->id]) }}" @if($connection->is_active) data-confirm="Disable this {{ $definition['name'] }} connection? The saved credentials are kept and no report is read while it is disabled." @endif>@csrf @method('PUT')<button class="text-sm font-medium {{ $connection->is_active ? 'text-amber-700' : 'text-emerald-700' }} hover:underline">{{ $connection->is_active ? 'Disable' : 'Enable' }}</button></form>
                            <form method="POST" action="{{ route('integrations.marketing-platforms.destroy', $connection->id) }}" data-confirm="Permanently remove this {{ $definition['name'] }} connection and its encrypted credentials? Use Disable to pause it without deleting the credentials.">@csrf @method('DELETE')<button class="text-sm font-medium text-rose-700 hover:underline">Remove</button></form>
                            @endif
                        </div>
                        @if($marketingCanManage)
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

                @if($marketingCanManage)
                <details class="mt-4">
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
                <p class="mt-4 text-sm text-slate-600">A user with the {{ $marketingCategoryName }} manage permission can add or change connections.</p>
                @endif
            </section>
            @endforeach
        </div>
    </div>
</dialog>

