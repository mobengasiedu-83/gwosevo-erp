<?php

namespace App\Console\Commands;

use App\Domain\Marketing\AlertEvaluator;
use App\Jobs\EvaluateAlertsJob;
use App\Models\Organization;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Evaluate every enabled executive alert rule for each active organization.
 *
 * The scheduled run keeps the alert feed current without opening a screen; `--organization=` narrows
 * it to one organization and `--queue` hands each one to the queue, where the job is unique per
 * organization. Only complete windows are evaluated, so running it in the morning never compares a
 * partial day with a full one.
 */
class EvaluateAlerts extends Command
{
    protected $signature = 'marketing:evaluate-alerts
        {--organization= : Only evaluate one organization ID}
        {--queue : Dispatch one job per organization instead of working inline}';

    protected $description = 'Evaluate executive alert rules against complete reporting windows';

    public function handle(AlertEvaluator $evaluator): int
    {
        if (! Schema::hasTable('alert_rules') || ! Schema::hasTable('alert_events')) {
            $this->warn('Executive alert tables are not installed.');

            return self::SUCCESS;
        }

        if (! (bool) config('erp.features.marketing_intelligence', true)) {
            $this->info('Executive intelligence is switched off (MARKETING_INTELLIGENCE).');

            return self::SUCCESS;
        }

        $organizations = Organization::query()
            ->where('is_active', true)
            ->when($this->option('organization'), fn ($query) => $query->whereKey((int) $this->option('organization')))
            ->orderBy('id')
            ->pluck('id');

        if ($organizations->isEmpty()) {
            $this->info('No active organization is available to evaluate.');

            return self::SUCCESS;
        }

        if ((bool) $this->option('queue')) {
            foreach ($organizations as $organizationId) {
                EvaluateAlertsJob::dispatch((int) $organizationId);
            }
            $this->info('Queued '.$organizations->count().' organization(s) for executive alert evaluation.');

            return self::SUCCESS;
        }

        $triggered = 0;
        foreach ($organizations as $organizationId) {
            $triggered += $evaluator->evaluate((int) $organizationId)['triggered'];
        }

        $this->info('Evaluated executive alerts for '.$organizations->count().' organization(s) and triggered '.$triggered.' new alert(s).');

        return self::SUCCESS;
    }
}
