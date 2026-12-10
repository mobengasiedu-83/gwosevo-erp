<?php

namespace App\Domain\Integrations;

use App\Jobs\SyncPropertyReportJob;
use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleAnalyticsConnection;
use App\Models\GoogleAnalyticsDailyFact;
use App\Models\GoogleAnalyticsSyncRun;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Scheduling, chunking, idempotency and health for the GA4 property reads (Phase 2, tasks 2.01-2.04
 * and 2.08).
 *
 * The module never reads a property in one unbounded call. A unit of work is one property, one report
 * menu and one date window ("a chunk"); the scheduler dispatches those chunks on the queue, each one
 * locks its own grain, and the reporting service replaces exactly that grain when the answer arrives.
 * The consequences an operator relies on: replaying a chunk cannot duplicate a row, a failed chunk
 * leaves the previous figures on screen, and every attempt is visible on the sync health screen.
 */
class AnalyticsSyncService
{
    public const MODES = ['hourly', 'nightly', 'backfill', 'manual'];

    /** The nightly re-read window: Google keeps revising the last week of data. */
    public const NIGHTLY_DAYS = 7;

    /** How far back an initial backfill reaches, in days. */
    public const BACKFILL_DAYS = 90;

    /** One backfill job covers at most a week, so an interrupted run loses at most a week. */
    public const CHUNK_DAYS = 7;

    /** The rolling window the reporting screens default to. */
    public const SNAPSHOT_DAYS = 28;

    /** A property whose last good read is older than this is reported as stale. */
    public const STALE_AFTER_HOURS = 26;

    private const LOCK_SECONDS = 900;

    public function __construct(private GoogleAnalyticsReportingService $reporting) {}

    /**
     * The report menus a scheduled run refreshes.
     *
     * Product comparison is assembled from the overview figures and realtime has no period, so
     * neither is stored; with the Phase 1 flag off only the exact-period overview is read.
     *
     * @return list<string>
     */
    public function reports(): array
    {
        if (! (bool) config('erp.features.marketing_analytics_core', true)) {
            return ['overview'];
        }

        return array_values(array_diff(array_keys(GoogleAnalyticsReportingService::TABS), ['comparison', 'realtime']));
    }

    public function settings(): ?GoogleAnalyticsAppSettings
    {
        $settings = GoogleAnalyticsAppSettings::query()->find(1);

        return $settings !== null && filled($settings->client_id) && filled($settings->client_secret) ? $settings : null;
    }

    /** Whether a property may be read now: enabled, connected and not waiting for a reconnect. */
    public function allowed(GoogleAnalyticsConnection $connection): bool
    {
        return $connection->syncAllowed();
    }

    /**
     * Dispatch every chunk one mode covers.
     *
     * Hourly reads the newest complete day plus the rolling display window, nightly re-reads the last
     * seven complete days for late data, backfill walks the last 90 days seven days at a time, and a
     * manual run reads exactly the window the operator asked for. Days are complete in the property's
     * own timezone, because that is the day Google counts.
     *
     * @return array{dispatched: int, skipped: int, messages: list<string>}
     */
    public function dispatch(
        string $mode = 'hourly',
        ?int $organizationId = null,
        ?int $connectionId = null,
        ?CarbonImmutable $from = null,
        ?CarbonImmutable $to = null
    ): array {
        $mode = in_array($mode, self::MODES, true) ? $mode : 'hourly';
        $result = ['dispatched' => 0, 'skipped' => 0, 'messages' => []];

        $connections = GoogleAnalyticsConnection::query()
            ->where('is_active', true)
            ->when($organizationId, fn ($query) => $query->where('organization_id', $organizationId))
            ->when($connectionId, fn ($query) => $query->whereKey($connectionId))
            ->orderBy('organization_id')
            ->orderBy('property_id')
            ->get();

        if ($connections->isEmpty()) {
            $result['messages'][] = 'No enabled Google Analytics property is mapped.';

            return $result;
        }

        if ($this->settings() === null) {
            $result['messages'][] = 'The shared Google OAuth application is not configured in Integration & API Management.';

            return $result;
        }

        foreach ($connections as $connection) {
            if (! $this->allowed($connection)) {
                $result['skipped']++;
                $result['messages'][] = $connection->label().' is paused until its Google account is reconnected.';

                continue;
            }

            // The scheduler only picks up properties that asked for scheduled reads; an operator's
            // explicit manual or backfill run is obeyed for any enabled property.
            if (in_array($mode, ['hourly', 'nightly'], true) && ! in_array($connection->sync_frequency, ['hourly', 'daily'], true)) {
                $result['skipped']++;

                continue;
            }
            if ($mode === 'hourly' && $connection->sync_frequency !== 'hourly') {
                $result['skipped']++;

                continue;
            }

            foreach ($this->reports() as $report) {
                foreach ($this->chunks($mode, $connection, $from, $to) as $chunk) {
                    SyncPropertyReportJob::dispatch(
                        (int) $connection->id,
                        $report,
                        $chunk['snapshot_from'],
                        $chunk['snapshot_to'],
                        $mode,
                        $chunk['facts_from'],
                        $chunk['facts_to'],
                    );
                    $result['dispatched']++;
                }
            }
        }

        Log::channel('integrations')->info('Google Analytics sync dispatched.', [
            'mode' => $mode,
            'organization_id' => $organizationId,
            'connection_id' => $connectionId,
            'dispatched' => $result['dispatched'],
            'skipped' => $result['skipped'],
        ]);

        return $result;
    }

