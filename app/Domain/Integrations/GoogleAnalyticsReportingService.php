<?php

namespace App\Domain\Integrations;

use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleAnalyticsConnection;
use App\Models\GoogleAnalyticsDailyFact;
use App\Models\GoogleAnalyticsReportSnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Normalised GA4 reporting for the mapped properties of one organization.
 *
 * The service owns the report definitions (which dimensions and metrics may be combined), the
 * exact-period comparison, the stored snapshots and the freshness metadata the screens render. It
 * never invents a figure: an empty provider answer is stored as an empty answer and shown as
 * "no data for this range", and a failed refresh keeps the last good snapshot and marks it stale.
 */
class GoogleAnalyticsReportingService
{
    /** The report menus, in the order the specification lists them. */
    public const TABS = [
        'overview' => 'Overview',
        'acquisition' => 'Acquisition',
        'audience' => 'Audience',
        'engagement' => 'Engagement',
        'pages' => 'Pages & screens',
        'landing-pages' => 'Landing pages',
        'devices' => 'Devices',
        'geography' => 'Geography',
        'key-events' => 'Key events',
        'comparison' => 'Product comparison',
        'realtime' => 'Realtime',
    ];

    /** Accepted URL aliases, so a link written against another wording still lands on a menu. */
    public const ALIASES = [
        'channels' => 'acquisition',
        'sources' => 'acquisition',
        'demographics' => 'audience',
        'pages-screens' => 'pages',
        'screens' => 'pages',
        'landing_pages' => 'landing-pages',
        'key_events' => 'key-events',
        'products' => 'comparison',
    ];

    /**
     * The default channel groups a report can be limited to.
     *
     * The list is the documented GA4 default channel set, so the filter is the same set of names on
     * every property and a filter can be stored and compared across properties. The provider value is
     * the label itself.
     */
    public const CHANNELS = [
        'Direct',
        'Organic Search',
        'Paid Search',
        'Organic Social',
        'Paid Social',
        'Email',
        'Referral',
        'Display',
        'Video',
        'Shopping',
        'Cross-network',
        'Unassigned',
    ];

    /**
     * Metric presentation: label, format, and whether the provider counts distinct people.
     *
     * A "unique" metric cannot be added across properties: GA4 counts the same person once per
     * property, so a sum of two properties would count anyone who used both twice.
     */
    public const METRICS = [
        'activeUsers' => ['label' => 'Active users', 'format' => 'int', 'unique' => true],
        'newUsers' => ['label' => 'New users', 'format' => 'int', 'unique' => true],
        'sessions' => ['label' => 'Sessions', 'format' => 'int', 'unique' => false],
        'screenPageViews' => ['label' => 'Views', 'format' => 'int', 'unique' => false],
        'engagedSessions' => ['label' => 'Engaged sessions', 'format' => 'int', 'unique' => false],
        'keyEvents' => ['label' => 'Key events', 'format' => 'int', 'unique' => false],
        'eventCount' => ['label' => 'Events', 'format' => 'int', 'unique' => false],
        'engagementRate' => ['label' => 'Engagement rate', 'format' => 'percent', 'unique' => false],
        'userEngagementDuration' => ['label' => 'Engagement time', 'format' => 'duration', 'unique' => false],
        // Google reports total engagement time, not its average, so this figure is computed from the
        // stored totals (engagement time ÷ active users) and is never requested from the provider.
        'averageEngagementTime' => ['label' => 'Average engagement time', 'format' => 'duration', 'unique' => false, 'derived' => true],
    ];

    /**
     * The metrics the overview requests from the provider (task 1.03) plus engagement time, which the
     * average engagement time is computed from. Engagement rate is the provider's own ratio.
     */
    public const OVERVIEW_REQUEST_METRICS = [
        'activeUsers',
        'newUsers',
        'sessions',
        'screenPageViews',
        'engagedSessions',
        'keyEvents',
        'engagementRate',
        'userEngagementDuration',
    ];

    /** The overview figures as the screen shows them, including the derived average engagement time. */
    public const OVERVIEW_METRICS = [
        'activeUsers',
        'newUsers',
        'sessions',
        'screenPageViews',
        'engagedSessions',
        'keyEvents',
        'engagementRate',
        'userEngagementDuration',
        'averageEngagementTime',
    ];

    /** Every field the approved report definitions use, checked when a mapping is validated. */
    public const REPORT_DIMENSIONS = [
        'sessionDefaultChannelGroup',
        'sessionSourceMedium',
        'pagePath',
        'screenName',
        'landingPage',
        'deviceCategory',
        'operatingSystem',
        'platform',
        'country',
        'eventName',
    ];

    public const REPORT_METRICS = [
        'activeUsers',
        'newUsers',
        'sessions',
        'screenPageViews',
        'engagedSessions',
        'keyEvents',
        'eventCount',
        'engagementRate',
        'userEngagementDuration',
    ];

    /** A stored figure older than this is labelled stale rather than presented as current. */
    private const STALE_AFTER_MINUTES = 720;

    /** Realtime is live by nature, so it is cached for a few seconds only. */
    private const REALTIME_CACHE_SECONDS = 30;

    public function __construct(private Ga4ReportService $reports) {}

    /** Resolve a requested menu to a known tab, accepting the documented aliases. */
    public function tab(?string $requested): string
    {
        $key = trim((string) $requested);
        $key = self::ALIASES[$key] ?? $key;

        return array_key_exists($key, self::TABS) ? $key : 'overview';
    }

    /** The printed name of a menu, for a message that has to name it outside the screen. */
    public function tabLabel(string $tab): string
    {
        return self::TABS[$tab] ?? self::TABS['overview'];
    }

    /**
     * Whether a scheduled load is due for this property.
     *
     * "On demand only" is never due, so a property mapped that way is only read when someone asks
     * from the screen or runs the command for that one connection.
     */
    public function isDue(GoogleAnalyticsConnection $connection, ?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();
        $lastLoad = $connection->last_reported_at;

        return match ($connection->sync_frequency) {
            'hourly' => $lastLoad === null || $lastLoad->lessThanOrEqualTo($now->subMinutes(55)),
            'daily' => $lastLoad === null || $lastLoad->lessThanOrEqualTo($now->subHours(23)),
            default => false,
        };
    }

