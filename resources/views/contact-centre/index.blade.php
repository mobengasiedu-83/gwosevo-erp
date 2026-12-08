<x-layouts.app>
    <div class="mb-6">
        <p class="text-sm text-slate-500">Operations / Module 07</p>
        <h1 class="text-3xl font-bold">Contact centre</h1>
        <p class="mt-1 text-sm text-slate-600">Call activity, customer matching, agent availability and quality reviews.</p>
    </div>

    @can('calls.supervise')
        <section class="mb-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-4" aria-label="Today's call activity">
            @foreach(['Calls today' => $stats['total'], 'Answered' => $stats['answered'], 'Abandoned' => $stats['abandoned'], 'Average wait' => $stats['avg_wait'].' sec'] as $label => $value)
                <div class="rounded bg-white p-4 shadow-sm">
                    <p class="text-sm text-slate-500">{{ $label }}</p>
                    <p class="mt-1 text-2xl font-semibold tabular-nums">{{ $value }}</p>
                </div>
            @endforeach
        </section>
    @endcan

    @include('contact-centre.extensions-directory', ['connections' => $connections])

    <div class="grid items-start gap-5 xl:grid-cols-3">
        <section class="min-w-0 rounded bg-white p-4 shadow-sm xl:col-span-2" aria-labelledby="call-records-heading">
            <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
                <h2 id="call-records-heading" class="text-xl font-semibold">Call records</h2>
                <form class="form-inline" role="search" aria-label="Filter call records">
                    <label>Queue
                        <select name="queue">
                            <option value="">All queues</option>
                            @foreach($queues as $queue)
                                <option @selected(request('queue') === $queue)>{{ $queue }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Outcome
                        <select name="status">
                            <option value="">All outcomes</option>
                            @foreach(['answered', 'missed', 'abandoned'] as $status)
                                    <option value="{{ $status }}" @selected(request('status') === $status)>{{ ucfirst($status) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="workspace-action workspace-action--compact">Filter</button>
                </form>
            </div>

            <div class="table-wrap" role="region" aria-labelledby="call-records-heading" tabindex="0">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Time</th>
                            <th scope="col">Direction / number</th>
                            <th scope="col">Queue / agent</th>
                            <th scope="col">Customer</th>
                            <th scope="col">Status / wait</th>
                            <th scope="col">Disposition</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($calls as $call)
                            <tr>
                                <td class="tabular-nums">
                                    @if($call->started_at)
                                        <time datetime="{{ $call->started_at->toIso8601String() }}">
                                            <span class="block whitespace-nowrap">{{ $call->started_at->format('Y-m-d') }}</span>
                                            <span class="text-slate-500">{{ $call->started_at->format('H:i') }}</span>
                                        </time>
                                    @endif
                                </td>
                                <td>{{ ucfirst($call->direction) }}<small class="block whitespace-nowrap text-slate-500">{{ $call->direction === 'inbound' ? $call->from_number : $call->to_number }}</small></td>
                                <td>{{ $call->queue ?: '—' }}<small class="block text-slate-500">{{ $call->agent?->name ?: '—' }}</small></td>
                                <td>{{ trim($call->contact?->first_name.' '.$call->contact?->last_name) ?: ($call->account?->name ?: 'Unmatched') }}</td>
                                <td>{{ ucfirst($call->status) }}<small class="block whitespace-nowrap text-slate-500">{{ $call->wait_seconds }} sec wait</small></td>
                                <td class="break-words">
                                    <p>{{ $call->disposition ?: '—' }}</p>
                                    @can('calls.disposition')
                                        <details class="mt-1">
                                            <summary class="whitespace-nowrap">Edit disposition</summary>
                                            <form method="POST" action="{{ route('contact-centre.calls.disposition', $call) }}" class="stack-form min-w-48">
                                                @csrf
                                                @method('PUT')
                                                <label>Outcome<input name="disposition" value="{{ $call->disposition }}" required></label>
                                                <label>Notes<textarea name="notes" rows="2">{{ $call->notes }}</textarea></label>
                                                <label>Follow-up<input type="datetime-local" name="follow_up_at" value="{{ $call->follow_up_at?->format('Y-m-d\TH:i') }}"></label>
                                                <button class="workspace-action workspace-action--compact">Save</button>
                                            </form>
                                        </details>
                                    @endcan
                                    @if($call->recording_reference && auth()->user()->can('calls.recordings.view'))
                                        <small class="mt-1 block text-slate-500">Recording ref: {{ $call->recording_reference }} @if($call->recording_expires_at) · Expires {{ $call->recording_expires_at->format('Y-m-d') }}@endif</small>
                                    @endif
                                    @can('calls.qa.manage')
                                        @if($forms->isNotEmpty())
                                            <details class="mt-1">
                                                <summary class="whitespace-nowrap">Evaluate call</summary>
                                                <form method="POST" action="{{ route('contact-centre.calls.evaluate', $call) }}" class="stack-form min-w-48">
                                                    @csrf
                                                    <input type="hidden" name="form_id" value="{{ $forms->first()->id }}">
                                                    <p class="text-xs font-medium">{{ $forms->first()->name }}</p>
                                                    @foreach($forms->first()->criteria as $criterion)
                                                        <label>{{ $criterion }}
                                                            <select name="scores[]" required>
                                                                <option value="">Score 0–5</option>
                                                                @for($score = 0; $score <= 5; $score++)
                                                                    <option value="{{ $score }}">{{ $score }}</option>
                                                                @endfor
                                                            </select>
                                                        </label>
                                                    @endforeach
                                                    <label>QA notes<textarea name="notes" rows="2"></textarea></label>
                                                    <button class="workspace-action workspace-action--compact">Save evaluation</button>
                                                </form>
                                            </details>
                                        @endif
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6">No call records match the current filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($calls->hasPages())
                <div class="mt-4">{{ $calls->links() }}</div>
            @endif
        </section>

        <aside class="grid min-w-0 items-start gap-5 sm:grid-cols-2 xl:grid-cols-1">
            @can('calls.dial')
                <section class="rounded bg-white p-4 shadow-sm">
                    <h2 class="mb-1 text-lg font-semibold">Click to dial</h2>
                    <p class="text-sm text-slate-500">Your mapped extension rings first. After you answer, VitalPBX calls the destination.</p>
                    @if($dialMappings->isNotEmpty())
                        <form method="POST" action="{{ route('contact-centre.calls.dial') }}" class="stack-form" onsubmit="return confirm('Place a call to the destination entered?')">
                            @csrf
                            <label>Your extension
                                <select name="extension_id" required>
                                    @foreach($dialMappings as $mapping)
                                        <option value="{{ $mapping->id }}" @selected(old('extension_id') == $mapping->id)>{{ $mapping->connection->name }} · {{ $mapping->extension }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label>Destination<input name="destination" required inputmode="tel" pattern="[0-9*#+]{2,32}" value="{{ old('destination') }}" placeholder="Phone number or extension"></label>
                            <button class="workspace-action workspace-action--primary">Dial</button>
                        </form>
                    @else
                        <p class="mt-3 text-sm text-slate-500">Ask an administrator to map your ERP user to a VitalPBX extension.</p>
                    @endif
                </section>
            @endcan

            <section class="rounded bg-white p-4 shadow-sm">
                <h2 class="text-lg font-semibold">Log call</h2>
                @can('calls.disposition')
                    <form method="POST" action="{{ route('contact-centre.calls.store') }}" class="stack-form">
                        @csrf
                        <div class="form-row">
                            <label>Direction
                                <select name="direction" required><option value="inbound">Inbound</option><option value="outbound">Outbound</option></select>
                            </label>
                            <label>Status
                                <select name="status" required><option value="answered">Answered</option><option value="missed">Missed</option><option value="abandoned">Abandoned</option></select>
                            </label>
                        </div>
                        <div class="form-row">
                            <label>From number<input name="from_number" type="tel"></label>
                            <label>To number<input name="to_number" type="tel"></label>
                        </div>
                        <label>Queue<input name="queue"></label>
                        <label>Started at<input type="datetime-local" name="started_at" required value="{{ now()->format('Y-m-d\TH:i') }}"></label>
                        <div class="form-row">
                            <label>Wait (seconds)<input type="number" min="0" name="wait_seconds"></label>
                            <label>Duration (seconds)<input type="number" min="0" name="duration_seconds"></label>
                        </div>
                        <label>Disposition<input name="disposition"></label>
                        <label>Call notes<textarea name="notes" rows="3"></textarea></label>
                        <button class="workspace-action workspace-action--primary">Save call</button>
                    </form>
                @else
                    <p class="mt-3 text-sm text-slate-500">Call logging permission is required.</p>
                @endcan
            </section>

            @can('calls.supervise')
                <section class="rounded bg-white p-4 shadow-sm">
                    <h2 class="mb-3 text-lg font-semibold">Agent activity</h2>
                    @forelse($agents as $agent)
                        @foreach($agent->pbxExtensions as $extension)
                            <p class="border-t border-slate-200 py-2 text-sm">
                                <strong>{{ $agent->name }}</strong> · {{ $extension->extension }}
                                <span class="block text-slate-500">{{ $extension->queue ?: 'No queue' }} · {{ ucfirst($extension->availability) }}</span>
                            </p>
                        @endforeach
                    @empty
                        <p class="text-sm text-slate-500">No extensions mapped yet.</p>
                    @endforelse
                </section>
            @endcan

            @can('calls.configure')
                <section class="rounded bg-white p-4 shadow-sm">
                    <h2 class="mb-2 text-lg font-semibold">PBX profile</h2>
                    <p class="text-xs text-amber-800">Profiles start disabled. The API protocol must be approved for your VitalPBX deployment before events can be accepted.</p>
                    <form method="POST" action="{{ route('contact-centre.connections.store') }}" class="stack-form">
                        @csrf
                        <label>Profile name<input name="name" required></label>
                        <label>HTTPS API base URL<input type="url" name="base_url" value="{{ old('base_url', config('vitalpbx.base_url')) }}"></label>
                        <label>API token
                            <input type="password" name="api_token" autocomplete="new-password" aria-describedby="pbx-profile-token-help">
                            <span class="form-help" id="pbx-profile-token-help">Leave blank to use the server configuration. Saved tokens are encrypted.</span>
                        </label>
                        <button class="workspace-action">Create disabled profile</button>
                    </form>

                    @foreach($connections as $connection)
                        <div class="border-t border-slate-200 py-3">
                            <p class="text-sm">{{ $connection->name }} · {{ $connection->is_active ? 'Active' : 'Disabled' }} · {{ $connection->driver }}</p>
                            @if(!$connection->is_active)
                                <form method="POST" action="{{ route('contact-centre.connections.activate', $connection) }}" class="mt-2">
                                    @csrf
                                    <button class="workspace-action workspace-action--compact">Activate signed events</button>
                                </form>
                            @endif
                        </div>
                    @endforeach

                    <h3 class="mt-3 font-semibold">Map an agent</h3>
                    <form method="POST" action="{{ route('contact-centre.agents.store') }}" class="stack-form">
                        @csrf
                        <label>Connection
                            <select name="connection_id" required>
                                <option value="">Select connection</option>
                                @foreach($connections as $connection)
                                    <option value="{{ $connection->id }}">{{ $connection->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>ERP user
                            <select name="user_id" required>
                                <option value="">Select ERP user</option>
                                @foreach($agents as $agent)
                                    <option value="{{ $agent->id }}">{{ $agent->name }}</option>
                                @endforeach
                            </select>
                        </label>
                        <div class="form-row">
                            <label>Extension<input name="extension" required></label>
                            <label>Queue<input name="queue"></label>
                        </div>
                        <button class="workspace-action">Save mapping</button>
                    </form>
                </section>
            @endcan

            @can('calls.qa.manage')
                <section class="rounded bg-white p-4 shadow-sm">
                    <h2 class="mb-2 text-lg font-semibold">Quality forms</h2>
                    @foreach($forms as $form)
                        <p class="border-b border-slate-200 py-2 text-sm">{{ $form->name }} · {{ count($form->criteria) }} criteria</p>
                    @endforeach
                    <form method="POST" action="{{ route('contact-centre.qa.forms.store') }}" class="stack-form">
                        @csrf
                        <label>Form name<input name="name" required></label>
                        <label>Criteria<textarea name="criteria" required rows="3" placeholder="One criterion per line"></textarea></label>
                        <button class="workspace-action">Create QA form</button>
                    </form>
                </section>
            @endcan
        </aside>
    </div>
    <p class="mt-5 text-xs text-slate-500">Click-to-call and automatic PBX event feeds require the approved VitalPBX/Asterisk interface. Recording links are references only.</p>
</x-layouts.app>
