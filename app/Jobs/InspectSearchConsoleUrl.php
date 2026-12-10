<?php

namespace App\Jobs;

use App\Domain\Integrations\ProviderRequestException;
use App\Domain\Integrations\SearchConsoleInspectionService;
use App\Models\GoogleSearchConsoleInspection;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * One sampled URL inspection, run on the queue (task 3.05).
 *
 * The request was already validated against the property and the daily allowance before this job was
 * dispatched, so the job only talks to Google and stores the answer. The job is unique per inspection
 * row, so a double click cannot spend the allowance twice, and a rate-limited answer is released back
 * onto the queue instead of being recorded as a verdict.
 */
class InspectSearchConsoleUrl implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 60;

    public int $uniqueFor = 300;

    public function __construct(public int $inspectionId) {}

    public function uniqueId(): string
    {
        return (string) $this->inspectionId;
    }

    public function handle(SearchConsoleInspectionService $inspections): void
    {
        $inspection = GoogleSearchConsoleInspection::query()->find($this->inspectionId);
        // A completed, failed or deferred row has nothing left to do; only a queued one is inspected.
        if (! $inspection || ! in_array($inspection->status, ['queued', 'running'], true)) {
            return;
        }

        try {
            $inspections->run($inspection);
        } catch (ProviderRequestException $exception) {
            if ($exception->retryable() && $this->attempts() < $this->tries) {
                $this->release(min(300, $exception->retryAfter ?? 60));
            }
        }
    }
}
