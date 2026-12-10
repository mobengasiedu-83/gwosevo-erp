<?php

namespace App\Http\Controllers;

use App\Domain\Administration\Modules;
use App\Domain\Integrations\AnalyticsSyncService;
use App\Domain\Integrations\GoogleAnalyticsReportingService;
use App\Jobs\ExportReportJob;
use App\Models\GoogleAnalyticsConnection;
use App\Models\GoogleAnalyticsReportExport;
use App\Models\GoogleAnalyticsReportSchedule;
use App\Models\GoogleAnalyticsSavedReport;
use App\Models\GoogleAnalyticsSyncRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Reports, delivery schedules, export history and sync health for the GA4 module (Phase 2).
 *
 * Every action is authorised on the server: reading needs the analytics view permission, queueing an
 * export, saving a definition or scheduling a delivery needs its own permission, and a property or
 * export that belongs to another organization is refused instead of being ignored. Loading a file is
 * authorised again at download time, because access can change between the request and the click.
 */
class AnalyticsReportsController extends Controller
{
    private const PERIOD_KINDS = [
        'last_7_days' => 'The last 7 complete days',
        'last_28_days' => 'The last 28 complete days',
        'last_90_days' => 'The last 90 complete days',
        'custom' => 'Fixed start and end dates',
    ];

    public function index(Request $request, AnalyticsSyncService $sync)
    {
        $this->guard($request, 'marketing.analytics.view');
        $org = $this->organisation($request);

        $connections = GoogleAnalyticsConnection::query()
            ->where('organization_id', $org)
            ->orderBy('property_id')
            ->get();

        $health = $connections->map(function (GoogleAnalyticsConnection $connection) use ($sync) {
            return [
                'connection' => $connection,
                'status' => $sync->healthStatus($connection),
                'coverage' => $sync->coverageFor($connection),
                'last_run' => $connection->syncRuns()->orderByDesc('updated_at')->first(),
            ];
        });

        $exports = GoogleAnalyticsReportExport::query()
            ->where('organization_id', $org)
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        $runs = GoogleAnalyticsSyncRun::query()
            ->where('organization_id', $org)
            ->with('connection')
            ->orderByDesc('updated_at')
            ->limit(25)
            ->get();

        return view('marketing.analytics-reports', [
            'connections' => $connections,
            'savedReports' => GoogleAnalyticsSavedReport::query()->where('organization_id', $org)->orderBy('name')->get(),
            'schedules' => GoogleAnalyticsReportSchedule::query()->where('organization_id', $org)->orderBy('id')->get(),
            'exports' => $exports,
            'runs' => $runs,
            'health' => $health,
            'queueLag' => $sync->queueLag($org),
            'reports' => $this->reportOptions(),
            'platforms' => ['website' => 'Website', 'mobile_app' => 'Mobile app'],
            'channels' => GoogleAnalyticsReportingService::CHANNELS,
            'periodKinds' => self::PERIOD_KINDS,
            'frequencies' => GoogleAnalyticsReportSchedule::FREQUENCIES,
            'formats' => GoogleAnalyticsReportExport::FORMATS,
            'canExport' => $this->canAny($request, ['marketing.analytics.export', 'marketing.analytics.manage']),
            'canSchedule' => $this->canAny($request, ['marketing.analytics.schedule', 'marketing.analytics.manage']),
            'canSync' => $this->canAny($request, ['marketing.analytics.sync.manage', 'marketing.analytics.manage']),
        ]);
    }