    /**
     * The windows one property is read for in this mode.
     *
     * @return list<array{snapshot_from: string, snapshot_to: string, facts_from: string, facts_to: string}>
     */
    public function chunks(string $mode, GoogleAnalyticsConnection $connection, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): array
    {
        $timezone = filled($connection->timezone) ? (string) $connection->timezone : 'UTC';
        $yesterday = $this->today($timezone)->subDay();

        $chunk = fn (CarbonImmutable $start, CarbonImmutable $end) => [
            'snapshot_from' => $start->toDateString(),
            'snapshot_to' => $end->toDateString(),
            'facts_from' => $start->toDateString(),
            'facts_to' => $end->toDateString(),
        ];

        return match ($mode) {
            'hourly' => [[
                'snapshot_from' => $yesterday->subDays(self::SNAPSHOT_DAYS - 1)->toDateString(),
                'snapshot_to' => $yesterday->toDateString(),
                'facts_from' => $yesterday->toDateString(),
                'facts_to' => $yesterday->toDateString(),
            ]],
            'nightly' => [[
                'snapshot_from' => $yesterday->subDays(self::SNAPSHOT_DAYS - 1)->toDateString(),
                'snapshot_to' => $yesterday->toDateString(),
                'facts_from' => $yesterday->subDays(self::NIGHTLY_DAYS - 1)->toDateString(),
                'facts_to' => $yesterday->toDateString(),
            ]],
            'backfill' => $this->backfillChunks($chunk, $yesterday, $from, $to),
            default => [
                $chunk($from ?? $yesterday->subDays(self::SNAPSHOT_DAYS - 1), $to ?? $yesterday),
            ],
        };
    }

    /**
     * Seven-day chunks walking back 90 days, so one slow or failed provider call costs one week.
     *
     * @param  callable(CarbonImmutable, CarbonImmutable): array<string, string>  $chunk
     * @return list<array<string, string>>
     */
    private function backfillChunks(callable $chunk, CarbonImmutable $yesterday, ?CarbonImmutable $from, ?CarbonImmutable $to): array
    {
        $end = ($to ?? $yesterday)->startOfDay();
        $start = ($from ?? $end->subDays(self::BACKFILL_DAYS - 1))->startOfDay();
        if ($start->greaterThan($end)) {
            [$start, $end] = [$end, $start];
        }

        $chunks = [];
        for ($cursor = $start; $cursor->lessThanOrEqualTo($end); $cursor = $cursor->addDays(self::CHUNK_DAYS)) {
            $chunkEnd = $cursor->addDays(self::CHUNK_DAYS - 1);
            $chunks[] = $chunk($cursor, $chunkEnd->greaterThan($end) ? $end : $chunkEnd);
        }

        return $chunks;
    }

    private function today(string $timezone): CarbonImmutable
    {
        try {
            return CarbonImmutable::now($timezone)->startOfDay();
        } catch (Throwable) {
            return CarbonImmutable::now('UTC')->startOfDay();
        }
    }

