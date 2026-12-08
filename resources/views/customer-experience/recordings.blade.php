<x-layouts.app>
    <div class="page-heading">
        <div>
            <p class="eyebrow">Customer Experience / Recordings</p>
            <h1>Call recordings</h1>
            <p class="muted">Play available VitalPBX recordings and review recording references.</p>
        </div>
        <a class="button" href="{{ route('customer-experience.call-records') }}">Call Records</a>
    </div>

    <section class="card">
        <div class="table-wrap">
            <table>
                <thead><tr><th scope="col">Call / MSISDN</th><th scope="col">Customer</th><th scope="col">Agent / queue</th><th scope="col">Reference</th><th scope="col">Expires</th><th scope="col">Playback</th></tr></thead>
                <tbody>
                    @forelse($calls as $call)
                        <tr>
                            <td>
                                {{ $call->started_at?->format('d M Y H:i') }} · {{ ucfirst($call->direction) }}
                                <span class="muted block whitespace-nowrap tabular-nums">{{ match ($call->direction) {
                                    'inbound' => $call->from_number ?: '—',
                                    'outbound' => $call->to_number ?: '—',
                                    default => '—',
                                } }}</span>
                            </td>
                            <td>{{ $call->contact?->first_name ? trim($call->contact->first_name.' '.$call->contact->last_name) : ($call->account?->name ?: 'Unmatched') }}</td>
                            <td>{{ $call->agent?->name ?: '—' }} · {{ $call->queue ?: '—' }}</td>
                            <td class="break-all">{{ $call->recording_reference }}</td>
                            <td>{{ $call->recording_expires_at?->format('d M Y') ?: 'Not provided' }}</td>
                            <td>
                                @if($call->canPlayVitalPbxRecording())
                                    <div class="flex w-[23rem] items-center gap-3" data-recording-controls>
                                        <button type="button" class="workspace-action workspace-action--compact shrink-0" data-recording-play="{{ route('customer-experience.recordings.audio', $call) }}">Play</button>
                                    </div>
                                @else
                                    <span class="muted">Unavailable</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6">No permitted recording references are available.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($calls->hasPages())
            <div class="mt-4">{{ $calls->links() }}</div>
        @endif
        <audio class="block h-9 min-w-0 flex-1" controls preload="none" aria-label="Call recording" data-recording-player hidden></audio>
        <p class="muted mt-2 empty:hidden" data-recording-status role="status"></p>
    </section>
</x-layouts.app>
