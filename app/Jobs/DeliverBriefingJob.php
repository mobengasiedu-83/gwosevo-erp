<?php

namespace App\Jobs;

use App\Domain\Marketing\BriefingPeriod;
use App\Domain\Marketing\ExecutiveKpiService;
use App\Models\ExecutiveBriefing;
use App\Models\ExecutiveBriefingDelivery;
use App\Models\ExecutiveBriefingOptout;
use App\Models\InsightRun;
use App\Models\User;
use App\Notifications\ExecutiveBriefingReady;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;

/**
 * Send one briefing occurrence to the people who may still receive it.
 *
 * The recipient list is resolved at delivery, not when the schedule was saved: an inactive account, a
 * removed organization membership, a withdrawn executive permission or a recorded opt-out receives
 * nothing. Each recipient gets a signed link to the briefing, and the delivery row records what
 * happened, so the schedule keeps a delivery log rather than an assumption.
 */
class DeliverBriefingJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public int $uniqueFor = 3600;

    public function __construct(public int $briefingId, public string $occurrenceKey) {}

    public function uniqueId(): string
    {
        return $this->briefingId.':'.$this->occurrenceKey;
    }

    public function handle(ExecutiveKpiService $kpi, BriefingPeriod $periods): void
    {
        $briefing = ExecutiveBriefing::query()->find($this->briefingId);
        if ($briefing === null) {
            return;
        }

        $occurrence = $periods->fromKey($this->occurrenceKey);
        if ($occurrence === null) {
            $briefing->forceFill(['last_error' => 'The briefing occurrence could not be resolved.'])->save();

            return;
        }

        $snapshot = $kpi->snapshot(
            (int) $briefing->organization_id,
            (string) $briefing->product_name,
            $occurrence['from'],
            $occurrence['to']
        );

        $insights = $briefing->include_insights ? $this->approvedInsights($briefing, $occurrence) : [];
        $recipients = $this->recipients($briefing);
        $failed = 0;

        if ($recipients->isEmpty()) {
            $briefing->forceFill([
                'last_error' => 'No recipient still belongs to this organization with executive access and without an opt-out, so nothing was sent.',
                'next_run_at' => $periods->nextRun($briefing, CarbonImmutable::now())->toDateTimeString(),
            ])->save();

            Log::channel('daily')->warning('Executive briefing had no authorised recipient.', [
                'organization_id' => (int) $briefing->organization_id,
                'briefing_id' => (int) $briefing->id,
                'occurrence' => $occurrence['key'],
            ]);

            return;
        }

        foreach ($recipients as $recipient) {
            $delivery = ExecutiveBriefingDelivery::query()->firstOrCreate(
                [
                    'executive_briefing_id' => $briefing->id,
                    'occurrence_key' => $occurrence['key'],
                    'recipient_id' => $recipient->id,
                ],
                ['organization_id' => $briefing->organization_id, 'status' => 'pending']
            );

            if ($delivery->status === 'sent') {
                continue;
            }

            try {
                $url = URL::temporarySignedRoute(
                    'marketing.intelligence.briefing',
                    now()->addDays(14),
                    ['briefing' => (int) $briefing->id, 'occurrence' => $occurrence['key']]
                );

                $recipient->notify(new ExecutiveBriefingReady($briefing, $occurrence, $url));

                $delivery->forceFill(['status' => 'sent', 'sent_at' => now(), 'error' => null])->save();
            } catch (\Throwable $exception) {
                $failed++;
                $delivery->forceFill(['status' => 'failed', 'error' => 'The briefing mail could not be delivered.'])->save();

                Log::channel('daily')->warning('Executive briefing delivery failed.', [
                    'organization_id' => (int) $briefing->organization_id,
                    'briefing_id' => (int) $briefing->id,
                    'recipient_id' => (int) $recipient->id,
                    'reason' => $exception->getMessage(),
                ]);
            }
        }

        $briefing->forceFill([
            'last_sent_at' => now(),
            'last_error' => $failed > 0 ? $failed.' recipient(s) could not be reached. Check the delivery log.' : null,
            'next_run_at' => $periods->nextRun($briefing, CarbonImmutable::now())->toDateTimeString(),
        ])->save();

        Log::channel('daily')->info('Executive briefing delivered.', [
            'organization_id' => (int) $briefing->organization_id,
            'briefing_id' => (int) $briefing->id,
            'occurrence' => $occurrence['key'],
            'recipients' => $recipients->count(),
            'failed' => $failed,
            'metrics' => count($snapshot['metrics']),
            'insights' => count($insights),
        ]);
    }

    /**
     * Active members of the organization who may read the executive view and have not opted out.
     *
     * @return Collection<int, User>
     */
    private function recipients(ExecutiveBriefing $briefing): Collection
    {
        $ids = collect((array) ($briefing->recipient_user_ids ?? []))
            ->map(fn ($id) => (int) $id)
            ->filter()
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return User::query()->whereRaw('1 = 0')->get();
        }

        $optedOut = ExecutiveBriefingOptout::query()
            ->where('organization_id', (int) $briefing->organization_id)
            ->whereIn('user_id', $ids->all())
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return User::query()
            ->whereIn('id', $ids->all())
            ->whereNotIn('id', $optedOut)
            ->where('status', 'active')
            ->whereHas('organizations', fn ($query) => $query->whereKey((int) $briefing->organization_id))
            ->get()
            ->filter(fn (User $user) => $user->isSuperAdmin() || $user->can('executive.view'))
            ->values();
    }

    /**
     * Approved insights for this product and period, newest first, capped so a mail stays readable.
     *
     * Only an approved run is included: a pending or flagged narrative is never distributed, which is
     * what "human review before distribution" means in practice.
     *
     * @return list<InsightRun>
     */
    private function approvedInsights(ExecutiveBriefing $briefing, array $occurrence): array
    {
        return InsightRun::query()
            ->where('organization_id', (int) $briefing->organization_id)
            ->where('review_status', 'approved')
            ->orderByDesc('generated_at')
            ->limit(25)
            ->get()
            ->filter(function (InsightRun $run) use ($briefing, $occurrence) {
                $scope = (array) ($run->scope ?? []);

                return (string) ($scope['product'] ?? '') === (string) $briefing->product_name
                    && (string) ($scope['from'] ?? '') === $occurrence['from']
                    && (string) ($scope['to'] ?? '') === $occurrence['to'];
            })
            ->take(5)
            ->values()
            ->all();
    }
}
