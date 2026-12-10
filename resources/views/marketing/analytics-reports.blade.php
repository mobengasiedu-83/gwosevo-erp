<x-layouts.app>
@php
    $statusDescriptions = [
        'ok' => 'The last read succeeded inside the agreed window.',
        'idle' => 'This property is read on demand only, so it has no schedule to be late for.',
        'stale' => 'The last successful read is older than 26 hours.',
        'failing' => 'The newest read failed. The last good figures are still on screen.',
        'paused' => 'Reading is paused until the Google account is reconnected.',
    ];
    $statusLabels = [
        'ok' => 'Current', 'idle' => 'On demand', 'stale' => 'Stale', 'failing' => 'Failing', 'paused' => 'Reconnect needed',
    ];
    $runLabels = [
        'queued' => 'Queued', 'running' => 'Running', 'retrying' => 'Retrying', 'complete' => 'Complete',
        'partial' => 'Partial', 'failed' => 'Failed', 'skipped' => 'Skipped', 'paused' => 'Paused',
    ];
    $exportLabels = [
        'queued' => 'Queued', 'running' => 'Running', 'completed' => 'Ready', 'failed' => 'Failed', 'expired' => 'Expired',
    ];
    $bytes = fn (?int $value) => $value === null ? '—' : ($value >= 1048576
        ? number_format($value / 1048576, 1).' MB'
        : ($value >= 1024 ? number_format($value / 1024, 1).' KB' : $value.' B'));
    $lag = fn (int $seconds) => $seconds < 60 ? $seconds.'s' : ($seconds < 3600 ? intdiv($seconds, 60).'m' : intdiv($seconds, 3600).'h '.intdiv($seconds % 3600, 60).'m');
    $lagging = $queueLag['pending'] > 0;
    $problems = $health->filter(fn ($row) => in_array($row['status'], ['stale', 'failing', 'paused'], true))->count();
    $reportLabels = $reports;
@endphp
<div class="page-heading">
    <div>
        <p class="eyebrow">Marketing &amp; Digital Analytics / Module 10</p>
        <h1>Reports &amp; sync health</h1>
        <p class="muted">Saved report definitions, queued exports, delivery schedules and the health of every mapped Google Analytics property. Exports are built from the figures the analytics screen already stores, so queueing one never spends Google quota, and a scheduled mail links to a file that is authorised again when it is opened.</p>
    </div>
    <div class="page-actions">
        <a class="button secondary" href="{{ route('marketing.analytics.index') }}">Website &amp; app analytics</a>
        @if($canSync)
        <form method="POST" action="{{ route('marketing.analytics.sync') }}" class="inline-form">@csrf
            <input type="hidden" name="mode" value="nightly">
            <button class="workspace-action workspace-action--primary">Read the last 7 days now</button>
        </form>
        @endif
    </div>
</div>

