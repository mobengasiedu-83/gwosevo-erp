<section class="mb-5 rounded bg-white p-4 shadow-sm" aria-labelledby="pbx-profiles-heading">
    <h2 id="pbx-profiles-heading" class="text-xl font-semibold">PBX profiles</h2>
    <div class="mt-3 divide-y divide-slate-200">
        @forelse($connections as $connection)
            @php($editing = (string) old('editing_profile') === (string) $connection->id)
            <article class="py-3" aria-labelledby="pbx-profile-{{ $connection->id }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h3 id="pbx-profile-{{ $connection->id }}" class="font-semibold">{{ $connection->name }} <span class="text-xs font-normal text-slate-500">#{{ $connection->id }}</span></h3>
                        <p class="mt-1 text-xs text-slate-500">
                            {{ $connection->is_active ? 'Signed events enabled' : 'Signed events disabled' }}
                            · {{ $connection->extensions->count() }} mapped
                            · {{ number_format($connection->call_records_count) }} linked calls
                        </p>
                    </div>
                    <div class="inline-actions">
                        @if($connection->is_active)
                            <form method="POST" action="{{ route('contact-centre.connections.deactivate', $connection) }}">
                                @csrf
                                <button class="workspace-action workspace-action--compact">Disable signed events</button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('contact-centre.connections.activate', $connection) }}">
                                @csrf
                                <button class="workspace-action workspace-action--compact">Enable signed events</button>
                            </form>
                        @endif
                        <form method="POST" action="{{ route('contact-centre.connections.destroy', $connection) }}"
                            data-confirm="Delete {{ $connection->name }} (#{{ $connection->id }})? This removes its extension mappings and stops sync and dialing through this profile. Imported calls are kept.">
                            @csrf
                            @method('DELETE')
                            <button class="workspace-action workspace-action--compact">Delete profile</button>
                        </form>
                    </div>
                </div>

                <details class="mt-2" @if($editing) open @endif>
                    <summary class="font-semibold">Edit profile</summary>
                    <form method="POST" action="{{ route('contact-centre.connections.update', $connection) }}" class="form-grid">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="editing_profile" value="{{ $connection->id }}">
                        <label>Profile name<input name="name" required maxlength="120" value="{{ $editing ? old('name') : $connection->name }}"></label>
                        <label>HTTPS API base URL
                            <input name="base_url" type="url" maxlength="255" value="{{ $editing ? old('base_url') : $connection->base_url }}">
                            <span class="form-help">Leave blank to use the server URL.</span>
                        </label>
                        <label class="wide">New API token
                            <input name="api_token" type="password" autocomplete="new-password" maxlength="4000">
                            <span class="form-help">Leave blank to keep the current token configuration.</span>
                        </label>
                        <button class="workspace-action workspace-action--primary">Save profile</button>
                    </form>
                </details>
            </article>
        @empty
            <p class="py-3 text-sm text-slate-500">No PBX profiles configured.</p>
        @endforelse
    </div>

    <details class="mt-3" @if(old('creating_profile')) open @endif>
        <summary class="font-semibold">Add profile</summary>
        <form method="POST" action="{{ route('contact-centre.connections.store') }}" class="form-grid">
            @csrf
            <input type="hidden" name="creating_profile" value="1">
            <label>Profile name<input name="name" required maxlength="120" value="{{ old('creating_profile') ? old('name') : '' }}"></label>
            <label>HTTPS API base URL
                <input name="base_url" type="url" maxlength="255" value="{{ old('creating_profile') ? old('base_url') : config('vitalpbx.base_url') }}">
            </label>
            <label class="wide">API token
                <input name="api_token" type="password" autocomplete="new-password" maxlength="4000">
                <span class="form-help">Leave blank to use the server token.</span>
            </label>
            <button class="workspace-action">Create profile</button>
            <p class="wide text-xs text-slate-500">Signed events start disabled. Enable them once you have configured the approved PBX event feed.</p>
        </form>
    </details>
</section>