    /**
     * The provider queries one menu is built from.
     *
     * Each block mixes one dimension with a short metric list, because GA4 refuses a report that
     * combines a web-only dimension (pagePath, landingPage) with an app-only one (screenName). The
     * stream recorded on the mapping decides which blocks exist, and a block that cannot apply is
     * skipped with an explanation instead of quietly returning nothing.
     *
     * @return list<array<string, mixed>>
     */
    public function blocks(string $tab, ?string $platform): array
    {
        $platform = $platform ?: 'website';
        $web = $platform !== 'mobile_app';
        $app = $platform !== 'website';

        return match ($tab) {
            'overview' => [
                $this->totalsBlock(),
            ],
            'acquisition' => [
                $this->dimensionBlock('channels', 'Sessions by default channel group', 'sessionDefaultChannelGroup', 'Default channel group', ['sessions', 'engagedSessions', 'keyEvents'], 'sessions'),
                $this->dimensionBlock('sources', 'Sessions by source / medium', 'sessionSourceMedium', 'Source / medium', ['sessions', 'engagedSessions', 'keyEvents'], 'sessions'),
            ],
            // Task 1.05: country, device category, operating system and platform, each in its own
            // compatible report because GA4 refuses to combine unrelated demographic dimensions.
            'audience' => [
                $this->dimensionBlock('audience-country', 'Users by country', 'country', 'Country', ['activeUsers', 'sessions', 'engagedSessions'], 'activeUsers'),
                $this->dimensionBlock('audience-device', 'Users by device category', 'deviceCategory', 'Device category', ['activeUsers', 'sessions', 'engagedSessions'], 'activeUsers'),
                $this->dimensionBlock('audience-system', 'Users by operating system', 'operatingSystem', 'Operating system', ['activeUsers', 'sessions', 'engagedSessions'], 'activeUsers'),
                $this->dimensionBlock('audience-platform', 'Users by platform', 'platform', 'Platform', ['activeUsers', 'sessions', 'engagedSessions'], 'activeUsers'),
            ],
            'engagement' => [
                $this->dimensionBlock('engagement', 'Engagement by default channel group', 'sessionDefaultChannelGroup', 'Default channel group', ['engagedSessions', 'engagementRate', 'userEngagementDuration', 'eventCount'], 'engagedSessions'),
            ],
            'pages' => array_values(array_filter([
                $web ? $this->dimensionBlock('pages', 'Views by page path', 'pagePath', 'Page path', ['screenPageViews', 'activeUsers', 'engagedSessions', 'keyEvents'], 'screenPageViews') : null,
                $app ? $this->dimensionBlock('screens', 'Views by screen name', 'screenName', 'Screen', ['screenPageViews', 'activeUsers', 'engagedSessions', 'keyEvents'], 'screenPageViews') : null,
            ])),
            'landing-pages' => $web
                ? [$this->dimensionBlock('landing-pages', 'Landing pages', 'landingPage', 'Landing page', ['sessions', 'activeUsers', 'engagedSessions', 'keyEvents'], 'sessions')]
                : [],
            'devices' => [
                $this->dimensionBlock('devices', 'Users by device category', 'deviceCategory', 'Device category', ['activeUsers', 'sessions', 'engagedSessions'], 'activeUsers'),
            ],
            'geography' => [
                $this->dimensionBlock('geography', 'Users by country', 'country', 'Country', ['activeUsers', 'sessions', 'engagedSessions'], 'activeUsers'),
            ],
            'key-events' => [
                $this->dimensionBlock('key-events', 'Key events by event name', 'eventName', 'Event name', ['keyEvents', 'eventCount'], 'keyEvents'),
            ],
            default => [],
        };
    }

    /**
     * Why a menu has no query for this property, so an empty screen can explain itself instead of
     * showing a blank table. Returns null when the menu does have queries.
     */
    public function blockWarning(string $tab, ?string $platform): ?string
    {
        if ($tab === 'landing-pages' && ($platform ?: 'website') === 'mobile_app') {
            return 'Landing pages are a web-only dimension. This property is mapped as a mobile app stream, so the landing page report is not requested.';
        }

        return null;
    }

    /**
     * The exact-period totals block. It carries the approved overview metrics so the screen can
     * label and format each figure without repeating the metric list.
     *
     * @return array<string, mixed>
     */
    private function totalsBlock(): array
    {
        return [
            'key' => 'totals',
            'kind' => 'totals',
            'title' => 'Exact-period totals',
            'metrics' => array_map(fn (string $metric) => ['key' => $metric] + self::METRICS[$metric], self::OVERVIEW_METRICS),
        ];
    }

    /** @return array<string, mixed> */
    private function dimensionBlock(string $key, string $title, string $dimension, string $label, array $metrics, string $orderBy, int $limit = 15): array
    {
        return [
            'key' => $key,
            'kind' => 'dimension',
            'title' => $title,
            'dimension' => $dimension,
            'dimension_label' => $label,
            'metrics' => array_map(fn (string $metric) => ['key' => $metric] + self::METRICS[$metric], $metrics),
            'order_by' => $orderBy,
            'limit' => $limit,
        ];
    }

    /**
     * Request and store every block of one menu for one property and period.
     *
     * Failures are collected per block so one unavailable breakdown does not discard the others,
     * and the last stored answer stays in place. The caller reports the outcome to the operator.
     * An optional channel limits every query to one default channel group, and the answer is stored
     * under that filter so an unfiltered read of the same period stays intact.
     *
     * @return array{tab: string, stored: int, failed: list<string>, warnings: list<string>}
     */
    public function load(GoogleAnalyticsAppSettings $settings, GoogleAnalyticsConnection $connection, string $tab, CarbonImmutable $from, CarbonImmutable $to, string $channel = ''): array
    {
        $result = ['tab' => $tab, 'stored' => 0, 'failed' => [], 'warnings' => []];

        $warning = $this->blockWarning($tab, $connection->platform);
        if ($warning !== null) {
            $result['warnings'][] = $warning;

            return $result;
        }

        foreach ($this->blocks($tab, $connection->platform) as $block) {
            try {
                $payload = $block['kind'] === 'totals'
                    ? $this->totalsPayload($settings, $connection, $from, $to, $channel)
                    : $this->dimensionPayload($settings, $connection, $block, $from, $to, $channel);
                $this->store($connection, $tab, $block, $from, $to, $payload, $channel);
                $result['stored']++;
            } catch (Throwable $exception) {
                $result['failed'][] = $block['title'].': '.$this->message($exception);
                Log::channel('integrations')->warning('Google Analytics report block failed.', [
                    'organization_id' => (int) $connection->organization_id,
                    'property_id' => (string) $connection->property_id,
                    'report' => $tab,
                    'block' => $block['key'],
                    'channel' => $channel === '' ? null : $channel,
                    'error' => $this->message($exception),
                ]);
            }
        }

        $connection->forceFill([
            'last_reported_at' => now(),
            'last_error' => $result['failed'] === [] ? null : mb_substr(implode(' ', $result['failed']), 0, 255),
        ])->save();

        return $result;
    }