    /**
     * Run one chunk: lock its grain, read it, and record the outcome.
     *
     * The lock is taken on the property, report and fact window, which is the grain a replay would
     * otherwise duplicate. A worker that cannot take the lock leaves the chunk to the worker that has
     * it instead of reading the same property twice.
     *
     * @return array{status: string, retry_after: int|null, message: string|null}
     */
    public function execute(
        int $connectionId,
        string $report,
        string $snapshotFrom,
        string $snapshotTo,
        string $mode,
        string $factsFrom,
        string $factsTo
    ): array {
        $connection = GoogleAnalyticsConnection::query()->find($connectionId);
        if ($connection === null) {
            return ['status' => 'skipped', 'retry_after' => null, 'message' => 'The property mapping no longer exists.'];
        }

        $run = $this->runFor($connection, $report, $factsFrom, $factsTo, $mode);

        if (! $this->allowed($connection)) {
            $this->finish($run, 'paused', 'paused', 'This property is paused until its Google account is reconnected.');

            return ['status' => 'paused', 'retry_after' => null, 'message' => 'Property '.$connection->property_id.' is paused.'];
        }

        $settings = $this->settings();
        if ($settings === null) {
            $this->finish($run, 'failed', 'unconfigured', 'The shared Google OAuth application is not configured.');

            return ['status' => 'failed', 'retry_after' => null, 'message' => 'The shared Google OAuth application is not configured.'];
        }

        $lock = Cache::lock($this->lockKey($connection, $report, $factsFrom, $factsTo), self::LOCK_SECONDS);
        if (! $lock->get()) {
            $this->finish($run, 'skipped', 'locked', 'Another worker is already reading this chunk.');

            return ['status' => 'skipped', 'retry_after' => null, 'message' => 'This chunk is already being read.'];
        }

        try {
            $run->forceFill([
                'status' => 'running',
                'attempts' => $run->attempts + 1,
                'started_at' => now(),
                'finished_at' => null,
                'error_code' => null,
                'error_message' => null,
            ])->save();

            $outcome = $this->reporting->syncRange(
                $settings,
                $connection,
                $report,
                CarbonImmutable::parse($snapshotFrom)->startOfDay(),
                CarbonImmutable::parse($snapshotTo)->startOfDay(),
                '',
                CarbonImmutable::parse($factsFrom)->startOfDay(),
                CarbonImmutable::parse($factsTo)->startOfDay(),
            );

            if ($outcome['stored'] === 0 && $outcome['failed'] !== []) {
                // Every block failed: this is a provider failure, not an empty period.
                return $this->providerFailure($run, $connection, $outcome['exception'], mb_substr(implode(' ', $outcome['failed']), 0, 2000));
            }

            // A rate-limited or transient answer on one block means the chunk is not settled yet.
            if ($outcome['failed'] !== [] && $outcome['exception']?->retryable()) {
                return $this->providerFailure($run, $connection, $outcome['exception'], mb_substr(implode(' ', $outcome['failed']), 0, 2000));
            }

            $status = $outcome['failed'] === [] ? 'complete' : 'partial';
            $this->finish($run, $status, $outcome['failed'] === [] ? null : 'partial', $outcome['failed'] === [] ? null : mb_substr(implode(' ', $outcome['failed']), 0, 2000), $outcome);

            // A chunk that stored figures is a success for this property, even if one block was skipped.
            if ($outcome['stored'] > 0) {
                $connection->forceFill(['last_successful_sync_at' => now()])->save();
            }

            return ['status' => $status, 'retry_after' => null, 'message' => null];
        } catch (ProviderRequestException $exception) {
            return $this->providerFailure($run, $connection, $exception, null);
        } catch (Throwable $exception) {
            $this->finish($run, 'failed', 'exception', mb_substr($exception->getMessage() ?: $exception::class, 0, 2000));
            $this->alert($connection, 'failed', $exception->getMessage() ?: $exception::class);

            throw $exception;
        } finally {
            $lock->release();
        }
    }

    private function lockKey(GoogleAnalyticsConnection $connection, string $report, string $from, string $to): string
    {
        return 'ga4:sync:'.(int) $connection->id.':'.$report.':'.$from.':'.$to;
    }

