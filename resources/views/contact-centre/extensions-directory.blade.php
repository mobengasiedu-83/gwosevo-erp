@can('calls.view')
<section class="mb-5 min-w-0 rounded bg-white p-4 shadow-sm" aria-labelledby="pbx-extensions-heading">
    <div class="mb-4">
        <h2 id="pbx-extensions-heading" class="text-xl font-semibold">VitalPBX extensions</h2>
        <p class="mt-1 text-sm text-slate-500">Read-only directory imported from the configured PBX.</p>
    </div>

    @forelse($connections as $connection)
        @php($directory = data_get($connection->settings, 'extensions_directory', []))
        <div class="border-t border-slate-200 pt-4 not-first:mt-4">
            <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
                <div>
                    <h3 class="font-medium">{{ $connection->name }} <span class="text-xs font-normal text-slate-500">#{{ $connection->id }}</span></h3>
                    @if(data_get($connection->settings, 'extensions_synced_at'))
                        <p class="text-xs text-slate-500">Last synced {{ \Illuminate\Support\Carbon::parse(data_get($connection->settings, 'extensions_synced_at'))->format('Y-m-d H:i') }}</p>
                    @else
                        <p class="text-xs text-slate-500">Not synced yet</p>
                    @endif
                    @if(data_get($connection->settings, 'calls_synced_at'))
                        <p class="text-xs text-slate-500">Call history last synced {{ \Illuminate\Support\Carbon::parse(data_get($connection->settings, 'calls_synced_at'))->format('Y-m-d H:i') }}</p>
                    @endif
                </div>
                @can('calls.configure')
                    <div class="min-w-0 max-w-full overflow-x-auto p-1">
                        <form method="POST" action="{{ route('contact-centre.connections.calls.sync', $connection) }}" class="flex w-max items-center gap-2">
                            @csrf
                            <label for="pbx-lookback-{{ $connection->id }}" class="whitespace-nowrap">Lookback (days)</label>
                            <div class="w-20">
                                <input id="pbx-lookback-{{ $connection->id }}" name="lookback_days" type="number" min="1" max="365" value="{{ config('vitalpbx.cdr_initial_lookback_days', 7) }}">
                            </div>
                            <button type="submit" class="workspace-action workspace-action--compact whitespace-nowrap">Sync call history</button>
                            <button type="submit" class="workspace-action workspace-action--compact whitespace-nowrap" formaction="{{ route('contact-centre.connections.extensions.sync', $connection) }}" formnovalidate>Sync extensions</button>
                        </form>
                    </div>
                @endcan
            </div>

            @if(count($directory))
                <div class="table-wrap" role="region" aria-label="Extension directory for {{ $connection->name }}" tabindex="0">
                    <table>
                        <thead>
                            <tr>
                                <th scope="col">Extension</th>
                                <th scope="col">Name</th>
                                <th scope="col">Technology</th>
                                <th scope="col">Registration status</th>
                                <th scope="col">Mapped ERP user</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($directory as $extension)
                                @php($mapping = $connection->extensions->firstWhere('extension', $extension['extension'] ?? null))
                                <tr>
                                    <td class="font-medium tabular-nums">{{ $extension['extension'] ?? '—' }}</td>
                                    <td>{{ $extension['name'] ?: '—' }}</td>
                                    <td>{{ $extension['technology'] ?: '—' }}</td>
                                    <td>{{ $extension['status'] ?: '—' }}</td>
                                    <td>{{ $mapping?->user?->name ?? 'Not mapped' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="text-sm text-slate-500">No extension directory has been synced for this profile.</p>
            @endif
        </div>
    @empty
        <p class="text-sm text-slate-500">Create a PBX profile, then select <strong>Sync extensions</strong> to import the directory.</p>
    @endforelse
</section>
@endcan