    /**
     * Read one report menu as a sync chunk: store the report snapshots and the daily facts (task 2.02).
     *
     * A chunk is one property, one menu and one window. The report snapshots are what the screens read;
     * the daily facts prove which days the module actually holds, so coverage and history can be shown
     * without adding daily rows into a period figure. Each block is stored independently, so a single
     * unavailable breakdown keeps the others, and the first provider failure is returned so the caller
     * can apply the retry policy instead of guessing from strings.
     *
     * @return array{tab: string, stored: int, facts: int, rows: int, failed: list<string>, warnings: list<string>, exception: ProviderRequestException|null}
     */
    public function syncRange(
        GoogleAnalyticsAppSettings $settings,
        GoogleAnalyticsConnection $connection,
        string $tab,
        CarbonImmutable $snapshotFrom,
        CarbonImmutable $snapshotTo,
        string $channel,
        CarbonImmutable $factsFrom,
        CarbonImmutable $factsTo
    ): array {
        $result = ['tab' => $tab, 'stored' => 0, 'facts' => 0, 'rows' => 0, 'failed' => [], 'warnings' => [], 'exception' => null];

        $warning = $this->blockWarning($tab, $connection->platform);
        if ($warning !== null) {
            $result['warnings'][] = $warning;

            return $result;
        }

        foreach ($this->blocks($tab, $connection->platform) as $block) {
            try {
                $payload = $block['kind'] === 'totals'
                    ? $this->totalsPayload($settings, $connection, $snapshotFrom, $snapshotTo, $channel)
                    : $this->dimensionPayload($settings, $connection, $block, $snapshotFrom, $snapshotTo, $channel);
            } catch (Throwable $exception) {
                $result['failed'][] = $block['title'].': '.$this->message($exception);
                if ($exception instanceof ProviderRequestException) {
                    $result['exception'] ??= $exception;
                }
                Log::channel('integrations')->warning('Google Analytics report block failed.', [
                    'organization_id' => (int) $connection->organization_id,
                    'property_id' => (string) $connection->property_id,
                    'report' => $tab,
                    'block' => $block['key'],
                    'channel' => $channel === '' ? null : $channel,
                    'error' => $this->message($exception),
                ]);

                continue;
            }

            $this->store($connection, $tab, $block, $snapshotFrom, $snapshotTo, $payload, $channel);
            $result['stored']++;
            $result['rows'] += count((array) ($payload['rows'] ?? []));

            try {
                $result['facts'] += $this->syncFacts($settings, $connection, $tab, $block, $factsFrom, $factsTo, $channel);
            } catch (Throwable $exception) {
                // The figures are already stored; a missing day list only costs history, not the report.
                $result['warnings'][] = 'The daily history for '.$block['title'].' could not be read: '.$this->message($exception);
            }
        }

        $connection->forceFill([
            'last_reported_at' => now(),
            'last_error' => $result['failed'] === [] ? null : mb_substr(implode(' ', $result['failed']), 0, 255),
        ])->save();

        return $result;
    }

    /**
     * Store one row per day for a block, replacing the same property, menu, block, value and day.
     *
     * These rows never feed a period figure: distinct counts cannot be added across days, so the
     * exact-period answer stays the provider's own aggregate. They exist for coverage and history, and
     * a replayed chunk replaces its own rows instead of adding more.
     *
     * @param  array<string, mixed>  $block
     */
    private function syncFacts(
        GoogleAnalyticsAppSettings $settings,
        GoogleAnalyticsConnection $connection,
        string $tab,
        array $block,
        CarbonImmutable $from,
        CarbonImmutable $to,
        string $channel
    ): int {
        $isTotals = ($block['kind'] ?? '') === 'totals';
        $blockKey = (string) $block['key'];
        $metricKeys = $isTotals
            ? self::OVERVIEW_METRICS
            : array_map(fn (array $metric) => (string) $metric['key'], (array) $block['metrics']);

        $dimensions = [['name' => 'date']];
        if (! $isTotals) {
            $dimensions[] = ['name' => (string) $block['dimension']];
        }

        $body = $this->reports->runReport($settings, $connection, $this->filtered([
            'dateRanges' => [['startDate' => $from->toDateString(), 'endDate' => $to->toDateString()]],
            'dimensions' => $dimensions,
            'metrics' => array_map(fn (string $metric) => ['name' => $metric], $metricKeys),
            'orderBys' => [['dimension' => ['dimensionName' => 'date']]],
            'limit' => $isTotals ? '400' : (string) max(1, min(100, (int) ($block['limit'] ?? 15) * 8)),
        ], $channel, $isTotals ? null : (string) $block['dimension']));

        $stored = 0;
        foreach ((array) ($body['rows'] ?? []) as $row) {
            $date = $this->formatDate((string) data_get($row, 'dimensionValues.0.value', ''));
            if ($date === '') {
                continue;
            }
            $value = $isTotals ? '' : trim((string) data_get($row, 'dimensionValues.1.value', ''));

            GoogleAnalyticsDailyFact::query()->updateOrCreate(
                [
                    'google_analytics_connection_id' => (int) $connection->id,
                    'report' => $tab,
                    'block' => $blockKey,
                    'dimension_hash' => sha1($blockKey.'|'.$value),
                    'fact_date' => $date,
                ],
                [
                    'organization_id' => (int) $connection->organization_id,
                    'dimension_value' => $value === '' ? null : mb_substr($value, 0, 200),
                    'metrics' => $this->parseMetricValues((array) ($row['metricValues'] ?? []), $metricKeys),
                    'fetched_at' => now(),
                ]
            );
            $stored++;
        }

        return $stored;
    }

