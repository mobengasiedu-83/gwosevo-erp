<section class="card">
    <div class="section-heading"><div><h2>Asset custody</h2><p class="muted">Assignees receive the asset details by email and confirm the handover by accepting custody in the ERP.</p></div><a class="button button-small" href="{{ route('procurement.custody.index') }}">My asset custody</a></div>
    <div class="table-wrap"><table><thead><tr><th>Asset</th><th>Category</th><th>Location</th><th>Assigned to</th><th>Status</th><th>Handover acceptance</th><th>Acquired</th></tr></thead><tbody>
    @forelse($page['rows'] as $asset)
        <tr>
            <td><strong>{{ $asset->asset_tag }}</strong><br>{{ $asset->name }}</td>
            <td>{{ $asset->category ?: '—' }}</td>
            <td>{{ $asset->location ?: '—' }}</td>
            <td>{{ $asset->assignee ?: 'Unassigned' }}</td>
            <td><span class="status-badge">{{ str_replace('_', ' ', ucfirst($asset->status)) }}</span></td>
            <td>
                @if(! $asset->assigned_to)
                    <span class="muted">Not applicable</span>
                @elseif($asset->custody_accepted_at)
                    <span class="status-badge good">Accepted {{ \Illuminate\Support\Carbon::parse($asset->custody_accepted_at)->format('M j, Y') }}</span>
                @else
                    <span class="status-badge warn">Awaiting acceptance</span><br><span class="muted">Assigned {{ $asset->custody_assigned_at ? \Illuminate\Support\Carbon::parse($asset->custody_assigned_at)->format('M j, Y') : '—' }}</span>
                @endif
                @if($asset->custody_acceptance_note)<br><span class="muted">{{ \Illuminate\Support\Str::limit($asset->custody_acceptance_note, 90) }}</span>@endif
            </td>
            <td>{{ $asset->acquired_on ?: '—' }}</td>
        </tr>
    @empty
        <tr><td class="empty-state" colspan="7">No assets have been registered yet.</td></tr>
    @endforelse
    </tbody></table></div>
    <div class="mt-4">{{ $page['rows']->links() }}</div>
</section>
