<?php

namespace App\Http\Controllers;

use App\Domain\Administration\Modules;
use App\Domain\Integrations\GoogleAnalyticsReportingService;
use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleAnalyticsConnection;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Throwable;

class DigitalAnalyticsController extends Controller
{
    private const PLATFORMS = [
        'website' => 'Website',
        'mobile_app' => 'Mobile app',
        'both' => 'Website and mobile app',
    ];

    private const FREQUENCIES = [
        'manual' => 'On demand only',
        'daily' => 'Daily (scheduled)',
        'hourly' => 'Hourly (scheduled)',
    ];

    /** Tabs assembled from the stored reports and the live provider answer; there is nothing to load. */
    private const DERIVED_TABS = ['comparison', 'realtime'];

    /** The longest span one request may cover, so a screen cannot ask for years of figures. */
    private const MAX_PERIOD_DAYS = 366;

    public function index(Request $request, GoogleAnalyticsReportingService $reporting)
    {
        $this->guard($request, 'marketing.analytics.view');
        $org = $this->organisation($request);

        $connections = GoogleAnalyticsConnection::query()
            ->where('organization_id', $org)
            ->orderBy('property_id')
            ->get();

        // P1-02: a product mapped to another organization is refused instead of being ignored, so a
        // hand-edited link cannot silently widen the screen to every property in this organization.
        $requestedId = $this->requestedConnection($request);
        if ($requestedId > 0 && ! $connections->contains(fn (GoogleAnalyticsConnection $connection) => (int) $connection->id === $requestedId)) {
            abort(403, 'That product is not mapped to a Google Analytics property in this organization.');
        }

        $platform = $this->platformFilter($request);
        $channel = $this->channelFilter($request);

        $activeConnections = $connections
            ->where('is_active', true)
            ->filter(fn (GoogleAnalyticsConnection $connection) => $this->matchesPlatform($connection, $platform))
            ->values();
        $selected = $activeConnections->first(fn (GoogleAnalyticsConnection $connection) => $connection->id === $requestedId);
        $scoped = $selected ? collect([$selected]) : $activeConnections;

        // The feature flag is the kill switch for the extended menus: with it off the screen keeps
        // working as the single exact-period overview.
        $coreEnabled = (bool) config('erp.features.marketing_analytics_core', true);
        $tabs = $coreEnabled
            ? GoogleAnalyticsReportingService::TABS
            : ['overview' => GoogleAnalyticsReportingService::TABS['overview']];

        $tab = $reporting->tab($request->query('tab') ?? $request->query('report'));
        if (! array_key_exists($tab, $tabs)) {
            $tab = 'overview';
        }

        [$from, $to, $periodNote] = $this->period($request);

        $settings = GoogleAnalyticsAppSettings::query()->find(1);
        $configured = $settings !== null && filled($settings->client_id) && filled($settings->client_secret);

        $board = in_array($tab, self::DERIVED_TABS, true)
            ? null
            : $reporting->board($org, $scoped, $tab, $from, $to, $channel);
        $comparison = $tab === 'comparison' ? $reporting->comparison($org, $scoped, $from, $to, $channel) : null;

        // Realtime describes one property at a time, so it is read for the property in scope instead
        // of being summed across products.
        $realtimeTarget = $selected ?? ($activeConnections->count() === 1 ? $activeConnections->first() : null);
        $realtime = null;
        if ($tab === 'realtime' && $realtimeTarget !== null && $configured
            && $this->canAny($request, ['marketing.analytics.realtime', 'marketing.analytics.manage'])) {
            $realtime = $reporting->realtime($settings, $realtimeTarget);
        }

        return view('marketing.analytics', [
            'connections' => $connections,
            'activeConnections' => $activeConnections,
            'selected' => $selected,
            'scoped' => $scoped,
            'tab' => $tab,
            'tabs' => $tabs,
            'board' => $board,
            'comparison' => $comparison,
            'realtime' => $realtime,
            'realtimeTarget' => $realtimeTarget,
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'periodNote' => $periodNote,
            'configured' => $configured,
            'platforms' => self::PLATFORMS,
            'frequencies' => self::FREQUENCIES,
            'platform' => $platform,
            'channel' => $channel,
            'channels' => GoogleAnalyticsReportingService::CHANNELS,
            'canManage' => $request->user()->can('marketing.analytics.manage'),
            'canMap' => $this->canAny($request, ['marketing.analytics.mapping', 'marketing.analytics.manage']),
            'canRealtime' => $this->canAny($request, ['marketing.analytics.realtime', 'marketing.analytics.manage']),
            'formatMetric' => $this->metricFormatter(),
        ]);
    }

