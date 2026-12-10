<?php

namespace App\Domain\Marketing;

use App\Models\AttributionResult;
use App\Models\Lead;
use App\Models\MarketingTouch;
use App\Models\Opportunity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Credit a won deal to the touch that earned it, one model version at a time.
 *
 * Both models read only touches that happened inside the lookback window before the lead was created,
 * so a visit after the lead existed cannot rewrite who produced it. The choice is deterministic: the
 * earliest touch by timestamp then id for first touch, the latest non-direct touch by timestamp then id
 * for last non-direct. When a model finds no permitted touch the result is written with no touch, which
 * is the unknown bucket — never silently dropped and never given to a channel.
 *
 * A result is upserted on (deal, model version, basis). Re-running a deal therefore replaces its credit
 * instead of adding a second one, which is what keeps a refund or a model change from double counting.
 * Two bases are always written: booked (Finance's approved invoice) and collected (posted payments).
 */
class AttributionEngine
{
    public function __construct(private RevenueReconciler $revenue) {}

    /**
     * Re-run every won deal in an organization.
     *
     * @return array{deals: int, credits: int, unknown: int}
     */
    public function runOrganization(int $organizationId, ?int $opportunityId = null): array
    {
        $deals = Opportunity::query()
            ->where('organization_id', $organizationId)
            ->where('stage', 'won')
            ->when($opportunityId !== null, fn ($query) => $query->whereKey($opportunityId))
            ->orderBy('id')
            ->get();

        $credits = 0;
        $unknown = 0;
        foreach ($deals as $deal) {
            $credits += $this->runDeal($deal);
            $unknown += AttributionResult::query()
                ->where('organization_id', $organizationId)
                ->where('opportunity_id', $deal->id)
                ->whereNull('marketing_touch_id')
                ->count();
        }

        return ['deals' => $deals->count(), 'credits' => $credits, 'unknown' => $unknown];
    }

    /**
     * Re-credit one deal for every configured model and both revenue bases.
     *
     * @return int the number of result rows written
     */
    public function runDeal(Opportunity $deal): int
    {
        if ((string) $deal->stage !== 'won') {
            return 0;
        }

        $organizationId = (int) $deal->organization_id;
        $touches = $this->touchesFor($deal);

        $written = 0;
        foreach ($this->models() as $version => $direct) {
            $touch = $this->choose($touches, $direct);

            foreach (AttributionResult::BASES as $basis) {
                $money = $this->revenue->revenueFor($organizationId, (int) $deal->id, $basis);

                AttributionResult::query()->updateOrCreate(
                    [
                        'organization_id' => $organizationId,
                        'opportunity_id' => (int) $deal->id,
                        'model_version' => $version,
                        'basis' => $basis,
                    ],
                    [
                        'marketing_touch_id' => $touch?->id,
                        'credit' => 1,
                        'revenue' => $money['amount'],
                        'currency' => $money['currency'],
                        'computed_at' => now(),
                    ]
                );
                $written++;
            }
        }

        return $written;
    }

    /**
     * The configured model versions and whether each one includes a direct first touch.
     *
     * @return array<string, bool>
     */
    public function models(): array
    {
        $configured = (array) config('erp.attribution.models', []);
        $models = [];
        foreach ($configured as $version => $definition) {
            if (is_string($version) && preg_match('/^[a-z0-9_]+\.[a-z0-9]+$/i', $version) === 1) {
                $models[$version] = is_array($definition) ? (bool) ($definition['direct'] ?? true) : true;
            }
        }

        return $models !== [] ? $models : ['first_touch.v1' => true, 'last_non_direct.v1' => false];
    }

    /** The lookback window, bounded so a mistyped environment value cannot scan years of touches. */
    public function lookbackDays(): int
    {
        return max(1, min(180, (int) config('erp.attribution.lookback_days', 30)));
    }

    /**
     * The touches inside the lookback before the lead was created.
     *
     * @return Collection<int, MarketingTouch>
     */
    private function touchesFor(Opportunity $deal): Collection
    {
        $lead = $this->leadFor($deal);
        if ($lead === null) {
            return collect();
        }

        $created = CarbonImmutable::instance($lead->created_at ?? now());
        $from = $created->subDays($this->lookbackDays());

        return MarketingTouch::query()
            ->where('organization_id', (int) $deal->organization_id)
            ->where('lead_id', (int) $lead->id)
            ->whereBetween('occurred_at', [$from, $created])
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get();
    }

    /** The CRM lead behind a deal: the deal's own link first, then the lead that points at it. */
    private function leadFor(Opportunity $deal): ?Lead
    {
        if ($deal->lead_id) {
            $lead = Lead::query()
                ->where('organization_id', (int) $deal->organization_id)
                ->whereKey((int) $deal->lead_id)
                ->first();
            if ($lead !== null) {
                return $lead;
            }
        }

        return Lead::query()
            ->where('organization_id', (int) $deal->organization_id)
            ->where('opportunity_id', (int) $deal->id)
            ->first();
    }

    /**
     * Pick one touch for a model, or null for the unknown bucket.
     *
     * The query already ordered by timestamp then id, so first and last are deterministic even when two
     * touches share a timestamp.
     *
     * @param  Collection<int, MarketingTouch>  $touches
     */
    private function choose(Collection $touches, bool $includeDirect): ?MarketingTouch
    {
        $eligible = $includeDirect
            ? $touches
            : $touches->reject(fn (MarketingTouch $touch) => $touch->isDirect())->values();

        if ($eligible->isEmpty()) {
            return null;
        }

        return $includeDirect ? $eligible->first() : $eligible->last();
    }
}
