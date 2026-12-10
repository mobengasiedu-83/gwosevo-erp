<?php

namespace App\Domain\Marketing;

use App\Models\AttributionEvent;
use App\Models\Lead;
use App\Models\MarketingTouch;
use App\Models\Opportunity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Publish the CRM lifecycle to attribution as immutable events.
 *
 * A lead being captured, qualified or converted and a deal being created, won or lost each writes one
 * row keyed by the source event's own identity. A replayed webhook, a retried conversion or an
 * extended later process therefore writes nothing new, and the original event ID and timestamp stay
 * as they were. A won deal also refreshes the revenue facts it is linked to and re-runs the models for
 * that deal, so a refund posted in Finance is reflected the next time the deal is reconciled.
 *
 * Every hook is defensive: the marketing attribution flag and the installed tables are checked first,
 * so the CRM keeps working during a staged deployment that has not run the additive migration yet.
 */
class AttributionLifecycle
{
    public function __construct(
        private TouchCaptureService $touches,
        private RevenueReconciler $revenue,
        private AttributionEngine $engine,
    ) {}

    /** Capture the touches a new lead came with, then record the capture itself. */
    public function leadCreated(Lead $lead, array $touches, ?User $actor = null, ?int $campaignId = null): void
    {
        if (! $this->enabled()) {
            return;
        }

        $this->touches->capture($lead, $touches, $campaignId ?? ($lead->marketing_campaign_id ? (int) $lead->marketing_campaign_id : null));

        $this->record($lead->organization_id, 'lead.created', 'lead:'.$lead->id.':created', $lead->created_at ?? now(), [
            'lead_id' => (int) $lead->id,
            'source' => $lead->source,
            'reference' => $lead->reference,
            'actor_id' => $actor?->id,
            'touches' => count($touches),
        ], $lead->id, $lead->opportunity_id);
    }

    public function leadQualified(Lead $lead, ?User $actor = null): void
    {
        if (! $this->enabled()) {
            return;
        }

        $this->record($lead->organization_id, 'lead.qualified', 'lead:'.$lead->id.':qualified', $lead->qualified_at ?? now(), [
            'lead_id' => (int) $lead->id,
            'status' => $lead->status,
            'score' => (int) $lead->score,
            'actor_id' => $actor?->id,
        ], $lead->id, $lead->opportunity_id);
    }

