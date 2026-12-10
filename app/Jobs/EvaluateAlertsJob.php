<?php

namespace App\Jobs;

use App\Domain\Marketing\AlertEvaluator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Evaluate one organization's executive alert rules on the queue.
 *
 * The job is unique per organization for a short window, so an overlapping scheduler or two workers do
 * not evaluate the same complete period twice. Even if they did, the alert event's rule and window key
 * is unique, and the evaluator checks its own cooldown before writing — a duplicate is impossible from
 * both directions.
 */
class EvaluateAlertsJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    public int $uniqueFor = 900;

    public function __construct(public int $organizationId) {}

    public function uniqueId(): string
    {
        return (string) $this->organizationId;
    }

    public function handle(AlertEvaluator $evaluator): void
    {
        $evaluator->evaluate($this->organizationId);
    }
}