    /**
     * Exact-period totals with the previous equal-length window and the daily trend (task 1.03).
     *
     * Google returns exact distinct counts per period, so the totals come from the provider's own
     * aggregate rather than from adding up daily rows.
     *
     * @return array<string, mixed>
     */
    private function totalsPayload(GoogleAnalyticsAppSettings $settings, GoogleAnalyticsConnection $connection, CarbonImmutable $from, CarbonImmutable $to, string $channel = ''): array
    {
        $metrics = array_map(fn (string $metric) => ['name' => $metric], self::OVERVIEW_REQUEST_METRICS);
        $request = $this->filtered([
            'dateRanges' => [['startDate' => $from->toDateString(), 'endDate' => $to->toDateString()]],
            'metrics' => $metrics,
            'metricAggregations' => ['TOTAL'],
            'limit' => '1',
        ], $channel);

        $body = $this->reports->runReport($settings, $connection, $request);

        [$previousFrom, $previousTo] = $this->previousRange($from, $to);
        $warnings = $this->quotaWarnings($body);

        $previousTotals = null;
        try {
            $previousTotals = $this->parseTotals($this->reports->runReport($settings, $connection, $this->filtered([
                'dateRanges' => [['startDate' => $previousFrom->toDateString(), 'endDate' => $previousTo->toDateString()]],
                'metrics' => $metrics,
                'metricAggregations' => ['TOTAL'],
                'limit' => '1',
            ], $channel)), self::OVERVIEW_REQUEST_METRICS);
            $previousTotals = $this->derive($previousTotals);
        } catch (Throwable $exception) {
            $warnings[] = 'The previous period could not be read, so no comparison is shown: '.$this->message($exception);
        }

        $trend = [];
        try {
            $trend = $this->trend($settings, $connection, $from, $to, $channel);
        } catch (Throwable $exception) {
            $warnings[] = 'The daily trend could not be read: '.$this->message($exception);
        }

        $totals = $this->derive($this->parseTotals($body, self::OVERVIEW_REQUEST_METRICS));

        return [
            'status' => $totals === [] ? 'empty' : 'complete',
            'dimensions' => null,
            'metrics' => array_map(fn (string $metric) => ['key' => $metric] + self::METRICS[$metric], self::OVERVIEW_METRICS),
            'rows' => [],
            'totals' => $totals === [] ? null : $totals,
            'previous_totals' => $previousTotals === [] ? null : $previousTotals,
            'trend' => $trend,
            'coverage' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'previous_coverage' => ['from' => $previousFrom->toDateString(), 'to' => $previousTo->toDateString()],
            'withheld' => false,
            'warnings' => $warnings,
        ];
    }

    /**
     * Limit a report request to one default channel group.
     *
     * The channel breakdown itself is left unfiltered so the report still shows every channel to
     * compare against; every other query on the screen is limited to the chosen channel.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function filtered(array $payload, string $channel, ?string $dimension = null): array
    {
        if ($channel === '' || $dimension === 'sessionDefaultChannelGroup') {
            return $payload;
        }

        $payload['dimensionFilters'] = [[
            'fieldName' => 'sessionDefaultChannelGroup',
            'stringFilter' => ['matchType' => 'EXACT', 'value' => $channel, 'caseSensitive' => false],
        ]];

        return $payload;
    }

    /**
     * Compute average engagement time from the stored totals.
     *
     * GA4 reports total engagement time only, so the average is engagement time divided by active
     * users. Without both figures the average is omitted instead of being shown as zero.
     *
     * @param  array<string, int|float>  $values
     * @return array<string, int|float>
     */
    private function derive(array $values): array
    {
        unset($values['averageEngagementTime']);

        $duration = $values['userEngagementDuration'] ?? null;
        $users = $values['activeUsers'] ?? null;
        if (! is_numeric($duration) || ! is_numeric($users) || (float) $users <= 0) {
            return $values;
        }

        $values['averageEngagementTime'] = (int) round((float) $duration / (float) $users);

        return $values;
    }

    /**
     * One dimension breakdown (tasks 1.04 to 1.06).
     *
     * Rows the provider withheld for privacy are marked instead of being merged into a total, and a
     * breakdown with no rows is stored as empty so the screen can say so rather than show zeros.
     *
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private function dimensionPayload(GoogleAnalyticsAppSettings $settings, GoogleAnalyticsConnection $connection, array $block, CarbonImmutable $from, CarbonImmutable $to, string $channel = ''): array
    {
        $metricKeys = array_column($block['metrics'], 'key');

        $body = $this->reports->runReport($settings, $connection, $this->filtered([
            'dateRanges' => [['startDate' => $from->toDateString(), 'endDate' => $to->toDateString()]],
            'dimensions' => [['name' => $block['dimension']]],
            'metrics' => array_map(fn (string $metric) => ['name' => $metric], $metricKeys),
            'metricAggregations' => ['TOTAL'],
            'orderBys' => [['metric' => ['metricName' => $block['order_by']], 'desc' => true]],
            'limit' => (string) $block['limit'],
        ], $channel, (string) $block['dimension']));

        $rows = [];
        $withheld = 0;
        foreach ((array) ($body['rows'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }
            $key = trim((string) data_get($row, 'dimensionValues.0.value', ''));
            if ($key === '' || str_starts_with($key, 'RESERVED_')) {
                continue;
            }
            // Google collapses thresholded values into "(other)"; the detail is unavailable by design.
            $isOther = $key === '(other)';
            $withheld += $isOther ? 1 : 0;
            $rows[] = [
                'key' => mb_substr($key, 0, 200),
                'values' => $this->parseMetricValues((array) ($row['metricValues'] ?? []), $metricKeys),
                'withheld' => $isOther,
            ];
        }

        $warnings = $this->quotaWarnings($body);
        if ($withheld > 0) {
            $warnings[] = 'Google withheld '.$withheld.' row(s) of this breakdown to protect user privacy (demographic thresholding), so the visible rows do not add up to the total.';
        }

        $totals = $this->parseTotals($body, $metricKeys);

        return [
            'status' => $rows === [] ? 'empty' : 'complete',
            'dimensions' => [['name' => $block['dimension'], 'label' => $block['dimension_label']]],
            'metrics' => $block['metrics'],
            'rows' => $rows,
            'totals' => $totals === [] ? null : $totals,
            'previous_totals' => null,
            'trend' => [],
            'coverage' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'withheld' => $withheld > 0,
            'warnings' => $warnings,
        ];
    }

    /** Daily active users and sessions for the trend chart. */
    private function trend(GoogleAnalyticsAppSettings $settings, GoogleAnalyticsConnection $connection, CarbonImmutable $from, CarbonImmutable $to, string $channel = ''): array
    {
        $body = $this->reports->runReport($settings, $connection, $this->filtered([
            'dateRanges' => [['startDate' => $from->toDateString(), 'endDate' => $to->toDateString()]],
            'dimensions' => [['name' => 'date']],
            'metrics' => [['name' => 'activeUsers'], ['name' => 'sessions']],
            'orderBys' => [['dimension' => ['dimensionName' => 'date']]],
            'limit' => '400',
        ], $channel));

        $points = [];
        foreach ((array) ($body['rows'] ?? []) as $row) {
            $date = $this->formatDate((string) data_get($row, 'dimensionValues.0.value', ''));
            if ($date === '') {
                continue;
            }
            $points[] = [
                'date' => $date,
                'active_users' => (int) round((float) data_get($row, 'metricValues.0.value', 0)),
                'sessions' => (int) round((float) data_get($row, 'metricValues.1.value', 0)),
            ];
        }

        return $points;
    }