    /**
     * The run row for one chunk, reset to queued when a finished chunk is dispatched again.
     *
     * Re-dispatching a chunk that already succeeded starts a new attempt streak instead of counting
     * towards the retry cap, so an hourly schedule that runs twice in a day is not treated as five
     * failures.
     */
    private function runFor(GoogleAnalyticsConnection $connection, string $report, string $from, string $to, string $mode): GoogleAnalyticsSyncRun
    {
        $scope = fn () => GoogleAnalyticsSyncRun::query()
            ->where('google_analytics_connection_id', (int) $connection->id)
            ->where('report', $report)
            ->whereDate('window_start', $from)
            ->whereDate('window_end', $to)
            ->where('mode', $mode);

        $run = $scope()->first();

        if ($run === null) {
            try {
                $run = GoogleAnalyticsSyncRun::query()->create([
                    'organization_id' => (int) $connection->organization_id,
                    'google_analytics_connection_id' => (int) $connection->id,
                    'report' => $report,
                    'mode' => $mode,
                    'window_start' => CarbonImmutable::parse($from)->startOfDay(),
                    'window_end' => CarbonImmutable::parse($to)->startOfDay(),
                    'status' => 'queued',
                ]);
            } catch (UniqueConstraintViolationException) {
                // A unique race with a worker that just created the same chunk.
                $run = $scope()->firstOrFail();
            }
        }

        if (in_array($run->status, ['complete', 'partial', 'skipped', 'paused', 'failed'], true)) {
            $run->forceFill(['status' => 'queued', 'attempts' => 0, 'error_code' => null, 'error_message' => null])->save();
        }

        return $run;
    }

    /**
     * Record the outcome of one attempt.
     *
     * @param  array{stored?: int, failed?: list<string>, rows?: int, facts?: int}  $counters
     */
    private function finish(
        GoogleAnalyticsSyncRun $run,
        string $status,
        ?string $errorCode,
        ?string $errorMessage,
        array $counters = [],
        bool $finished = true
    ): void {
        $attributes = [
            'status' => $status,
            'error_code' => $errorCode,
            'error_message' => $errorMessage,
        ];
        if (isset($counters['stored'])) {
            $attributes['blocks'] = (int) $counters['stored'];
        }
        if (isset($counters['rows'])) {
            $attributes['rows'] = (int) $counters['rows'];
        }
        if ($finished) {
            $attributes['finished_at'] = now();
        }

        $run->forceFill($attributes)->save();
    }

    /**
     * Record a provider failure and decide whether another attempt is allowed.
     *
     * @return array{status: string, retry_after: int|null, message: string|null}
     */
    private function providerFailure(
        GoogleAnalyticsSyncRun $run,
        GoogleAnalyticsConnection $connection,
        ?ProviderRequestException $exception,
        ?string $fallbackMessage
    ): array {
        $message = $exception?->getMessage() ?? $fallbackMessage ?? 'The provider did not answer.';
        $code = $exception?->errorCode ?? ($exception?->httpStatus !== null ? 'http_'.$exception->httpStatus : 'provider_error');

        if ($connection->fresh()?->token_state === 'reconnect_required') {
            $this->finish($run, 'paused', 'reconnect_required', mb_substr($message, 0, 2000));
            $this->alert($connection, 'reconnect', $message);

            return ['status' => 'paused', 'retry_after' => null, 'message' => $message];
        }

        $retryable = $exception === null || $exception->retryable();
        if ($retryable && $run->attempts < GoogleAnalyticsSyncRun::MAX_ATTEMPTS) {
            $delay = $this->retryDelay($run->attempts, $exception?->retryAfter);
            $this->finish($run, 'retrying', $code, mb_substr($message, 0, 2000), [], false);

            return ['status' => 'retrying', 'retry_after' => $delay, 'message' => $message];
        }

        $this->finish($run, 'failed', $code, mb_substr($message, 0, 2000));
        $this->alert($connection, 'failed', $message);

        return ['status' => 'failed', 'retry_after' => null, 'message' => $message];
    }

    /**
     * How long to wait before the next attempt.
     *
     * Google's Retry-After wins when it sends one; otherwise the wait doubles per attempt with a few
     * seconds of jitter, so several properties hitting the same quota do not all come back at once.
     */
    public function retryDelay(int $attempt, ?int $retryAfter = null): int
    {
        if ($retryAfter !== null) {
            return max(5, min(900, $retryAfter));
        }

        return min(900, (2 ** max(1, $attempt)) * 30) + random_int(0, 15);
    }

