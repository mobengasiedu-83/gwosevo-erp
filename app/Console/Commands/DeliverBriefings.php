<?php

namespace App\Console\Commands;

use App\Domain\Marketing\BriefingPeriod;
use App\Jobs\DeliverBriefingJob;
use App\Models\ExecutiveBriefing;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Turn every due executive briefing into its next occurrence.
 *
 * The schedule row is advanced before the job is dispatched, so a slow worker or an overlapping
 * scheduler cannot dispatch the same occurrence twice; even if it did, the delivery row is unique per
 * briefing, occurrence and recipient. The occurrence covers the complete period before the scheduled
 * time, not "now", so a late run still sends the correct week or month.
 */
class DeliverBriefings extends Command
{
    protected $signature = 'marketing:deliver-briefings
        {--organization= : Only dispatch briefings for one organization ID}
        {--queue : Dispatch each briefing to the queue instead of running it inline}';

    protected $description = 'Dispatch the executive briefings that are due';

    public function handle(BriefingPeriod $periods): int
    {
        if (! Schema::hasTable('executive_briefings')) {
            $this->warn('Executive briefing tables are not installed.');

            return self::SUCCESS;
        }

        if (! (bool) config('erp.features.marketing_intelligence', true)) {
            $this->info('Executive intelligence is switched off (MARKETING_INTELLIGENCE).');

            return self::SUCCESS;
        }

        $due = ExecutiveBriefing::query()
            ->where('is_active', true)
            ->when($this->option('organization'), fn ($query) => $query->where('organization_id', (int) $this->option('organization')))
            ->where(fn ($query) => $query->whereNull('next_run_at')->orWhere('next_run_at', '<=', now()))
            ->orderBy('id')
            ->get();

        if ($due->isEmpty()) {
            $this->info('No executive briefing is due.');

            return self::SUCCESS;
        }

        foreach ($due as $briefing) {
            $scheduledAt = $briefing->next_run_at === null
                ? CarbonImmutable::now()
                : CarbonImmutable::parse((string) $briefing->next_run_at);

            $occurrence = $periods->occurrenceFor($briefing, $scheduledAt);

            $briefing->forceFill(['next_run_at' => $periods->nextRun($briefing, CarbonImmutable::now())->toDateTimeString()])->save();

            if ((bool) $this->option('queue')) {
                DeliverBriefingJob::dispatch((int) $briefing->id, $occurrence['key']);
            } else {
                DeliverBriefingJob::dispatchSync((int) $briefing->id, $occurrence['key']);
            }
        }

        $this->info('Dispatched '.$due->count().' executive briefing(s).');

        return self::SUCCESS;
    }
}