    public function leadConverted(Lead $lead, Opportunity $opportunity, ?User $actor = null): void
    {
        if (! $this->enabled()) {
            return;
        }

        $this->record($lead->organization_id, 'lead.converted', 'lead:'.$lead->id.':converted', $lead->converted_at ?? now(), [
            'lead_id' => (int) $lead->id,
            'opportunity_id' => (int) $opportunity->id,
            'reference' => $opportunity->reference,
            'actor_id' => $actor?->id,
        ], $lead->id, $opportunity->id);

        $this->record($lead->organization_id, 'opportunity.created', 'opportunity:'.$opportunity->id.':created', $opportunity->created_at ?? now(), [
            'opportunity_id' => (int) $opportunity->id,
            'stage' => $opportunity->stage,
            'amount' => $opportunity->amount,
            'lead_id' => (int) $lead->id,
            'actor_id' => $actor?->id,
        ], $lead->id, $opportunity->id);

        // Attach the touches behind the lead to the deal they produced, so the revenue a deal earns is
        // reconciled against the same touch the model credited.
        try {
            MarketingTouch::query()
                ->where('organization_id', (int) $lead->organization_id)
                ->where('lead_id', (int) $lead->id)
                ->whereNull('opportunity_id')
                ->update(['opportunity_id' => (int) $opportunity->id, 'updated_at' => now()]);
        } catch (Throwable $exception) {
            Log::channel('integrations')->warning('Attribution could not link touches to a converted deal.', [
                'organization_id' => (int) $lead->organization_id,
                'lead_id' => (int) $lead->id,
                'opportunity_id' => (int) $opportunity->id,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    public function opportunityCreated(Opportunity $opportunity, ?User $actor = null): void
    {
        if (! $this->enabled()) {
            return;
        }

        $this->record($opportunity->organization_id, 'opportunity.created', 'opportunity:'.$opportunity->id.':created', $opportunity->created_at ?? now(), [
            'opportunity_id' => (int) $opportunity->id,
            'stage' => $opportunity->stage,
            'amount' => $opportunity->amount,
            'lead_id' => $opportunity->lead_id ? (int) $opportunity->lead_id : null,
            'actor_id' => $actor?->id,
        ], $opportunity->lead_id ? (int) $opportunity->lead_id : null, $opportunity->id);
    }

    /**
     * Record a closed deal and refresh the figures for it.
     *
     * A won deal is priced from Finance's own facts and re-credited; a lost deal is recorded but earns
     * no revenue, because nothing was billed. Failures here are logged and swallowed: attribution must
     * never make a salesperson unable to close a deal.
     */
    public function opportunityClosed(Opportunity $opportunity, ?User $actor = null): void
    {
        if (! $this->enabled()) {
            return;
        }

        $stage = (string) $opportunity->stage;
        if (! in_array($stage, ['won', 'lost'], true)) {
            return;
        }

        $leadId = $opportunity->lead_id ? (int) $opportunity->lead_id : null;
        $this->record(
            $opportunity->organization_id,
            'opportunity.'.$stage,
            'opportunity:'.$opportunity->id.':'.$stage,
            $opportunity->closed_at ?? now(),
            [
                'opportunity_id' => (int) $opportunity->id,
                'stage' => $stage,
                'amount' => $opportunity->amount,
                'loss_reason' => $opportunity->loss_reason,
                'lead_id' => $leadId,
                'actor_id' => $actor?->id,
            ],
            $leadId,
            $opportunity->id
        );

        if ($stage !== 'won') {
            return;
        }

        try {
            $this->revenue->rebuild((int) $opportunity->organization_id, (int) $opportunity->id);
            $this->engine->runDeal($opportunity);
        } catch (Throwable $exception) {
            Log::channel('integrations')->warning('Attribution could not be refreshed for a closed deal.', [
                'organization_id' => (int) $opportunity->organization_id,
                'opportunity_id' => (int) $opportunity->id,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    /** Whether attribution is switched on and its tables are installed. */
    public function enabled(): bool
    {
        return (bool) config('erp.features.marketing_attribution', true)
            && Schema::hasTable('attribution_events')
            && Schema::hasTable('marketing_touches');
    }

    /**
     * Write one lifecycle event, ignoring a replay of the same source event.
     *
     * The write is guarded: a marketing table that is missing, locked or briefly unavailable must never
     * stop a lead from being captured or a deal from being closed.
     */
    public function record(int $organizationId, string $eventType, string $sourceEventId, mixed $occurredAt, array $payload, ?int $leadId = null, ?int $opportunityId = null): void
    {
        if (! in_array($eventType, AttributionEvent::EVENT_TYPES, true)) {
            return;
        }

        try {
            AttributionEvent::query()->firstOrCreate(
                [
                    'organization_id' => $organizationId,
                    'event_type' => $eventType,
                    'source_event_id' => $sourceEventId,
                ],
                [
                    'lead_id' => $leadId,
                    'opportunity_id' => $opportunityId,
                    'occurred_at' => $this->moment($occurredAt),
                    'payload' => $payload,
                ]
            );
        } catch (Throwable $exception) {
            Log::channel('integrations')->warning('Attribution could not store a lifecycle event.', [
                'organization_id' => $organizationId,
                'event_type' => $eventType,
                'source_event_id' => $sourceEventId,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    private function moment(mixed $value): CarbonImmutable
    {
        if ($value instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($value);
        }

        try {
            return CarbonImmutable::parse((string) $value);
        } catch (Throwable) {
            return CarbonImmutable::now();
        }
    }
}