    /**
     * The health of one property, from what this system already knows.
     *
     * No provider probe is made: a fifteen-minute probe per property would spend the very quota the
     * reports need, so the check is local (last success, newest attempt, token state, coverage) and
     * the quota warnings Google returned are already stored with the figures.
     */
    public function healthStatus(GoogleAnalyticsConnection $connection): string
    {
        if (! $connection->syncAllowed()) {
            return 'paused';
        }

        $latest = $connection->syncRuns()->orderByDesc('updated_at')->first();
        if ($latest !== null && $latest->status === 'failed') {
            return 'failing';
        }

        $lastSuccess = $connection->syncRuns()->whereIn('status', ['complete', 'partial'])->max('finished_at');
        if ($lastSuccess === null) {
            return $connection->sync_frequency === 'manual' ? 'idle' : 'stale';
        }

        return CarbonImmutable::parse($lastSuccess)->lessThan(CarbonImmutable::now()->subHours(self::STALE_AFTER_HOURS))
            ? 'stale'
            : 'ok';
    }

    /**
     * Check every enabled property and record the answer, alerting once per hour per problem.
     *
     * @return array{checked: int, ok: int, idle: int, stale: int, failing: int, paused: int}
     */
    public function checkHealth(?int $organizationId = null): array
    {
        $counts = ['checked' => 0, 'ok' => 0, 'idle' => 0, 'stale' => 0, 'failing' => 0, 'paused' => 0];

        $connections = GoogleAnalyticsConnection::query()
            ->where('is_active', true)
            ->when($organizationId, fn ($query) => $query->where('organization_id', $organizationId))
            ->get();

        foreach ($connections as $connection) {
            $status = $this->healthStatus($connection);
            $connection->forceFill(['last_health_status' => $status, 'last_health_check_at' => now()])->save();

            $counts['checked']++;
            $counts[$status] = ($counts[$status] ?? 0) + 1;

            if (in_array($status, ['stale', 'failing'], true)) {
                $this->alert($connection, $status, $connection->label().' has no current reading ('.$status.'). Load it again or check the connection.');
            }
        }

        Log::channel('integrations')->info('Google Analytics health checked.', $counts + ['organization_id' => $organizationId]);

        return $counts;
    }

    /**
     * The days this property actually holds, per report menu.
     *
     * @return array{from: string|null, to: string|null, days: int, fetched_at: string|null}
     */
    public function coverageFor(GoogleAnalyticsConnection $connection): array
    {
        $row = GoogleAnalyticsDailyFact::query()
            ->where('google_analytics_connection_id', (int) $connection->id)
            ->selectRaw('MIN(fact_date) as first_day, MAX(fact_date) as last_day, MAX(fetched_at) as fetched_at, COUNT(DISTINCT fact_date) as day_count')
            ->first();

        $first = $row?->first_day;
        $last = $row?->last_day;

        return [
            'from' => $first === null ? null : mb_substr((string) $first, 0, 10),
            'to' => $last === null ? null : mb_substr((string) $last, 0, 10),
            'days' => (int) ($row?->day_count ?? 0),
            'fetched_at' => $row?->fetched_at === null ? null : (string) $row->fetched_at,
        ];
    }

    /**
     * Queued and retrying chunks, with the age of the oldest one.
     *
     * @return array{pending: int, oldest_seconds: int}
     */
    public function queueLag(?int $organizationId = null): array
    {
        $query = GoogleAnalyticsSyncRun::query()
            ->whereIn('status', ['queued', 'retrying', 'running'])
            ->when($organizationId, fn ($builder) => $builder->where('organization_id', $organizationId));

        $pending = (clone $query)->count();
        $oldest = (clone $query)->min('created_at');

        return [
            'pending' => $pending,
            'oldest_seconds' => $oldest === null ? 0 : max(0, now()->getTimestamp() - CarbonImmutable::parse($oldest)->getTimestamp()),
        ];
    }

    /** Alert once an hour per property and problem, so a broken connector is loud but not noisy. */
    private function alert(GoogleAnalyticsConnection $connection, string $kind, string $message): void
    {
        $connection->forceFill(['last_health_status' => $kind === 'reconnect' ? 'paused' : $kind])->save();

        if (! Cache::add('ga4:alert:'.(int) $connection->id.':'.$kind, true, 3600)) {
            return;
        }

        Log::channel('integrations')->alert('Google Analytics automation needs attention.', [
            'organization_id' => (int) $connection->organization_id,
            'property_id' => (string) $connection->property_id,
            'kind' => $kind,
            'message' => mb_substr($message, 0, 500),
        ]);
    }
}
