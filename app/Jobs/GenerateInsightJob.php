<?php

namespace App\Jobs;

use App\Domain\Marketing\InsightGenerator;
use App\Domain\Marketing\InsightValidator;
use App\Models\InsightRun;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Generate one insight run from the snapshot it stored when it was queued.
 *
 * The job reads the run's own input snapshot instead of re-querying the board, so the model sees
 * exactly the figures recorded against the run and the snapshot hash stays meaningful. A provider
 * failure is recorded on the run and does not throw away the deterministic dashboard; a validated
 * answer waits for human review, and an answer that cites an unsupported metric is flagged with the
 * issues the validator found.
 */
class GenerateInsightJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    public int $uniqueFor = 600;

    public function __construct(public int $insightRunId) {}

    public function uniqueId(): string
    {
        return (string) $this->insightRunId;
    }

    public function handle(InsightGenerator $generator, InsightValidator $validator): void
    {
        $run = InsightRun::query()->find($this->insightRunId);
        if ($run === null || $run->review_status !== 'queued') {
            return;
        }

        try {
            $output = $generator->generate((array) $run->input_snapshot);
        } catch (\Throwable $exception) {
            $run->forceFill([
                'review_status' => 'failed',
                'error' => $exception instanceof \RuntimeException
                    ? $exception->getMessage()
                    : 'The insight run failed before a validated answer was produced. The executive figures are unaffected.',
                'model' => $generator->modelName(),
                'prompt_version' => InsightGenerator::PROMPT_VERSION,
                'generated_at' => now(),
            ])->save();

            Log::channel('daily')->warning('Executive insight generation failed.', [
                'organization_id' => (int) $run->organization_id,
                'insight_run_id' => (int) $run->id,
                'reason' => $run->error,
            ]);

            return;
        }

        $validation = $validator->validate($output, (array) $run->input_snapshot);

        $run->forceFill([
            'output' => $output,
            'validation_issues' => $validation['issues'] === [] ? null : $validation['issues'],
            'review_status' => $validation['valid'] ? 'pending' : 'flagged',
            'model' => $generator->modelName(),
            'prompt_version' => InsightGenerator::PROMPT_VERSION,
            'error' => null,
            'generated_at' => now(),
        ])->save();

        Log::channel('daily')->info('Executive insight generated.', [
            'organization_id' => (int) $run->organization_id,
            'insight_run_id' => (int) $run->id,
            'status' => $run->review_status,
            'issues' => count($validation['issues']),
        ]);
    }
}
