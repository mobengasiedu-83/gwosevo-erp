<?php

namespace App\Jobs;

use App\Domain\Marketing\AttributionEngine;
use App\Domain\Marketing\RevenueReconciler;
use App\Models\Opportunity;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Re-price attribution from Finance's own documents, on the queue.
 *
 * A payment, a credit note or an issued invoice changes what a deal earned, so the revenue facts are
 * rebuilt first and the credits are then recomputed from them. One deal can be refreshed on its own; an
 * organization rebuild replaces every deal's facts and re-credits each won deal. The job is unique per
 * organization and deal for a few minutes, so several payments posted together collapse into one run,
 * and a failure never blocks the Finance action that dispatched it.
 */
class ReconcileAttributionJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public int $uniqueFor = 600;

    public function __construct(public int $organizationId, public ?int $opportunityId = null) {}

    public function uniqueId(): string
    {
        return $this->organizationId.':'.($this->opportunityId ?? 'all');
    }

    public function handle(RevenueReconciler $revenue, AttributionEngine $engine): void
    {
        $revenue->rebuild($this->organizationId, $this->opportunityId);

        if ($this->opportunityId === null) {
            $engine->runOrganization($this->organizationId);

            return;
        }

        $deal = Opportunity::query()
            ->where('organization_id', $this->organizationId)
            ->whereKey($this->opportunityId)
            ->first();

        if ($deal) {
            $engine->runDeal($deal);
        }
    }
}