    /**
     * Save (or re-save) a report definition.
     *
     * The stored definition is frozen: only approved menus, one product, one platform, one channel and
     * one of four window types may be recorded, and re-saving the same name increments the version so
     * an old export can always say which definition produced it.
     */
    public function storeReport(Request $request, GoogleAnalyticsReportingService $reporting)
    {
        $this->guardAny($request, ['marketing.analytics.export', 'marketing.analytics.manage']);
        $org = $this->organisation($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'report' => ['required', Rule::in(array_keys($this->reportOptions()))],
            'platform' => ['nullable', Rule::in(['website', 'mobile_app'])],
            'channel' => ['nullable', Rule::in(GoogleAnalyticsReportingService::CHANNELS)],
            'connection' => ['nullable', 'integer'],
            'period_kind' => ['required', Rule::in(array_keys(self::PERIOD_KINDS))],
            'from' => ['nullable', 'date_format:Y-m-d', 'required_if:period_kind,custom'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from', 'required_if:period_kind,custom'],
        ]);

        $connection = $this->scopedConnection($org, $data['connection'] ?? null);
        $tab = (string) $data['report'];
        $platform = $data['platform'] ?? null;

        $metrics = [];
        foreach ($reporting->blocks($tab, $platform) as $block) {
            foreach ((array) ($block['metrics'] ?? []) as $metric) {
                $metrics[(string) $metric['key']] = (string) $metric['label'];
            }
        }

        $definition = [
            'report' => $tab,
            'report_label' => $this->reportOptions()[$tab],
            'platform' => $platform,
            'channel' => ($data['channel'] ?? '') === '' ? null : $data['channel'],
            'connection' => $connection?->id,
            'period' => ['kind' => $data['period_kind'], 'from' => $data['from'] ?? null, 'to' => $data['to'] ?? null],
            'metrics' => $metrics,
            'defined_at' => now()->toIso8601String(),
            'defined_by' => (int) $request->user()->id,
        ];

        $existing = GoogleAnalyticsSavedReport::query()
            ->where('organization_id', $org)
            ->where('name', $data['name'])
            ->first();

        $saved = GoogleAnalyticsSavedReport::query()->updateOrCreate(
            ['organization_id' => $org, 'name' => $data['name']],
            [
                'report' => $tab,
                'platform' => $platform,
                'channel' => $definition['channel'],
                'google_analytics_connection_id' => $connection?->id,
                'period_kind' => $data['period_kind'],
                'period_start' => $data['period_kind'] === 'custom' ? $data['from'] : null,
                'period_end' => $data['period_kind'] === 'custom' ? $data['to'] : null,
                'version' => ($existing?->version ?? 0) + 1,
                'definition' => $definition,
                'is_shared' => true,
                'created_by' => $existing?->created_by ?? $request->user()->id,
            ]
        );

        Log::channel('integrations')->info('Google Analytics report definition saved.', [
            'organization_id' => $org,
            'saved_report_id' => (int) $saved->id,
            'report' => $tab,
            'version' => (int) $saved->version,
            'actor_id' => $request->user()->id,
        ]);

        return back()->with('success', $saved->name.' saved as version '.$saved->version.'.');
    }