<section class="card">
    <h2>Sync health</h2>
    <p class="muted">Every property is read in queued chunks of one property, one menu and one date window. A replay of the same chunk replaces its own rows, a failed chunk keeps the previous figures, and a property whose Google account was revoked pauses instead of retrying forever.</p>

    <div class="stat-grid">
        <div class="stat"><span class="stat-label">Properties in scope</span><strong>{{ $health->count() }}</strong></div>
        <div class="stat"><span class="stat-label">Queued or retrying chunks</span><strong>{{ $queueLag['pending'] }}</strong>
            <small class="block muted">{{ $lagging ? 'Oldest waiting '.$lag($queueLag['oldest_seconds']) : 'Nothing waiting' }}</small></div>
        <div class="stat"><span class="stat-label">Needs attention</span><strong>{{ $problems }}</strong>
            <small class="block muted">Stale, failing or paused</small></div>
        <div class="stat"><span class="stat-label">Exports kept</span><strong>{{ $exports->count() }}</strong>
            <small class="block muted">Downloadable for 7 days</small></div>
    </div>

    <div class="table-wrap">
        <table>
            <thead><tr><th>Property</th><th>Status</th><th>Last successful read</th><th>Stored coverage</th><th>Newest attempt</th></tr></thead>
            <tbody>
            @forelse($health as $row)
                @php($connection = $row['connection'])
                <tr>
                    <td>{{ $connection->label() }}<small class="block muted">Property {{ $connection->property_id }} · {{ str_replace('_', ' ', $connection->sync_frequency) }}</small></td>
                    <td>
                        <span class="badge">{{ $statusLabels[$row['status']] ?? $row['status'] }}</span>
                        <small class="block muted">{{ $statusDescriptions[$row['status']] ?? '' }}</small>
                        @if($connection->last_error)<small class="block muted">{{ $connection->last_error }}</small>@endif
                    </td>
                    <td>{{ $connection->last_successful_sync_at?->toDateTimeString() ?? 'never' }}<small class="block muted">Checked {{ $connection->last_health_check_at?->diffForHumans() ?? 'not yet' }}</small></td>
                    <td>
                        @if($row['coverage']['from'])
                            {{ $row['coverage']['from'] }} to {{ $row['coverage']['to'] }}
                            <small class="block muted">{{ $row['coverage']['days'] }} stored day(s)</small>
                        @else
                            <span class="muted">No daily history stored yet</span>
                        @endif
                    </td>
                    <td>
                        @if($row['last_run'])
                            {{ $runLabels[$row['last_run']->status] ?? $row['last_run']->status }} · {{ $row['last_run']->report }}
                            <small class="block muted">{{ $row['last_run']->window_start?->toDateString() }} to {{ $row['last_run']->window_end?->toDateString() }} · attempt {{ $row['last_run']->attempts }} · {{ $row['last_run']->updated_at?->diffForHumans() }}</small>
                            @if($row['last_run']->error_message)<small class="block muted">{{ \Illuminate\Support\Str::limit($row['last_run']->error_message, 160) }}</small>@endif
                        @else
                            <span class="muted">No attempt recorded</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5">No Google Analytics property is mapped in this organization yet. Configure one in Integration &amp; API Management → Connector settings.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    @if($canSync && $connections->isNotEmpty())
    <form method="POST" action="{{ route('marketing.analytics.sync') }}" class="stack-form">@csrf
        <h3>Queue a read now</h3>
        <p class="muted">Hourly reads the newest complete day, nightly re-reads the last seven complete days for late data, backfill walks the last 90 days in seven-day chunks, and an exact window reads only the dates you name. Days are complete in the property's own timezone.</p>
        <label>Mode
            <select name="mode" required>
                @foreach(['hourly' => 'Hourly (newest complete day)', 'nightly' => 'Nightly catch-up (last 7 days)', 'backfill' => 'Backfill (last 90 days)', 'manual' => 'Exact window'] as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Product
            <select name="connection">
                <option value="">Every enabled property</option>
                @foreach($connections as $connection)
                <option value="{{ $connection->id }}">{{ $connection->label() }} ({{ $connection->property_id }})</option>
                @endforeach
            </select>
        </label>
        <label>From (exact window only)<input type="date" name="from"></label>
        <label>To (exact window only)<input type="date" name="to"></label>
        <button class="button button-primary">Queue the read</button>
    </form>
    @endif
</section>

<section class="card">
    <h2>Recent sync runs</h2>
    <p class="muted">One row per property, menu and window. Attempts, outcome and the provider's own error are kept, so a repeated failure can be told apart from an empty period.</p>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Property</th><th>Menu</th><th>Window</th><th>Mode</th><th>Status</th><th>Attempts</th><th>Rows</th><th>Finished</th></tr></thead>
            <tbody>
            @forelse($runs as $run)
                <tr>
                    <td>{{ $run->connection?->label() ?? 'Removed property' }}</td>
                    <td>{{ $reportLabels[$run->report] ?? $run->report }}</td>
                    <td>{{ $run->window_start?->toDateString() }} to {{ $run->window_end?->toDateString() }}</td>
                    <td>{{ ucfirst($run->mode) }}</td>
                    <td>{{ $runLabels[$run->status] ?? $run->status }}
                        @if($run->error_message)<small class="block muted">{{ \Illuminate\Support\Str::limit($run->error_message, 120) }}</small>@endif
                    </td>
                    <td>{{ $run->attempts }}</td>
                    <td>{{ $run->rows }}</td>
                    <td>{{ $run->finished_at?->diffForHumans() ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="8">No sync has run yet. Queue a read above, or wait for the hourly schedule.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <h2>Saved reports</h2>
    <p class="muted">A saved report freezes the approved definition: one dated menu, one product, one platform, one channel and one window type. Saving the same name again keeps the earlier version number, so an export can always say which definition it was built from.</p>

    @if($canExport)
    <form method="POST" action="{{ route('marketing.analytics.reports.store') }}" class="stack-form">@csrf
        <h3>Save a report definition</h3>
        <label>Name<input name="name" required maxlength="120" placeholder="Weekly acquisition — mCini"></label>
        <label>Menu
            <select name="report" required>
                @foreach($reports as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Product
            <select name="connection">
                <option value="">Every enabled property</option>
                @foreach($connections as $connection)
                <option value="{{ $connection->id }}">{{ $connection->label() }} ({{ $connection->property_id }})</option>
                @endforeach
            </select>
        </label>
        <label>Platform
            <select name="platform">
                <option value="">Every platform</option>
                @foreach($platforms as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Channel
            <select name="channel">
                <option value="">Every channel</option>
                @foreach($channels as $channel)
                <option value="{{ $channel }}">{{ $channel }}</option>
                @endforeach
            </select>
        </label>
        <label>Window
            <select name="period_kind" required>
                @foreach($periodKinds as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Fixed start (fixed window only)<input type="date" name="from"></label>
        <label>Fixed end (fixed window only)<input type="date" name="to"></label>
        <button class="button button-primary">Save the definition</button>
    </form>
    @else
    <p class="notice">Saving a report definition needs the export permission. An administrator can grant it in Administration → Roles &amp; Permissions.</p>
    @endif

    <div class="table-wrap">
        <table>
            <thead><tr><th>Name</th><th>Menu</th><th>Scope</th><th>Window</th><th>Version</th><th>Saved</th></tr></thead>
            <tbody>
            @forelse($savedReports as $saved)
                <tr>
                    <td>{{ $saved->name }}</td>
                    <td>{{ $reportLabels[$saved->report] ?? $saved->report }}</td>
                    <td>
                        {{ $saved->connection?->label() ?? 'Every property' }}
                        <small class="block muted">{{ $saved->platform ? str_replace('_', ' ', $saved->platform) : 'every platform' }} · {{ $saved->channel ?: 'every channel' }}</small>
                    </td>
                    <td>{{ $periodKinds[$saved->period_kind] ?? $saved->period_kind }}
                        @if($saved->period_kind === 'custom')
                        <small class="block muted">{{ $saved->period_start?->toDateString() }} to {{ $saved->period_end?->toDateString() }}</small>
                        @endif
                    </td>
                    <td>v{{ $saved->version }}</td>
                    <td>{{ $saved->updated_at?->diffForHumans() }}</td>
                </tr>
            @empty
                <tr><td colspan="6">No saved report yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <h2>Delivery schedules</h2>
    <p class="muted">A schedule sends a saved report as a mail that links to the finished file. Who may receive it is decided when the mail is sent, so a deactivated account, a removed membership or a withdrawn permission stops the delivery without editing the schedule.</p>

    @if($canSchedule && $savedReports->isNotEmpty())
    <form method="POST" action="{{ route('marketing.analytics.schedules.store') }}" class="stack-form">@csrf
        <h3>Schedule a saved report</h3>
        <label>Saved report
            <select name="saved_report_id" required>
                @foreach($savedReports as $saved)
                <option value="{{ $saved->id }}">{{ $saved->name }} (v{{ $saved->version }})</option>
                @endforeach
            </select>
        </label>
        <label>Frequency
            <select name="frequency" required>
                @foreach($frequencies as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Format
            <select name="format" required>
                @foreach($formats as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Recipients (user IDs, up to 10)<input name="recipient_user_ids" required maxlength="1000" placeholder="12, 18"></label>
        <button class="button button-primary">Save the schedule</button>
    </form>
    @elseif($canSchedule)
    <p class="notice">Save a report definition first, then schedule it.</p>
    @else
    <p class="notice">Scheduling needs the schedule permission. An administrator can grant it in Administration → Roles &amp; Permissions.</p>
    @endif

    <div class="table-wrap">
        <table>
            <thead><tr><th>Report</th><th>Frequency</th><th>Format</th><th>Recipients</th><th>Next send</th><th>Last sent</th><th></th></tr></thead>
            <tbody>
            @forelse($schedules as $schedule)
                <tr>
                    <td>{{ $reportLabels[$schedule->report] ?? $schedule->report }}
                        @if(! $schedule->is_active)<small class="block muted">Stopped</small>@endif
                    </td>
                    <td>{{ $frequencies[$schedule->frequency] ?? $schedule->frequency }}</td>
                    <td>{{ strtoupper($schedule->format) }}</td>
                    <td>{{ count((array) $schedule->recipient_user_ids) }}</td>
                    <td>{{ $schedule->is_active ? ($schedule->next_run_at?->toDateTimeString() ?? 'next run') : '—' }}</td>
                    <td>{{ $schedule->last_sent_at?->diffForHumans() ?? 'not sent yet' }}
                        @if($schedule->last_error)<small class="block muted">{{ \Illuminate\Support\Str::limit($schedule->last_error, 120) }}</small>@endif
                    </td>
                    <td>
                        @if($canSchedule && $schedule->is_active)
                        <form method="POST" action="{{ route('marketing.analytics.schedules.delete', $schedule) }}">@csrf @method('DELETE')
                            <button class="button secondary">Stop</button>
                        </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7">No delivery schedule yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>

<section class="card">
    <h2>Export history</h2>
    <p class="muted">Exports are queued and written by a queue worker into private storage; the file is only offered once it is complete, and it is removed seven days later. Every download is authorised again, so a link cannot outlive the access it was created for.</p>

    @if($canExport)
    <form method="POST" action="{{ route('marketing.analytics.exports.store') }}" class="stack-form">@csrf
        <h3>Queue an export</h3>
        <label>Saved report (optional)
            <select name="saved_report_id">
                <option value="">Use the menu and window below</option>
                @foreach($savedReports as $saved)
                <option value="{{ $saved->id }}">{{ $saved->name }} (v{{ $saved->version }})</option>
                @endforeach
            </select>
        </label>
        <label>Menu (when no saved report is chosen)
            <select name="report">
                @foreach($reports as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Window (when no saved report is chosen)
            <select name="period_kind">
                @foreach($periodKinds as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Format
            <select name="format" required>
                @foreach($formats as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <button class="button button-primary">Queue the export</button>
    </form>
    @else
    <p class="notice">Queueing an export needs the export permission. An administrator can grant it in Administration → Roles &amp; Permissions.</p>
    @endif

    <div class="table-wrap">
        <table>
            <thead><tr><th>#</th><th>Report</th><th>Period</th><th>Format</th><th>Status</th><th>Rows</th><th>Size</th><th>Expires</th><th></th></tr></thead>
            <tbody>
            @forelse($exports as $export)
                <tr>
                    <td>{{ $export->id }}</td>
                    <td>{{ $reportLabels[$export->report] ?? $export->report }}
                        <small class="block muted">{{ ucfirst($export->status) === 'Completed' ? 'requested by '.($export->requester?->name ?? 'a removed user') : '' }}</small>
                    </td>
                    <td>{{ $export->filters['from'] ?? '—' }} to {{ $export->filters['to'] ?? '—' }}
                        @if(filled($export->filters['channel'] ?? null))<small class="block muted">{{ $export->filters['channel'] }} channel</small>@endif
                    </td>
                    <td>{{ strtoupper($export->format) }}</td>
                    <td>{{ $exportLabels[$export->status] ?? $export->status }}
                        @if($export->error_message)<small class="block muted">{{ \Illuminate\Support\Str::limit($export->error_message, 120) }}</small>@endif
                    </td>
                    <td>{{ $export->rows ?? '—' }}</td>
                    <td>{{ $bytes($export->size_bytes) }}</td>
                    <td>{{ $export->expires_at?->toDateTimeString() ?? '—' }}</td>
                    <td>
                        @if($export->downloadable())
                        <a class="button secondary" href="{{ route('marketing.analytics.exports.download', $export) }}">Download</a>
                        @else
                        <span class="muted">Not available</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="9">No export has been queued yet.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
</x-layouts.app>
