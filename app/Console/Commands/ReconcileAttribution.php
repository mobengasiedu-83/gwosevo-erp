<?php

namespace App\Console\Commands;

use App\Domain\Marketing\AttributionEngine;
use App\Domain\Marketing\RevenueReconciler;
use App\Jobs\ReconcileAttributionJob;
use App\Models\Opportunity;
use App\Models\Organization;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Rebuild every revenue fact and re-credit the won deals it prices.
 *
 * Finance can change after a deal closes: an invoice is issued late, a payment settles, a credit note
 * is approved. Running this on a schedule picks those changes up, so a stored credit never keeps an
 * amount Finance has since revised. `--organization=` narrows the run and `--queue` hands each
 * organization to the queue instead of working inline.
 */
class ReconcileAttribution extends Command
{
    protected $signature = 'marketing:reconcile-attribution
        {--organization= : Only reconcile one organization ID}
        {--queue : Dispatch one job per organization instead of working inline}';

    protected $description = 'Rebuild attribution revenue facts from Finance documents and re-credit won deals';

    public function handle(RevenueReconciler $revenue, AttributionEngine $engine): int
    {
        if (! Schema::hasTable('revenue_facts') || ! Schema::hasTable('attribution_results')) {
            $this->warn('Attribution tables are not installed.');

            return self::SUCCESS;
        }

        if (! (bool) config('erp.features.marketing_attribution', true)) {
            $this->info('Attribution is switched off (MARKETING_ATTRIBUTION).');

            return self::SUCCESS;
        }

        $organizations = Organization::query()
            ->where('is_active', true)
            ->when($this->option('organization'), fn ($query) => $query->whereKey((int) $this->option('organization')))
            ->orderBy('id')
            ->pluck('id');

        if ($organizations->isEmpty()) {
            $this->info('No active organization is available to reconcile.');

            return self::SUCCESS;
        }

        $deals = 0;
        $facts = 0;
        $credits = 0;

        foreach ($organizations as $organizationId) {
            if ((bool) $this->option('queue')) {
                ReconcileAttributionJob::dispatch((int) $organizationId);

                continue;
            }

            $rebuilt = $revenue->rebuild((int) $organizationId);
            $facts += $rebuilt['facts'];
            $deals += $rebuilt['deals'];
            $credits += $engine->runOrganization((int) $organizationId)['credits'];
        }

        if ((bool) $this->option('queue')) {
            $this->info('Queued '.$organizations->count().' organization(s) for attribution reconciliation.');

            return self::SUCCESS;
        }

        $this->info('Reconciled '.$facts.' revenue fact(s) across '.$deals.' deal(s) and wrote '.$credits.' credit(s).');

        return self::SUCCESS;
    }
}