    /**
     * Queue an export and answer immediately with its reference (task 2.06).
     *
     * The report is always built from stored figures, so queueing an export never spends provider
     * quota; a rolling window is resolved now so the history shows the dates that were exported.
     */
    public function queueExport(Request $request)
    {
        $this->guardAny($request, ['marketing.analytics.export', 'marketing.analytics.manage']);
        $org = $this->organisation($request);

        $data = $request->validate([
            'saved_report_id' => ['nullable', 'integer'],
            'report' => ['nullable', Rule::in(array_keys($this->reportOptions()))],
            'format' => ['required', Rule::in(array_keys(GoogleAnalyticsReportExport::FORMATS))],
            'platform' => ['nullable', Rule::in(['website', 'mobile_app'])],
            'channel' => ['nullable', Rule::in(GoogleAnalyticsReportingService::CHANNELS)],
            'connection' => ['nullable', 'integer'],
            'period_kind' => ['nullable', Rule::in(array_keys(self::PERIOD_KINDS))],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $saved = null;
        if (filled($data['saved_report_id'] ?? null)) {
            $saved = GoogleAnalyticsSavedReport::query()
                ->where('organization_id', $org)
                ->find((int) $data['saved_report_id']);
            abort_if($saved === null, 404);
        }

        $report = $saved?->report ?? ($data['report'] ?? null);
        abort_if($report === null || ! array_key_exists($report, $this->reportOptions()), 422, 'Choose a report menu to export.');

        // An explicit pair of dates from the screen is a fixed window; anything else is rolling.
        $periodKind = $saved?->period_kind ?? ($data['period_kind'] ?? null);
        if ($periodKind === null && filled($data['from'] ?? null) && filled($data['to'] ?? null)) {
            $periodKind = 'custom';
        }

        $filters = [
            'report' => $report,
            'platform' => $saved?->platform ?? ($data['platform'] ?? null),
            'channel' => $saved?->channel ?? (($data['channel'] ?? '') === '' ? null : $data['channel']),
            'connection' => $saved?->google_analytics_connection_id ?? ($data['connection'] ?? null),
            'period_kind' => $periodKind ?? 'last_28_days',
            'from' => $saved?->period_start?->toDateString() ?? ($data['from'] ?? null),
            'to' => $saved?->period_end?->toDateString() ?? ($data['to'] ?? null),
        ];

        if (filled($filters['connection'])) {
            $this->scopedConnection($org, (int) $filters['connection']);
        }

        [$from, $to] = GoogleAnalyticsReportSchedule::windowFor($filters);
        $filters['from'] = $from;
        $filters['to'] = $to;
        $filters['saved_report_id'] = $saved?->id;
        $filters['version'] = $saved?->version;

        $export = GoogleAnalyticsReportExport::query()->create([
            'organization_id' => $org,
            'google_analytics_saved_report_id' => $saved?->id,
            'report' => $report,
            'format' => $data['format'],
            'filters' => $filters,
            'status' => 'queued',
            'requested_by' => $request->user()->id,
        ]);

        ExportReportJob::dispatch((int) $export->id);

        Log::channel('integrations')->info('Google Analytics export queued.', [
            'organization_id' => $org,
            'export_id' => (int) $export->id,
            'report' => $report,
            'format' => $export->format,
            'period_start' => $from,
            'period_end' => $to,
            'actor_id' => $request->user()->id,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'data' => ['export_id' => (int) $export->id, 'status' => $export->status, 'format' => $export->format],
                'meta' => ['status' => 'queued', 'source' => 'stored', 'coverage' => ['from' => $from, 'to' => $to], 'warnings' => []],
            ], 202);
        }

        return back()->with('success', 'Export #'.$export->id.' queued as '.strtoupper($export->format).'. It appears in the export history as soon as the queue worker has written it.');
    }

    /**
     * Download a finished export.
     *
     * Access is decided again here: the file, the organization, the requester and the expiry are all
     * checked on every click, so a link saved in an inbox stops working with the access it relied on.
     */
    public function download(Request $request, GoogleAnalyticsReportExport $export)
    {
        $this->guard($request, 'marketing.analytics.view');
        $org = $this->organisation($request);
        abort_unless((int) $export->organization_id === $org, 403);
        abort_unless($this->mayReadExport($request, $export), 403);

        return $this->send($request, $export);
    }

    /** Download through a signed link that belongs to one named recipient (task 2.07). */
    public function downloadForRecipient(Request $request, GoogleAnalyticsReportExport $export, int $recipient)
    {
        $this->guard($request, 'marketing.analytics.view');
        $org = $this->organisation($request);
        abort_unless((int) $export->organization_id === $org, 403);
        abort_unless((int) $request->user()->id === $recipient, 403, 'This download link was issued to another recipient.');

        return $this->send($request, $export);
    }

    private function send(Request $request, GoogleAnalyticsReportExport $export)
    {
        abort_unless($export->downloadable(), 410, 'This export has expired or is not ready. Queue it again from Reports.');
        abort_unless(Storage::disk('local')->exists((string) $export->storage_path), 404);

        Log::channel('integrations')->info('Google Analytics export downloaded.', [
            'organization_id' => (int) $export->organization_id,
            'export_id' => (int) $export->id,
            'report' => $export->report,
            'actor_id' => $request->user()->id,
        ]);

        return Storage::disk('local')->download((string) $export->storage_path, $export->filename(), [
            'Content-Type' => $export->mimeType(),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** The requester may always read their own export; a colleague needs the export permission. */
    private function mayReadExport(Request $request, GoogleAnalyticsReportExport $export): bool
    {
        return (int) ($export->requested_by ?? 0) === (int) $request->user()->id
            || $this->canAny($request, ['marketing.analytics.export', 'marketing.analytics.manage']);
    }

    /**
     * Schedule a saved report.
     *
     * Only the user ids are stored. Whether each person may actually receive the file is decided when
     * the mail is sent, so a later access change takes effect without editing the schedule.
     */
    public function storeSchedule(Request $request)
    {
        $this->guardAny($request, ['marketing.analytics.schedule', 'marketing.analytics.manage']);
        $org = $this->organisation($request);

        $data = $request->validate([
            'saved_report_id' => ['required', 'integer'],
            'frequency' => ['required', Rule::in(array_keys(GoogleAnalyticsReportSchedule::FREQUENCIES))],
            'format' => ['required', Rule::in(array_keys(GoogleAnalyticsReportExport::FORMATS))],
            'recipient_user_ids' => ['required', 'string', 'max:1000'],
        ]);

        $saved = GoogleAnalyticsSavedReport::query()->where('organization_id', $org)->find((int) $data['saved_report_id']);
        abort_if($saved === null, 404);

        $ids = collect(preg_split('/\D+/', $data['recipient_user_ids']) ?: [])
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->take(10)
            ->values();

        $valid = User::query()
            ->whereIn('id', $ids)
            ->where('status', 'active')
            ->whereHas('organizations', fn ($query) => $query->whereKey($org))
            ->pluck('id')
            ->map(fn ($id) => (int) $id);

        abort_if($ids->isEmpty() || $valid->count() !== $ids->count(), 422, 'Choose active recipients who belong to this organization.');

        $next = match ($data['frequency']) {
            'daily' => now()->addDay()->startOfHour(),
            'monthly' => now()->addMonthNoOverflow()->startOfHour(),
            default => now()->addWeek()->startOfHour(),
        };

        $filters = [
            'report' => $saved->report,
            'platform' => $saved->platform,
            'channel' => $saved->channel,
            'connection' => $saved->google_analytics_connection_id,
            'period_kind' => $saved->period_kind,
            'from' => $saved->period_start?->toDateString(),
            'to' => $saved->period_end?->toDateString(),
        ];

        $schedule = GoogleAnalyticsReportSchedule::query()->create([
            'organization_id' => $org,
            'google_analytics_saved_report_id' => (int) $saved->id,
            'report' => $saved->report,
            'frequency' => $data['frequency'],
            'recipient_user_ids' => $valid->values()->all(),
            'filters' => $filters,
            'format' => $data['format'],
            'is_active' => true,
            'next_run_at' => $next,
            'created_by' => $request->user()->id,
        ]);

        Log::channel('integrations')->info('Google Analytics report schedule saved.', [
            'organization_id' => $org,
            'schedule_id' => (int) $schedule->id,
            'frequency' => $schedule->frequency,
            'recipients' => count($schedule->recipient_user_ids),
            'actor_id' => $request->user()->id,
        ]);

        return back()->with('success', $saved->name.' will be sent '.strtolower(GoogleAnalyticsReportSchedule::FREQUENCIES[$schedule->frequency]).' as '.strtoupper($schedule->format).' to '.count($schedule->recipient_user_ids).' recipient(s).');
    }

    /** Stop a schedule. Its export history and files are kept until they expire. */
    public function deleteSchedule(Request $request, GoogleAnalyticsReportSchedule $schedule)
    {
        $this->guardAny($request, ['marketing.analytics.schedule', 'marketing.analytics.manage']);
        $org = $this->organisation($request);
        abort_unless((int) $schedule->organization_id === $org, 403);

        $schedule->forceFill(['is_active' => false])->save();

        return back()->with('success', 'The delivery schedule was stopped.');
    }

    /**
     * Queue a property read by hand: the newest complete day, a nightly-style catch-up, a backfill or
     * an exact window. The scheduler uses the same service, so a manual run and a scheduled run cannot
     * produce a different grain.
     */
    public function sync(Request $request, AnalyticsSyncService $sync)
    {
        $this->guardAny($request, ['marketing.analytics.sync.manage', 'marketing.analytics.manage']);
        $org = $this->organisation($request);

        $data = $request->validate([
            'mode' => ['required', Rule::in(AnalyticsSyncService::MODES)],
            'connection' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $connection = $this->scopedConnection($org, $data['connection'] ?? null);
        $from = filled($data['from'] ?? null) ? CarbonImmutable::parse($data['from'])->startOfDay() : null;
        $to = filled($data['to'] ?? null) ? CarbonImmutable::parse($data['to'])->startOfDay() : null;

        $result = $sync->dispatch($data['mode'], $org, $connection?->id, $from, $to);

        $message = $result['dispatched'].' property read(s) queued for '.$data['mode'].'. The sync health table below shows each chunk as it finishes.';
        foreach (array_unique($result['messages']) as $note) {
            $message .= ' '.$note;
        }

        Log::channel('integrations')->info('Google Analytics manual sync requested.', [
            'organization_id' => $org,
            'mode' => $data['mode'],
            'connection_id' => $connection?->id,
            'dispatched' => $result['dispatched'],
            'actor_id' => $request->user()->id,
        ]);

        return back()->with($result['dispatched'] === 0 ? 'warning' : 'success', $message);
    }

    /** The report menus a saved report or export may name: every dated menu the module stores. */
    private function reportOptions(): array
    {
        return array_diff_key(
            GoogleAnalyticsReportingService::TABS,
            array_flip(['comparison', 'realtime'])
        );
    }

    /** A property named by the request, refused when it belongs to another organization. */
    private function scopedConnection(int $organizationId, ?int $connectionId): ?GoogleAnalyticsConnection
    {
        if ($connectionId === null || $connectionId <= 0) {
            return null;
        }

        $connection = GoogleAnalyticsConnection::query()->find($connectionId);
        abort_if($connection === null, 404);
        abort_unless((int) $connection->organization_id === $organizationId, 403, 'That product is not mapped to a Google Analytics property in this organization.');

        return $connection;
    }

    private function guard(Request $request, string $ability): void
    {
        abort_unless((bool) config('erp.features.marketing_analytics_automation', true), 404);
        abort_unless(app(Modules::class)->enabled('marketing'), 404);
        abort_unless($request->user()->can($ability), 403);
    }

    /** Allow a capability to be granted either directly or through the broader manage permission. */
    private function guardAny(Request $request, array $abilities): void
    {
        abort_unless((bool) config('erp.features.marketing_analytics_automation', true), 404);
        abort_unless(app(Modules::class)->enabled('marketing'), 404);
        abort_unless($this->canAny($request, $abilities), 403);
    }

    private function canAny(Request $request, array $abilities): bool
    {
        foreach ($abilities as $ability) {
            if ($request->user()->can($ability)) {
                return true;
            }
        }

        return false;
    }

    private function organisation(Request $request): int
    {
        $id = (int) $request->user()->active_organization_id;
        abort_unless($id && $request->user()->canAccessOrganization($id), 403);

        return $id;
    }
}