    /**
     * Store one normalised block, replacing the same property, menu, block, filter and period.
     *
     * The lookup compares the two date columns as dates rather than as datetimes: a DATE column reads
     * back in the driver's own format, and a replay must find its own row on every driver rather than
     * insert a duplicate the unique grain would reject.
     */
    private function store(GoogleAnalyticsConnection $connection, string $tab, array $block, CarbonImmutable $from, CarbonImmutable $to, array $payload, string $channel = ''): void
    {
        $snapshot = GoogleAnalyticsReportSnapshot::query()
            ->where('google_analytics_connection_id', (int) $connection->id)
            ->where('report', $tab)
            ->where('block', (string) $block['key'])
            ->where('filter_key', $channel)
            ->whereDate('period_start', $from->toDateString())
            ->whereDate('period_end', $to->toDateString())
            ->first()
            ?? new GoogleAnalyticsReportSnapshot([
                'google_analytics_connection_id' => (int) $connection->id,
                'report' => $tab,
                'block' => (string) $block['key'],
                'filter_key' => $channel,
                'period_start' => $from->toDateString(),
                'period_end' => $to->toDateString(),
            ]);

        $snapshot->fill([
            'organization_id' => (int) $connection->organization_id,
            'status' => (string) $payload['status'],
            'captured_at' => now(),
            'dimensions' => $payload['dimensions'] ?? null,
            'metrics' => $payload['metrics'] ?? null,
            'rows' => $payload['rows'] ?? null,
            'totals' => $payload['totals'] ?? null,
            'previous_totals' => $payload['previous_totals'] ?? null,
            'trend' => $payload['trend'] ?? null,
            'warnings' => $payload['warnings'] ?? null,
        ])->save();
    }

    /**
     * Read the provider's TOTAL aggregate as metric key => value, or an empty array when the period
     * genuinely has no data. Percent metrics are converted from the 0..1 ratio Google returns.
     *
     * @param  array<string, mixed>  $body
     * @param  list<string>  $metricKeys
     * @return array<string, int|float>
     */
    private function parseTotals(array $body, array $metricKeys): array
    {
        $row = null;
        foreach ((array) ($body['totals'] ?? []) as $candidate) {
            if (is_array($candidate) && is_array($candidate['metricValues'] ?? null)) {
                $row = $candidate;
                break;
            }
        }

        if ($row === null) {
            // Without a TOTAL aggregate the totals row is flagged RESERVED_TOTAL in the rows array.
            foreach ((array) ($body['rows'] ?? []) as $candidate) {
                if (is_array($candidate) && str_starts_with((string) data_get($candidate, 'dimensionValues.0.value', ''), 'RESERVED_')) {
                    $row = $candidate;
                    break;
                }
            }
        }

        if ($row === null) {
            return [];
        }

        return $this->parseMetricValues((array) ($row['metricValues'] ?? []), $metricKeys);
    }

    /**
     * @param  array<int, mixed>  $metricValues
     * @param  list<string>  $metricKeys
     * @return array<string, int|float>
     */
    private function parseMetricValues(array $metricValues, array $metricKeys): array
    {
        $values = [];
        foreach ($metricKeys as $index => $metric) {
            $raw = data_get($metricValues, $index.'.value');
            if ($raw === null || $raw === '') {
                continue;
            }
            $format = self::METRICS[$metric]['format'] ?? 'int';
            $number = (float) $raw;
            $values[$metric] = $format === 'percent'
                ? round($number * 100, 2)
                : (int) round($number);
        }

        return $values;
    }

    /**
     * The window of the same length immediately before the requested one, so a comparison covers an
     * equal number of days instead of the previous calendar month.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function previousRange(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $days = (int) $from->diffInDays($to) + 1;
        $previousTo = $from->subDay();

        return [$previousTo->subDays($days - 1), $previousTo];
    }

    /**
     * Warn when the property is close to or over its provider quota, because a silent partial answer
     * would otherwise look like a real drop in traffic.
     *
     * @param  array<string, mixed>  $body
     * @return list<string>
     */
    private function quotaWarnings(array $body): array
    {
        $warnings = [];

        foreach ((array) ($body['propertyQuota'] ?? []) as $name => $quota) {
            if (! is_array($quota)) {
                continue;
            }
            $remaining = $quota['remaining'] ?? null;
            $consumed = (float) ($quota['consumed'] ?? 0);
            if ($remaining === null || ! is_numeric($remaining)) {
                continue;
            }
            $remaining = (float) $remaining;
            if ($remaining > 0 && ($consumed <= 0 || $remaining / ($remaining + $consumed) > 0.1)) {
                continue;
            }
            $warnings[] = 'The property is close to its Google Analytics quota ('.$this->quotaLabel($name).'), so this refresh may be incomplete.';
        }

        return $warnings;
    }

    private function quotaLabel(string $name): string
    {
        return match ($name) {
            'tokensPerDay' => 'daily tokens',
            'tokensPerHour' => 'hourly tokens',
            'concurrentRequests' => 'concurrent requests',
            'tokensPerProjectPerHour' => 'hourly project tokens',
            default => 'request tokens',
        };
    }

    /** GA4 returns dates as YYYYMMDD; the screens and the trend need YYYY-MM-DD. */
    private function formatDate(string $value): string
    {
        if (preg_match('/^\d{8}$/', $value) === 1) {
            return substr($value, 0, 4).'-'.substr($value, 4, 2).'-'.substr($value, 6, 2);
        }

        return $value;
    }

    private function message(Throwable $exception): string
    {
        $message = trim($exception->getMessage());

        return $message === '' ? $exception::class : $message;
    }

