<?php

namespace App\Jobs;

use App\Domain\Integrations\AnalyticsSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * One property, one report menu and one date window, read on the queue (task 2.02).
 *
 * The job is unique per chunk, so two dispatches of the same work collapse into one. The service then
 * takes a cache lock on the same grain and records every attempt on the sync run, which is what the
 * sync health screen shows. A rate-limited or transient answer is released back onto the queue with
 * Google's own Retry-After (or a jittered exponential wait) until the attempt cap is reached.
 */
class SyncPropertyReportJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** The service caps attempts itself at five; the queue cap is a second line of defence. */
    public int $tries = 5;

    public int $timeout = 300;

    /** A queued chunk stops being unique after this many seconds, so a lost job cannot block a day. */
    public int $uniqueFor = 900;

    public function __construct(
        public int $connectionId,
        public string $report,
        public string $snapshotFrom,
        public string $snapshotTo,
        public string $mode,
        public string $factsFrom,
        public string $factsTo
    ) {}

    public function uniqueId(): string
    {
        return implode(':', [$this->connectionId, $this->report, $this->factsFrom, $this->factsTo, $this->mode]);
    }

    public function handle(AnalyticsSyncService $sync): void
    {
        $outcome = $sync->execute(
            $this->connectionId,
            $this->report,
            $this->snapshotFrom,
            $this->snapshotTo,
            $this->mode,
            $this->factsFrom,
            $this->factsTo,
        );

        if ($outcome['retry_after'] !== null) {
            $this->release($outcome['retry_after']);
        }
    }
}