    /**
     * Download the stored figures of the current menu as a CSV.
     *
     * The file holds exactly what the screen shows — the stored blocks, their period and their
     * capture time — so an export can never contain a figure the reader could not see. Realtime and
     * product comparison are assembled differently, so they are not exported here.
     */
    public function export(Request $request, GoogleAnalyticsReportingService $reporting)
    {
        $this->guard($request, 'marketing.analytics.view');
        $org = $this->organisation($request);

        $tab = $reporting->tab($request->query('tab') ?? $request->query('report'));
        if (in_array($tab, self::DERIVED_TABS, true)) {
            abort(422, $reporting->tabLabel($tab).' is assembled from the stored reports and the live provider answer, so there is nothing to export. Choose a dated report.');
        }

        [$from, $to] = $this->period($request);
        $platform = $this->platformFilter($request);
        $channel = $this->channelFilter($request);
        $requestedId = $this->requestedConnection($request);

        $connections = GoogleAnalyticsConnection::query()
            ->where('organization_id', $org)
            ->where('is_active', true)
            ->when($requestedId > 0, fn ($query) => $query->whereKey($requestedId))
            ->when($platform !== null, fn ($query) => $query->whereIn('platform', [$platform, 'both']))
            ->orderBy('property_id')
            ->get();

        $board = $reporting->board($org, $connections, $tab, $from, $to, $channel);

        Log::channel('integrations')->info('Google Analytics report exported.', [
            'organization_id' => $org,
            'report' => $tab,
            'period_start' => $from->toDateString(),
            'period_end' => $to->toDateString(),
            'channel' => $channel === '' ? null : $channel,
            'properties' => $connections->count(),
            'actor_id' => $request->user()->id,
        ]);

        $filename = 'ga4-'.$tab.'-'.$from->toDateString().'-to-'.$to->toDateString().'.csv';

        return response()->streamDownload(function () use ($board, $from, $to, $channel) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Report', $board['label']]);
            fputcsv($out, ['Period', $from->toDateString(), $to->toDateString()]);
            fputcsv($out, ['Channel', $channel === '' ? 'All channels' : $channel]);
            fputcsv($out, ['Status', $board['meta']['status']]);
            fputcsv($out, ['Captured', $board['meta']['captured_at']?->toDateTimeString() ?? 'nothing stored']);
            fputcsv($out, []);

            foreach ($board['blocks'] as $block) {
                fputcsv($out, array_merge(['Block', $block['dimension_label'] ?: 'Dimension value'], array_map(fn (array $metric) => $metric['label'], $block['metrics'])));

                if ($block['kind'] === 'totals' && $block['totals'] !== null) {
                    $line = [$block['title'], 'All rows in scope'];
                    foreach ($block['metrics'] as $metric) {
                        $line[] = $block['totals'][$metric['key']] ?? '';
                    }
                    fputcsv($out, $line);
                }

                foreach ($block['rows'] as $row) {
                    $line = [$block['title'], $row['key']];
                    foreach ($block['metrics'] as $metric) {
                        $line[] = $row['values'][$metric['key']] ?? '';
                    }
                    fputcsv($out, $line);
                }

                if ($block['rows'] === [] && $block['totals'] === null) {
                    fputcsv($out, [$block['title'], 'No rows were stored for this period', '']);
                }

                fputcsv($out, []);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }


    /**
     * Request and store the figures of one report menu for the properties in scope.
     *
     * Loading is explicit: the dashboard itself never calls Google, so reading a screen cannot spend
     * provider quota or overwrite a stored figure.
     */
    public function load(Request $request, GoogleAnalyticsReportingService $reporting)
    {
        $this->guard($request, 'marketing.analytics.manage');
        $org = $this->organisation($request);

        $data = $request->validate([
            'connection' => ['nullable', 'integer'],
            'product_id' => ['nullable', 'integer'],
            'tab' => ['nullable', 'string', 'max:40'],
            'report' => ['nullable', 'string', 'max:40'],
            'platform' => ['nullable', Rule::in(['website', 'mobile_app'])],
            'channel' => ['nullable', Rule::in(GoogleAnalyticsReportingService::CHANNELS)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $tab = $reporting->tab($data['tab'] ?? $data['report'] ?? null);
        if (in_array($tab, self::DERIVED_TABS, true)) {
            return back()->withErrors(['analytics' => $reporting->tabLabel($tab).' is assembled from the stored reports and the live provider answer, so there is nothing to load for it. Choose a dated report.']);
        }

        $settings = GoogleAnalyticsAppSettings::query()->find(1);
        if (! $settings || blank($settings->client_id) || blank($settings->client_secret)) {
            return back()->withErrors(['analytics' => 'The shared Google OAuth application is not configured in Integration & API Management, so no figures can be requested yet.']);
        }

        [$from, $to] = $this->period($request);
        $channel = (string) ($data['channel'] ?? '');
        $connectionId = (int) ($data['connection'] ?? $data['product_id'] ?? 0);

        $connections = GoogleAnalyticsConnection::query()
            ->where('organization_id', $org)
            ->where('is_active', true)
            ->when($connectionId > 0, fn ($query) => $query->whereKey($connectionId))
            ->when(filled($data['platform'] ?? null), fn ($query) => $query->whereIn('platform', [$data['platform'], 'both']))
            ->orderBy('property_id')
            ->get();

        if ($connections->isEmpty()) {
            return back()->withErrors(['analytics' => 'That GA4 property is either not part of this organization or disabled. Enable it in Integration & API Management → Connector settings before loading new figures.']);
        }

        $stored = 0;
        $skipped = [];
        $failed = [];
        $warnings = [];

        foreach ($connections as $connection) {
            if (blank($connection->refresh_token)) {
                $skipped[] = $connection->label();

                continue;
            }

            try {
                $result = $reporting->load($settings, $connection, $tab, $from, $to, $channel);
                $stored += $result['stored'];
                $failed = array_merge($failed, array_map(fn (string $failure) => $connection->label().': '.$failure, $result['failed']));
                $warnings = array_merge($warnings, $result['warnings']);
            } catch (Throwable $exception) {
                $failed[] = $connection->label().': '.($exception->getMessage() ?: 'the request failed.');
            }
        }

        Log::channel('integrations')->info('Google Analytics report menu requested.', [
            'organization_id' => $org,
            'report' => $tab,
            'period_start' => $from->toDateString(),
            'period_end' => $to->toDateString(),
            'channel' => $channel === '' ? null : $channel,
            'properties' => $connections->count(),
            'blocks_stored' => $stored,
            'failed' => count($failed),
            'actor_id' => $request->user()->id,
        ]);

        $message = $stored.' report block(s) stored for '.$from->toDateString().' to '.$to->toDateString().'.';
        if ($channel !== '') {
            $message .= ' Every figure was limited to the '.$channel.' channel; the channel breakdown itself still lists every channel so the mix can be compared.';
        }
        if ($skipped !== []) {
            $message .= ' '.implode(', ', $skipped).' still need a connected Google account.';
        }
        foreach ($failed as $failure) {
            $message .= ' '.$failure;
        }
        foreach (array_unique($warnings) as $warning) {
            $message .= ' '.$warning;
        }

        if ($stored === 0) {
            return back()->withErrors(['analytics' => $message]);
        }

        return back()->with($failed === [] && $warnings === [] ? 'success' : 'warning', $message);
    }

    /** Read the live realtime figure again instead of showing the cached answer. */
    public function realtime(Request $request, GoogleAnalyticsReportingService $reporting)
    {
        $this->guardAny($request, ['marketing.analytics.realtime', 'marketing.analytics.manage']);
        $org = $this->organisation($request);
        $data = $request->validate(['connection' => ['required', 'integer']]);

        $settings = GoogleAnalyticsAppSettings::query()->find(1);
        if (! $settings || blank($settings->client_id) || blank($settings->client_secret)) {
            return back()->withErrors(['analytics' => 'The shared Google OAuth application is not configured, so realtime activity cannot be read.']);
        }

        $connection = GoogleAnalyticsConnection::query()
            ->where('organization_id', $org)
            ->where('is_active', true)
            ->findOrFail((int) $data['connection']);

        if (blank($connection->refresh_token)) {
            return back()->withErrors(['analytics' => 'Connect the Google account for '.$connection->label().' before reading realtime activity.']);
        }

        $result = $reporting->realtime($settings, $connection, true);
        $status = (string) ($result['meta']['status'] ?? 'failed');

        if ($status === 'failed') {
            return back()->with('warning', implode(' ', (array) ($result['meta']['warnings'] ?? ['Realtime activity could not be read.'])));
        }

        return back()->with('success', 'Realtime activity refreshed for '.$connection->label().'.');
    }

    /**
     * Map a GA4 property to the product it reports on.
     *
     * These fields are labels for this system only: the Google connection stays read-only, so saving
     * a name never changes what is collected in the property.
     */
    public function updateMapping(Request $request, int $connection)
    {
        $this->guardAny($request, ['marketing.analytics.mapping', 'marketing.analytics.manage']);
        $org = $this->organisation($request);
        $model = GoogleAnalyticsConnection::query()
            ->where('organization_id', $org)
            ->findOrFail($connection);

        $data = $request->validate([
            'product_name' => ['nullable', 'string', 'max:120'],
            'display_name' => ['nullable', 'string', 'max:120'],
            'platform' => ['nullable', Rule::in(array_keys(self::PLATFORMS))],
            'business_owner' => ['nullable', 'string', 'max:120'],
            'technical_owner' => ['nullable', 'string', 'max:120'],
            'sync_frequency' => ['required', Rule::in(array_keys(self::FREQUENCIES))],
        ]);

        $model->forceFill($data)->save();

        Log::channel('integrations')->info('Google Analytics property mapping updated.', [
            'organization_id' => $org,
            'property_id' => (string) $model->property_id,
            'sync_frequency' => $data['sync_frequency'],
            'actor_id' => $request->user()->id,
        ]);

        return back()->with('success', $model->label().' saved. The product name, owners, and sync frequency are labels in this system only; the Google connection stays read-only.');
    }

    /**
     * Ask Google whether this property can answer the approved report definitions, and store the
     * answer.
     *
     * A property that cannot answer one field is kept: the reports built from the other fields still
     * work, and the operator sees which menu stays empty and why instead of meeting a failed load
     * later.
     */
    public function validateProperty(Request $request, int $connection, GoogleAnalyticsReportingService $reporting)
    {
        $this->guardAny($request, ['marketing.analytics.mapping', 'marketing.analytics.manage']);
        $org = $this->organisation($request);
        $model = GoogleAnalyticsConnection::query()
            ->where('organization_id', $org)
            ->findOrFail($connection);

        $settings = GoogleAnalyticsAppSettings::query()->find(1);
        if (! $settings || blank($settings->client_id) || blank($settings->client_secret)) {
            return back()->withErrors(['analytics' => 'The shared Google OAuth application is not configured, so '.$model->label().' cannot be validated yet.']);
        }

        if (blank($model->refresh_token)) {
            return back()->withErrors(['analytics' => 'Connect the Google account for '.$model->label().' before validating it.']);
        }

        try {
            $result = $reporting->validate($settings, $model);
        } catch (Throwable $exception) {
            Log::channel('integrations')->warning('Google Analytics property validation failed.', [
                'organization_id' => $org,
                'property_id' => (string) $model->property_id,
                'error' => $exception->getMessage(),
                'actor_id' => $request->user()->id,
            ]);

            return back()->withErrors(['analytics' => $exception->getMessage() ?: 'Google did not accept '.$model->label().'.']);
        }

        Log::channel('integrations')->info('Google Analytics property validated.', [
            'organization_id' => $org,
            'property_id' => (string) $model->property_id,
            'status' => $result['status'],
            'actor_id' => $request->user()->id,
        ]);

        return back()->with($result['status'] === 'warning' ? 'warning' : 'success', $result['message']);
    }

    private function guard(Request $request, string $ability): void
    {
        abort_unless(app(Modules::class)->enabled('marketing'), 404);
        abort_unless($request->user()->can($ability), 403);
    }

    /** Allow a capability to be granted either directly or through the broader manage permission. */
    private function guardAny(Request $request, array $abilities): void
    {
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

    /**
     * The product or property the request names.
     *
     * `product_id` is the documented alias for the mapped property (`connection`), so a link written
     * against the proposed interface opens the same screen.
     */
    private function requestedConnection(Request $request): int
    {
        $value = $request->query('connection') ?? $request->query('product_id');
        if (! is_numeric($value)) {
            return 0;
        }

        return max(0, (int) $value);
    }

    /** The platform filter, limited to the two stream types a property can be mapped to. */
    private function platformFilter(Request $request): ?string
    {
        $value = (string) $request->query('platform', '');

        return in_array($value, ['website', 'mobile_app'], true) ? $value : null;
    }

    /** The default channel group the figures are limited to, or an empty string for every channel. */
    private function channelFilter(Request $request): string
    {
        $value = (string) $request->query('channel', '');

        return in_array($value, GoogleAnalyticsReportingService::CHANNELS, true) ? $value : '';
    }

    /** A property mapped to both streams belongs to either platform filter. */
    private function matchesPlatform(GoogleAnalyticsConnection $connection, ?string $platform): bool
    {
        return $platform === null || in_array($connection->platform, [$platform, 'both'], true);
    }

    /**
     * The exact period the reports cover.
     *
     * Google Analytics counts a day in the property's own timezone and the newest day is still
     * incomplete, so the default window ends yesterday and covers the 28 complete days before it. A
     * hand-entered range is kept when it is a real, ordered, bounded range; otherwise the default is
     * used and the screen says so rather than quietly reporting a different period.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string|null}
     */
    private function period(Request $request): array
    {
        $yesterday = CarbonImmutable::now()->subDay()->startOfDay();
        $defaultFrom = $yesterday->subDays(27);

        $rawFrom = trim((string) $request->input('from', ''));
        $rawTo = trim((string) $request->input('to', ''));

        if ($rawFrom === '' && $rawTo === '') {
            return [$defaultFrom, $yesterday, null];
        }

        $from = $this->parseDate($rawFrom);
        $to = $this->parseDate($rawTo);

        if ($from === null || $to === null) {
            return [$defaultFrom, $yesterday, 'The dates you entered were not a complete pair of calendar days, so the last 28 complete days are shown instead.'];
        }

        if ($to->greaterThan($yesterday)) {
            $to = $yesterday;
        }

        if ($from->greaterThan($to)) {
            return [$defaultFrom, $yesterday, 'The start date came after the end date, so the last 28 complete days are shown instead.'];
        }

        if ($from->diffInDays($to) + 1 > self::MAX_PERIOD_DAYS) {
            return [$to->subDays(self::MAX_PERIOD_DAYS - 1), $to, 'One report may cover at most '.self::MAX_PERIOD_DAYS.' days, so the period was shortened to end on the date you chose.'];
        }

        return [$from, $to, null];
    }

    private function parseDate(string $value): ?CarbonImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('Y-m-d', $value);
        } catch (Throwable) {
            return null;
        }

        return $date?->startOfDay();
    }

    /** Format a stored figure the way that metric's own definition says it should be read. */
    private function metricFormatter(): callable
    {
        return function (?string $metric, int|float|string|null $value, bool $withUnit = true): string {
            if ($value === null || $value === '') {
                return '—';
            }

            $format = GoogleAnalyticsReportingService::METRICS[$metric ?? '']['format'] ?? 'int';

            return match ($format) {
                'percent' => number_format((float) $value, 2).($withUnit ? '%' : ''),
                'duration' => $this->duration((int) round((float) $value)),
                default => number_format((float) $value),
            };
        };
    }

    private function duration(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds.'s';
        }

        $minutes = intdiv($seconds, 60);
        if ($minutes < 60) {
            return $minutes.'m '.($seconds % 60).'s';
        }

        $hours = intdiv($minutes, 60);

        return $hours.'h '.($minutes % 60).'m';
    }
}