    /**
     * The realtime block (task 1.07): activity in the last 30 minutes.
     *
     * Realtime answers only its own small field set, so it is queried separately from the dated
     * reports and never stored: a figure without a period has nothing to keep. It is cached for a few
     * seconds so a page refresh does not spend one provider request per click.
     *
     * @return array{rows: list<array<string, mixed>>, totals: array<string, int|float>|null, meta: array<string, mixed>}
     */
    public function realtime(GoogleAnalyticsAppSettings $settings, GoogleAnalyticsConnection $connection, bool $refresh = false): array
    {
        $cacheKey = 'ga4:realtime:'.(int) $connection->id;

        if ($refresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, self::REALTIME_CACHE_SECONDS, function () use ($settings, $connection) {
            $metricKeys = ['activeUsers', 'screenPageViews', 'keyEvents'];
            $meta = [
                'status' => 'complete',
                'source' => 'provider',
                'captured_at' => now(),
                'coverage' => 'Last 30 minutes',
                'property' => ['id' => (string) $connection->property_id, 'label' => $connection->label()],
                'warnings' => [],
            ];

            try {
                $body = $this->reports->runRealtimeReport($settings, $connection, [
                    'metrics' => array_map(fn (string $metric) => ['name' => $metric], $metricKeys),
                    'dimensions' => [['name' => 'unifiedScreenName']],
                    'metricAggregations' => ['TOTAL'],
                    'orderBys' => [['metric' => ['metricName' => 'activeUsers'], 'desc' => true]],
                    'limit' => '10',
                ]);
            } catch (Throwable $exception) {
                $meta['status'] = 'failed';
                $meta['captured_at'] = null;
                $meta['warnings'][] = 'Realtime activity could not be read: '.$this->message($exception);

                return ['rows' => [], 'totals' => null, 'meta' => $meta];
            }

            $rows = [];
            foreach ((array) ($body['rows'] ?? []) as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $key = trim((string) data_get($row, 'dimensionValues.0.value', ''));
                if ($key === '' || str_starts_with($key, 'RESERVED_')) {
                    continue;
                }
                $rows[] = [
                    'key' => mb_substr($key, 0, 200),
                    'values' => $this->parseMetricValues((array) ($row['metricValues'] ?? []), $metricKeys),
                ];
            }

            $totals = $this->parseTotals($body, $metricKeys);
            $meta['warnings'] = $this->quotaWarnings($body);
            $meta['status'] = $rows === [] ? 'empty' : $meta['status'];

            return ['rows' => $rows, 'totals' => $totals === [] ? null : $totals, 'meta' => $meta];
        });
    }

    /**
     * Validate a property mapping against Google (task 1.02) and record what the provider answered.
     *
     * The numeric property ID is checked before any request so an obvious mistake is reported without
     * spending a provider call, and a property that cannot answer one of the approved fields is stored
     * as a warning: the reports that use the other fields still work, and the operator can see which
     * ones stay empty and why.
     *
     * @return array<string, mixed>
     */
    public function validate(GoogleAnalyticsAppSettings $settings, GoogleAnalyticsConnection $connection): array
    {
        if (preg_match('/^\d{1,20}$/', trim((string) $connection->property_id)) !== 1) {
            throw $this->reject($connection, 'The GA4 property ID must be the numeric property ID from Google Analytics (Admin → Property settings), not the measurement ID or the property name.');
        }

        if (blank($connection->refresh_token)) {
            throw $this->reject($connection, 'Connect the Google account for this property before validating it.');
        }

        try {
            $compatibility = $this->reports->checkCompatibility($settings, $connection, self::REPORT_DIMENSIONS, self::REPORT_METRICS);
            $metadata = $this->reports->metadata($settings, $connection);
        } catch (Throwable $exception) {
            $this->recordValidation($connection, 'invalid', 'Google rejected this property: '.$this->message($exception));

            throw $exception;
        }

        $unusable = array_values(array_unique(array_merge($compatibility['dimensions'], $compatibility['metrics'])));
        $status = $unusable === [] ? 'verified' : 'warning';
        $message = $unusable === []
            ? 'Google accepted every field the reports use.'
            : 'Google cannot answer these fields for this property, so the reports that use them stay empty: '.implode(', ', $unusable).'.';

        $connection->forceFill([
            'timezone' => $metadata['timezone'] ?: ($connection->timezone ?: 'UTC'),
            'currency' => $metadata['currency'] ?: ($connection->currency ?: 'USD'),
            'validation_status' => $status,
            'validated_at' => now(),
            'validation_message' => mb_substr($message, 0, 255),
        ])->save();

        return [
            'status' => $status,
            'message' => $message,
            'incompatible' => $unusable,
            'timezone' => (string) $connection->timezone,
            'currency' => (string) $connection->currency,
        ];
    }

    /** Record a mapping Google will not accept, and return the error the caller reports. */
    private function reject(GoogleAnalyticsConnection $connection, string $message): RuntimeException
    {
        $this->recordValidation($connection, 'invalid', $message);

        return new RuntimeException($message);
    }

    private function recordValidation(GoogleAnalyticsConnection $connection, string $status, string $message): void
    {
        $connection->forceFill([
            'validation_status' => $status,
            'validated_at' => now(),
            'validation_message' => mb_substr($message, 0, 255),
        ])->save();
    }

    /**
     * Assemble the figures one menu renders.
     *
     * Everything here is read from stored snapshots, so rendering a screen never calls Google and a
     * visitor cannot trigger a provider request by reloading. The meta block states how current the
     * figures are, and a property with nothing stored for the period is named instead of blanked.
     *
     * @param  Collection<int, GoogleAnalyticsConnection>  $connections  the properties in scope
     * @return array<string, mixed>
     */
    public function board(int $organizationId, Collection $connections, string $tab, CarbonImmutable $from, CarbonImmutable $to, string $channel = ''): array
    {
        $snapshots = $this->snapshotsFor($organizationId, $connections, $tab, $from, $to, $channel);

        $definitions = [];
        $blockKeys = [];
        foreach ($connections as $connection) {
            $keys = array_column($this->blocks($tab, $connection->platform), 'key');
            $blockKeys[(int) $connection->id] = $keys;
            foreach ($this->blocks($tab, $connection->platform) as $block) {
                $definitions[$block['key']] ??= $block;
            }
        }

        $blocks = [];
        $warnings = [];
        $capturedAt = null;
        $loaded = 0;

        foreach ($definitions as $key => $definition) {
            $carriers = [];
            $missing = [];
            foreach ($connections as $connection) {
                if (! in_array($key, $blockKeys[(int) $connection->id] ?? [], true)) {
                    continue;
                }
                $snapshot = $snapshots->get((int) $connection->id.'|'.$key);
                if ($snapshot === null) {
                    $missing[] = $connection->label();

                    continue;
                }
                $carriers[] = ['connection' => $connection, 'snapshot' => $snapshot];
            }

            $block = $this->presentBlock($definition, $carriers, $missing);
            $blocks[] = $block;
            $loaded += $carriers === [] ? 0 : 1;

            foreach ($block['warnings'] as $warning) {
                $warnings[$warning] = $warning;
            }
            if ($block['captured_at'] !== null && ($capturedAt === null || $block['captured_at']->greaterThan($capturedAt))) {
                $capturedAt = $block['captured_at'];
            }
        }

        $stale = $capturedAt !== null && $capturedAt->lessThan(now()->subMinutes(self::STALE_AFTER_MINUTES));
        $incomplete = collect($blocks)->contains(fn (array $block) => in_array($block['status'], ['partial', 'missing'], true));

        $status = match (true) {
            $connections->isEmpty() => 'unconfigured',
            $loaded === 0 => 'empty',
            $stale => 'stale',
            $incomplete => 'partial',
            default => 'complete',
        };

        return [
            'tab' => $tab,
            'label' => self::TABS[$tab],
            'channel' => $channel === '' ? null : $channel,
            'coverage' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'blocks' => $blocks,
            'properties' => $connections->map(fn (GoogleAnalyticsConnection $connection) => [
                'id' => (int) $connection->id,
                'label' => $connection->label(),
                'property_id' => (string) $connection->property_id,
                'platform' => $connection->platform,
                'validation_status' => (string) ($connection->validation_status ?: 'unverified'),
                'validation_message' => $connection->validation_message,
                'timezone' => (string) ($connection->timezone ?: 'UTC'),
                'currency' => (string) ($connection->currency ?: 'USD'),
            ])->values()->all(),
            'warnings' => array_values($warnings),
            'meta' => [
                'status' => $status,
                'source' => 'stored',
                'captured_at' => $capturedAt,
                'age_minutes' => $capturedAt === null ? null : (int) $capturedAt->diffInMinutes(now()),
                'properties_in_scope' => $connections->count(),
                'blocks_loaded' => $loaded,
            ],
        ];
    }

    /**
     * Stored blocks for one menu and period, keyed by "<connection id>|<block>".
     *
     * @param  Collection<int, GoogleAnalyticsConnection>  $connections
     * @return Collection<string, GoogleAnalyticsReportSnapshot>
     */
    private function snapshotsFor(int $organizationId, Collection $connections, string $tab, CarbonImmutable $from, CarbonImmutable $to, string $channel = ''): Collection
    {
        $ids = $connections->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
        if ($ids === []) {
            return collect();
        }

        return GoogleAnalyticsReportSnapshot::query()
            ->where('organization_id', $organizationId)
            ->whereIn('google_analytics_connection_id', $ids)
            ->where('report', $tab)
            ->where('filter_key', $channel)
            ->whereDate('period_start', $from->toDateString())
            ->whereDate('period_end', $to->toDateString())
            ->get()
            ->keyBy(fn (GoogleAnalyticsReportSnapshot $snapshot) => (int) $snapshot->google_analytics_connection_id.'|'.(string) $snapshot->block);
    }

    /**
     * Combine the stored block of one key across the properties in scope.
     *
     * Counts are added up, a rate is not: two engagement rates cannot be summed, so a rate that would
     * have to be combined is left blank with an explanation rather than averaged into a number that
     * describes no property. Rows withheld by Google stay marked as withheld.
     *
     * @param  array<string, mixed>  $definition
     * @param  list<array{connection: GoogleAnalyticsConnection, snapshot: GoogleAnalyticsReportSnapshot}>  $carriers
     * @param  list<string>  $missing
     * @return array<string, mixed>
     */
    private function presentBlock(array $definition, array $carriers, array $missing): array
    {
        $metrics = $definition['metrics'] ?? [];
        $metricKeys = array_column($metrics, 'key');
        $combine = count($carriers) > 1;

        $merged = $this->mergeCarriers($carriers, $combine);
        $rows = $merged['rows'];
        $totals = $merged['totals'];
        $previousTotals = $merged['previous_totals'];
        $warnings = $merged['warnings'];
        $suppressed = $merged['suppressed'];

        foreach ($suppressed as $metric => $unused) {
            $warnings[] = (self::METRICS[$metric]['label'] ?? $metric).' cannot be combined across products (a combined rate describes neither), so it is left blank here. Open one product to read it.';
        }

        $unique = [];
        foreach ($metricKeys as $metric) {
            if (self::METRICS[$metric]['unique'] ?? false) {
                $unique[] = self::METRICS[$metric]['label'];
            }
        }
        if ($combine && $unique !== []) {
            $warnings[] = implode(' and ', $unique).' are counted by Google once per property, so the combined figure counts someone who used two products twice. The product comparison tab keeps each property separate.';
        }

        if ($missing !== []) {
            $warnings[] = 'No figures are stored for '.implode(', ', $missing).' in this period yet. Reload the figures to include them.';
        }

        $orderBy = (string) ($definition['order_by'] ?? ($metricKeys[0] ?? ''));
        $ordered = array_values($rows);
        if ($orderBy !== '') {
            usort($ordered, fn (array $a, array $b) => ((float) ($b['values'][$orderBy] ?? 0)) <=> ((float) ($a['values'][$orderBy] ?? 0)));
        }

        $hasFigures = $ordered !== [] || $totals !== [];
        $capturedAt = $merged['captured_at'];
        $status = match (true) {
            $carriers === [] => 'missing',
            ! $hasFigures => 'empty',
            $capturedAt !== null && $capturedAt->lessThan(now()->subMinutes(self::STALE_AFTER_MINUTES)) => 'stale',
            $missing !== [] => 'partial',
            default => 'complete',
        };

        return [
            'key' => (string) $definition['key'],
            'kind' => (string) $definition['kind'],
            'title' => (string) $definition['title'],
            'dimension_label' => $definition['dimension_label'] ?? null,
            'metrics' => $metrics,
            'rows' => $ordered,
            'totals' => $totals === [] ? null : $totals,
            'previous_totals' => $previousTotals === [] ? null : $previousTotals,
            'changes' => $this->changes($totals, $previousTotals),
            'trend' => $merged['trend'],
            'coverage' => $carriers === [] ? null : [
                'from' => $carriers[0]['snapshot']->period_start?->toDateString(),
                'to' => $carriers[0]['snapshot']->period_end?->toDateString(),
            ],
            'status' => $status,
            'captured_at' => $capturedAt,
            'properties' => count($carriers),
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    /**
     * Add up the stored rows, totals and trend of several properties, keyed by row.
     *
     * @param  list<array{connection: GoogleAnalyticsConnection, snapshot: GoogleAnalyticsReportSnapshot}>  $carriers
     * @return array<string, mixed>
     */
    private function mergeCarriers(array $carriers, bool $combine): array
    {
        $rows = [];
        $totals = [];
        $previousTotals = [];
        $trend = [];
        $warnings = [];
        $suppressed = [];
        $capturedAt = null;

        foreach ($carriers as $carrier) {
            $snapshot = $carrier['snapshot'];
            $property = $carrier['connection']->label();

            if ($snapshot->captured_at !== null && ($capturedAt === null || $snapshot->captured_at->greaterThan($capturedAt))) {
                $capturedAt = $snapshot->captured_at;
            }

            foreach ((array) ($snapshot->warnings ?? []) as $warning) {
                $warnings[] = $combine ? $property.': '.(string) $warning : (string) $warning;
            }

            foreach ((array) ($snapshot->rows ?? []) as $row) {
                $key = (string) ($row['key'] ?? '');
                if ($key === '') {
                    continue;
                }
                $rows[$key] ??= ['key' => $key, 'values' => [], 'withheld' => false];
                $this->accumulate($rows[$key]['values'], (array) ($row['values'] ?? []), $suppressed);
                $rows[$key]['withheld'] = $rows[$key]['withheld'] || (bool) ($row['withheld'] ?? false);
            }

            $this->accumulate($totals, (array) ($snapshot->totals ?? []), $suppressed);
            $this->accumulate($previousTotals, (array) ($snapshot->previous_totals ?? []), $suppressed);

            foreach ((array) ($snapshot->trend ?? []) as $point) {
                $date = (string) ($point['date'] ?? '');
                if ($date === '') {
                    continue;
                }
                $trend[$date] ??= ['date' => $date, 'active_users' => 0, 'sessions' => 0];
                $trend[$date]['active_users'] += (int) ($point['active_users'] ?? 0);
                $trend[$date]['sessions'] += (int) ($point['sessions'] ?? 0);
            }
        }

        ksort($trend);

        // The average engagement time is a ratio of the combined figures, so it is computed after
        // adding the properties up rather than by adding the stored averages together.
        $totals = $this->derive($totals);
        $previousTotals = $this->derive($previousTotals);

        return [
            'rows' => $rows,
            'totals' => $totals,
            'previous_totals' => $previousTotals,
            'trend' => array_values($trend),
            'warnings' => $warnings,
            'suppressed' => $suppressed,
            'captured_at' => $capturedAt,
        ];
    }

    /**
     * Add one stored value set into an aggregate, refusing to add two percentages.
     *
     * @param  array<string, int|float|null>  $target
     * @param  array<string, mixed>  $values
     * @param  array<string, bool>  $suppressed
     */
    private function accumulate(array &$target, array $values, array &$suppressed): void
    {
        foreach ($values as $metric => $value) {
            if (! is_numeric($value)) {
                continue;
            }

            // A derived ratio is recomputed from the combined inputs, never added as a figure.
            if ((bool) (self::METRICS[$metric]['derived'] ?? false)) {
                continue;
            }

            if ((self::METRICS[$metric]['format'] ?? 'int') === 'percent') {
                if (array_key_exists($metric, $target)) {
                    $target[$metric] = null;
                    $suppressed[(string) $metric] = true;

                    continue;
                }
                $target[$metric] = round((float) $value, 2);

                continue;
            }

            $target[$metric] = (int) ($target[$metric] ?? 0) + (int) round((float) $value);
        }
    }

    /**
     * Product comparison (task 1.08): one line per property for the chosen period.
     *
     * Properties are never added together here. A property is the unit the operator compares, and a
     * combined row would hide which product lost traffic. A property with nothing stored for the
     * chosen period shows its most recent stored period instead, clearly labelled as such.
     *
     * @param  Collection<int, GoogleAnalyticsConnection>  $connections
     * @return array<string, mixed>
     */
    public function comparison(int $organizationId, Collection $connections, CarbonImmutable $from, CarbonImmutable $to, string $channel = ''): array
    {
        $ids = $connections->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

        $snapshots = $ids === [] ? collect() : GoogleAnalyticsReportSnapshot::query()
            ->where('organization_id', $organizationId)
            ->whereIn('google_analytics_connection_id', $ids)
            ->where('report', 'overview')
            ->where('block', 'totals')
            ->where('filter_key', $channel)
            ->orderByDesc('period_end')
            ->orderByDesc('captured_at')
            ->get()
            ->unique('google_analytics_connection_id')
            ->keyBy('google_analytics_connection_id');

        $rows = [];
        $warnings = [];

        foreach ($connections as $connection) {
            $snapshot = $snapshots->get($connection->id);
            $periodStart = $snapshot?->period_start?->toDateString();
            $periodEnd = $snapshot?->period_end?->toDateString();
            $inPeriod = $periodStart === $from->toDateString() && $periodEnd === $to->toDateString();

            $status = match (true) {
                $snapshot === null => 'missing',
                ! $inPeriod => 'other-period',
                (string) $snapshot->status === 'empty' => 'empty',
                $snapshot->captured_at !== null && $snapshot->captured_at->lessThan(now()->subMinutes(self::STALE_AFTER_MINUTES)) => 'stale',
                default => 'complete',
            };

            if ($status === 'other-period') {
                $warnings[] = $connection->label().' has nothing stored for the chosen period, so its latest stored period ('.$periodStart.' to '.$periodEnd.') is shown.';
            }

            $totals = is_array($snapshot?->totals) ? $snapshot->totals : [];
            $previousTotals = is_array($snapshot?->previous_totals) ? $snapshot->previous_totals : [];

            $rows[] = [
                'id' => (int) $connection->id,
                'label' => $connection->label(),
                'property_id' => (string) $connection->property_id,
                'platform' => $connection->platform,
                'validation_status' => (string) ($connection->validation_status ?: 'unverified'),
                'validation_message' => $connection->validation_message,
                'currency' => (string) ($connection->currency ?: 'USD'),
                'timezone' => (string) ($connection->timezone ?: 'UTC'),
                'totals' => $totals === [] ? null : $totals,
                'previous_totals' => $previousTotals === [] ? null : $previousTotals,
                'changes' => $this->changes($totals, $previousTotals),
                'coverage' => $periodStart === null ? null : ['from' => $periodStart, 'to' => $periodEnd],
                'captured_at' => $snapshot?->captured_at,
                'status' => $status,
            ];
        }

        usort($rows, fn (array $a, array $b) => ((int) ($b['totals']['sessions'] ?? -1)) <=> ((int) ($a['totals']['sessions'] ?? -1)));

        return [
            'rows' => $rows,
            'metrics' => array_map(fn (string $metric) => ['key' => $metric] + self::METRICS[$metric], self::OVERVIEW_METRICS),
            'coverage' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'warnings' => array_values(array_unique($warnings)),
            'meta' => ['status' => $rows === [] ? 'unconfigured' : 'complete', 'source' => 'stored'],
        ];
    }

    /**
     * Percentage change per metric against the previous period, or null when there is no baseline.
     *
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $previous
     * @return array<string, float|null>
     */
    private function changes(array $current, array $previous): array
    {
        $changes = [];
        foreach ($current as $metric => $value) {
            $changes[(string) $metric] = $this->change($value, $previous[$metric] ?? null);
        }

        return $changes;
    }

    private function change(mixed $current, mixed $previous): ?float
    {
        if (! is_numeric($current) || ! is_numeric($previous)) {
            return null;
        }

        $previousValue = (float) $previous;
        if ($previousValue == 0.0) {
            return null;
        }

        return round(((float) $current - $previousValue) / $previousValue * 100, 1);
    }
}
