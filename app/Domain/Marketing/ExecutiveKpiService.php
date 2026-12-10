<?php

namespace App\Domain\Marketing;

use App\Models\AdAccount;
use App\Models\AdDailyFact;
use App\Models\AttributionResult;
use App\Models\GoogleAnalyticsConnection;
use App\Models\GoogleAnalyticsDailyFact;
use App\Models\KpiTarget;
use App\Models\Lead;
use App\Models\MarketingTouch;
use App\Models\Opportunity;
use App\Models\RevenueFact;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The executive view of one organization, read from stored facts.
 *
 * Every figure here is derived from data the rest of the ERP already stores and has reconciled: GA4
 * daily totals, advertising campaign rows, CRM leads, sales opportunities and Finance revenue facts.
 * Nothing is estimated, nothing is added across grains and no provider is contacted while the board
 * loads, so the page still works when every connector is down.
 *
 * Platform conversions are kept beside CRM wins and never added to them: an advertising platform
 * counts an event on its own attribution window, while a won deal is a decision Sales closed. Money
 * keeps its native currency; a consolidated figure appears only when every amount in scope could be
 * converted with a rate Finance approved, and a missing rate reads as unavailable instead of zero.
 */
class ExecutiveKpiService
{
    private const MAX_RANGE_DAYS = 366;

    /**
     * The metrics the board, targets, alerts and the AI snapshot share.
     *
     * The id is stable because a target, an alert rule and a generated claim all name it. "source" is
     * the report the figure came from, so every tile can link to the screen that owns the number.
     */
    public const METRICS = [
        'sessions' => [
            'label' => 'Sessions', 'group' => 'Acquisition', 'unit' => 'count', 'direction' => 'up',
            'source' => 'marketing.analytics.index', 'source_label' => 'Website & App Analytics',
            'note' => 'Aggregate of the stored GA4 daily session totals. It is not a matched person journey.',
        ],
        'ad_spend' => [
            'label' => 'Advertising spend', 'group' => 'Acquisition', 'unit' => 'currency', 'direction' => 'down',
            'source' => 'marketing.advertising.index', 'source_label' => 'Advertising',
            'note' => 'Read at the campaign grain only; the ad group and ad grains hold the same money again.',
        ],
        'impressions' => [
            'label' => 'Impressions', 'group' => 'Acquisition', 'unit' => 'count', 'direction' => 'up',
            'source' => 'marketing.advertising.index', 'source_label' => 'Advertising',
            'note' => 'Reported by the advertising platform at the campaign grain.',
        ],
        'clicks' => [
            'label' => 'Clicks', 'group' => 'Acquisition', 'unit' => 'count', 'direction' => 'up',
            'source' => 'marketing.advertising.index', 'source_label' => 'Advertising',
            'note' => 'Reported by the advertising platform at the campaign grain.',
        ],
        'platform_conversions' => [
            'label' => 'Platform conversions', 'group' => 'Acquisition', 'unit' => 'count', 'direction' => 'up',
            'source' => 'marketing.advertising.index', 'source_label' => 'Advertising',
            'note' => 'Reported by the ad platform on its own attribution window. Never added to CRM wins.',
        ],
        'leads' => [
            'label' => 'Leads captured', 'group' => 'Conversion', 'unit' => 'count', 'direction' => 'up',
            'source' => 'leads.index', 'source_label' => 'CRM leads',
            'note' => 'CRM leads created in the period.',
        ],
        'qualified_leads' => [
            'label' => 'Qualified leads', 'group' => 'Conversion', 'unit' => 'count', 'direction' => 'up',
            'source' => 'crm.qualification', 'source_label' => 'CRM qualification',
            'note' => 'Leads from the same cohort that reached a qualified status.',
        ],
        'opportunities' => [
            'label' => 'Opportunities created', 'group' => 'Conversion', 'unit' => 'count', 'direction' => 'up',
            'source' => 'opportunities.index', 'source_label' => 'Opportunities',
            'note' => 'Sales opportunities created in the period.',
        ],
        'won_deals' => [
            'label' => 'CRM won deals', 'group' => 'Revenue', 'unit' => 'count', 'direction' => 'up',
            'source' => 'opportunities.index', 'source_label' => 'Opportunities',
            'note' => 'Deals marked won and closed inside the period. This is the CRM outcome, not a platform conversion.',
        ],
        'pipeline_amount' => [
            'label' => 'Open pipeline created', 'group' => 'Revenue', 'unit' => 'currency', 'direction' => 'up',
            'source' => 'opportunities.pipeline', 'source_label' => 'Pipeline',
            'note' => 'Opportunity amounts still open. A planning figure in deal amounts, not Finance revenue.',
        ],
        'won_revenue' => [
            'label' => 'Finance revenue', 'group' => 'Revenue', 'unit' => 'currency', 'direction' => 'up',
            'source' => 'marketing.attribution.index', 'source_label' => 'Attribution & Finance',
            'note' => 'Net of tax and issued credit notes, recognised on the Finance event date.',
        ],
        'cost_per_lead' => [
            'label' => 'Cost per lead', 'group' => 'Efficiency', 'unit' => 'currency', 'direction' => 'down',
            'source' => 'marketing.attribution.index', 'source_label' => 'Attribution',
            'note' => 'Consolidated advertising spend divided by leads captured. N/A when either is unavailable.',
        ],
        'cost_per_won_deal' => [
            'label' => 'Cost per won deal', 'group' => 'Efficiency', 'unit' => 'currency', 'direction' => 'down',
            'source' => 'marketing.attribution.index', 'source_label' => 'Attribution',
            'note' => 'Consolidated advertising spend divided by CRM won deals.',
        ],
        'roi' => [
            'label' => 'Return on investment', 'group' => 'Efficiency', 'unit' => 'ratio', 'direction' => 'up',
            'source' => 'marketing.attribution.index', 'source_label' => 'Attribution',
            'note' => 'Finance revenue less advertising spend, divided by advertising spend.',
        ],
        'platform_roas' => [
            'label' => 'Platform ROAS', 'group' => 'Efficiency', 'unit' => 'ratio', 'direction' => 'up',
            'source' => 'marketing.advertising.index', 'source_label' => 'Advertising',
            'note' => 'Platform-reported conversion value divided by spend. Not audited revenue.',
        ],
        'data_staleness_hours' => [
            'label' => 'Data age', 'group' => 'Data quality', 'unit' => 'hours', 'direction' => 'down',
            'source' => 'marketing.intelligence.index', 'source_label' => 'Executive freshness',
            'note' => 'Hours since the newest stored marketing or Finance fact. Higher is older.',
        ],
    ];

    /**
     * The reporting period, defaulting to the last 28 complete days and never longer than a year.
     *
     * @return array{from: string, to: string}
     */
    public function period(?string $from, ?string $to): array
    {
        $end = $this->day($to) ?? CarbonImmutable::yesterday();
        $start = $this->day($from) ?? $end->subDays(27);

        if ($start->greaterThan($end)) {
            [$start, $end] = [$end, $start];
        }

        if ($start->diffInDays($end) > self::MAX_RANGE_DAYS) {
            $start = $end->subDays(self::MAX_RANGE_DAYS);
        }

        return ['from' => $start->toDateString(), 'to' => $end->toDateString()];
    }

    /**
     * The complete period immediately before the given one, of the same length.
     *
     * @return array{from: string, to: string}
     */
    public function previousPeriod(string $from, string $to): array
    {
        $start = CarbonImmutable::parse($from);
        $length = $start->diffInDays(CarbonImmutable::parse($to)) + 1;

        return ['from' => $start->subDays($length)->toDateString(), 'to' => $start->subDay()->toDateString()];
    }

    /**
     * The whole board for one period: every metric, its change, its target and the data behind it.
     *
     * @return array<string, mixed>
     */
    public function snapshot(int $organizationId, string $product, string $from, string $to): array
    {
        $previousPeriod = $this->previousPeriod($from, $to);
        $current = $this->figures($organizationId, $product, $from, $to);
        $previous = $this->figures($organizationId, $product, $previousPeriod['from'], $previousPeriod['to']);
        $targets = $this->targetsFor($organizationId, $product, $from, $to);
        $staleness = $this->staleness($organizationId, $product);

        $current['metrics']['data_staleness_hours'] = $staleness['hours'];
        // Data age is a state, not a period figure: comparing it with the previous period would ask a
        // different question, so the comparison is left empty rather than invented.
        $previous['metrics']['data_staleness_hours'] = null;

        $metrics = [];
        foreach (self::METRICS as $id => $definition) {
            $value = $current['metrics'][$id] ?? null;
            $prior = $previous['metrics'][$id] ?? null;
            $target = $targets->get($id);

            $metrics[$id] = [
                'id' => $id,
                'label' => $definition['label'],
                'group' => $definition['group'],
                'unit' => $definition['unit'],
                'direction' => $definition['direction'],
                'note' => $definition['note'],
                'value' => $value,
                'previous' => $prior,
                'change_percent' => $this->change($value, $prior),
                'money' => $current['money'][$id] ?? null,
                'source' => ['label' => $definition['source_label'], 'route' => $definition['source']],
                'target' => $target === null ? null : $this->targetRow($target, $value),
            ];
        }

        return [
            'period' => ['from' => $from, 'to' => $to],
            'previous_period' => $previousPeriod,
            'product' => $product,
            'product_label' => $product === '' ? 'Every product' : $product,
            'base_currency' => $this->baseCurrency(),
            'metrics' => $metrics,
            'groups' => $this->groups($metrics),
            'coverage' => $current['coverage'],
            'freshness' => [
                'newest_at' => $staleness['newest_at'],
                'hours' => $staleness['hours'],
                'stale' => $staleness['hours'] !== null && $staleness['hours'] > $this->staleAfterHours(),
                'stale_after_hours' => $this->staleAfterHours(),
            ],
            'platform_conversions' => [
                'count' => $current['metrics']['platform_conversions'] ?? null,
                'crm_wins' => $current['metrics']['won_deals'] ?? null,
                'note' => 'A platform conversion is the ad platform\'s own count on its own window; a CRM win is a closed deal. They measure different things and are never added together.',
            ],
            'generated_at' => CarbonImmutable::now()->toIso8601String(),
        ];
    }

    /**
     * Every product this organization has mapped or captured, for the scope selector and targets.
     *
     * @return list<string>
     */
    public function products(int $organizationId): array
    {
        return collect()
            ->merge(GoogleAnalyticsConnection::query()->where('organization_id', $organizationId)->whereNotNull('product_name')->pluck('product_name'))
            ->merge(AdAccount::query()->where('organization_id', $organizationId)->whereNotNull('product_name')->pluck('product_name'))
            ->merge(MarketingTouch::query()->where('organization_id', $organizationId)->whereNotNull('product_name')->distinct()->pluck('product_name'))
            ->merge(KpiTarget::query()->where('organization_id', $organizationId)->pluck('product_name'))
            ->map(fn ($name) => trim((string) $name))
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /** Every metric id the board, targets, alerts and the AI snapshot understand. */
    public function metricIds(): array
    {
        return array_keys(self::METRICS);
    }

    /** One metric definition, or null for an id this deployment does not publish. */
    public function definition(string $metric): ?array
    {
        return self::METRICS[$metric] ?? null;
    }

    /**
     * The raw figures for one period and product scope.
     *
     * A scoped period only counts CRM records a stored touch labelled with that product, which is the
     * same rule Attribution uses. A record whose product was never captured is therefore excluded from
     * a product scope instead of being guessed into one.
     *
     * @return array{metrics: array<string, float|int|null>, money: array<string, array<string, mixed>>, coverage: list<array<string, mixed>>}
     */
    public function figures(int $organizationId, string $product, string $from, string $to): array
    {
        $productLeadIds = null;
        $productDealIds = null;
        if ($product !== '') {
            $productLeadIds = MarketingTouch::query()
                ->where('organization_id', $organizationId)
                ->where('product_name', $product)
                ->whereNotNull('lead_id')
                ->distinct()
                ->pluck('lead_id');

            $productDealIds = Opportunity::query()
                ->where('organization_id', $organizationId)
                ->whereIn('lead_id', $productLeadIds->all())
                ->select('id');
        }

        $gaIds = GoogleAnalyticsConnection::query()
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->when($product !== '', fn ($query) => $query->where('product_name', $product))
            ->pluck('id');

        $sessions = null;
        if ($gaIds->isNotEmpty()) {
            $facts = GoogleAnalyticsDailyFact::query()
                ->whereIn('google_analytics_connection_id', $gaIds->all())
                ->where('report', 'overview')
                ->where('block', 'totals')
                ->whereBetween('fact_date', [$from, $to])
                ->get(['metrics']);
            if ($facts->isNotEmpty()) {
                $sessions = 0;
                foreach ($facts as $fact) {
                    $sessions += (int) (((array) ($fact->metrics ?? []))['sessions'] ?? 0);
                }
            }
        }

        $leadQuery = Lead::query()
            ->where('organization_id', $organizationId)
            ->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->when($productLeadIds !== null, fn ($query) => $query->whereIn('id', $productLeadIds));

        $leadsCount = (clone $leadQuery)->count();
        $qualified = (clone $leadQuery)
            ->where(fn ($query) => $query->whereNotNull('qualified_at')->orWhereIn('status', ['qualified', 'converted']))
            ->count();

        $opportunityQuery = Opportunity::query()
            ->where('organization_id', $organizationId)
            ->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->when($productLeadIds !== null, fn ($query) => $query->whereIn('lead_id', $productLeadIds));

        $opportunities = (clone $opportunityQuery)->count();
        $pipeline = (float) (clone $opportunityQuery)->whereNotIn('stage', ['won', 'lost'])->sum('amount');

        $wonDeals = Opportunity::query()
            ->where('organization_id', $organizationId)
            ->where('stage', 'won')
            ->whereBetween('closed_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->when($productLeadIds !== null, fn ($query) => $query->whereIn('lead_id', $productLeadIds))
            ->count();

        $revenueRows = RevenueFact::query()
            ->where('organization_id', $organizationId)
            ->whereIn('basis', ['booked', 'refund'])
            ->whereBetween('event_date', [$from, $to])
            ->when($productDealIds !== null, fn ($query) => $query->whereIn('opportunity_id', $productDealIds))
            ->get(['amount', 'currency', 'converted_amount'])
            ->map(fn (RevenueFact $fact) => [
                'amount' => (float) $fact->amount,
                'currency' => (string) $fact->currency,
                'converted' => $fact->converted_amount === null ? null : (float) $fact->converted_amount,
            ])
            ->all();

        $accountIds = AdAccount::query()
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->when($product !== '', fn ($query) => $query->where('product_name', $product))
            ->pluck('id');

        // Only the campaign grain is summed: the ad group and ad grains hold the same money again.
        $adRows = $accountIds->isEmpty() ? collect() : AdDailyFact::query()
            ->whereIn('ad_account_id', $accountIds->all())
            ->where('level', 'campaign')
            ->whereBetween('fact_date', [$from, $to])
            ->get(['spend', 'currency', 'converted_spend', 'impressions', 'clicks', 'reported_conversions', 'conversion_value', 'converted_value']);

        $impressions = (int) $adRows->sum('impressions');
        $clicks = (int) $adRows->sum('clicks');
        $platformConversions = (float) $adRows->sum(fn (AdDailyFact $row) => (float) $row->reported_conversions);

        $spend = $this->money($adRows->map(fn (AdDailyFact $row) => [
            'amount' => (float) $row->spend,
            'currency' => (string) $row->currency,
            'converted' => $row->converted_spend === null ? null : (float) $row->converted_spend,
        ])->all(), 'No advertising spend is stored for this period.');

        $platformValue = $this->money($adRows->map(fn (AdDailyFact $row) => [
            'amount' => (float) $row->conversion_value,
            'currency' => (string) $row->currency,
            'converted' => $row->converted_value === null ? null : (float) $row->converted_value,
        ])->all(), 'No platform conversion value is stored for this period.');

        $revenue = $this->money($revenueRows, 'No Finance revenue is recognised in this period.');

        $spendConverted = $spend['converted'];
        $revenueConverted = $revenue['converted'];
        $valueConverted = $platformValue['converted'];

        $metrics = [
            'sessions' => $sessions,
            'ad_spend' => $spendConverted,
            'impressions' => $impressions,
            'clicks' => $clicks,
            'platform_conversions' => $platformConversions,
            'leads' => $leadsCount,
            'qualified_leads' => $qualified,
            'opportunities' => $opportunities,
            'won_deals' => $wonDeals,
            'pipeline_amount' => round($pipeline, 2),
            'won_revenue' => $revenueConverted,
            'cost_per_lead' => $spendConverted !== null && $leadsCount > 0 ? round($spendConverted / $leadsCount, 2) : null,
            'cost_per_won_deal' => $spendConverted !== null && $wonDeals > 0 ? round($spendConverted / $wonDeals, 2) : null,
            'roi' => $spendConverted !== null && $spendConverted > 0 && $revenueConverted !== null
                ? round(($revenueConverted - $spendConverted) / $spendConverted, 4)
                : null,
            'platform_roas' => $spendConverted !== null && $spendConverted > 0 && $valueConverted !== null
                ? round($valueConverted / $spendConverted, 4)
                : null,
            'data_staleness_hours' => null,
        ];

        return [
            'metrics' => $metrics,
            'money' => ['ad_spend' => $spend, 'won_revenue' => $revenue, 'platform_conversion_value' => $platformValue],
            'coverage' => $this->coverage($organizationId, $product, $from, $to),
        ];
    }

    /**
     * Which sources actually hold data for this scope, how much, and how old the newest row is.
     *
     * Coverage is shown beside the figures because "zero" and "nothing stored" are different answers.
     *
     * @return list<array<string, mixed>>
     */
    public function coverage(int $organizationId, string $product, string $from, string $to): array
    {
        $gaIds = GoogleAnalyticsConnection::query()
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->when($product !== '', fn ($query) => $query->where('product_name', $product))
            ->pluck('id');

        $gaFacts = $gaIds->isEmpty() ? collect() : GoogleAnalyticsDailyFact::query()
            ->whereIn('google_analytics_connection_id', $gaIds->all())
            ->whereBetween('fact_date', [$from, $to])
            ->get(['fact_date', 'fetched_at']);

        $accountIds = AdAccount::query()
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->when($product !== '', fn ($query) => $query->where('product_name', $product))
            ->pluck('id');

        $adFacts = $accountIds->isEmpty() ? collect() : AdDailyFact::query()
            ->whereIn('ad_account_id', $accountIds->all())
            ->where('level', 'campaign')
            ->whereBetween('fact_date', [$from, $to])
            ->get(['fact_date', 'captured_at']);

        $revenueFacts = RevenueFact::query()
            ->where('organization_id', $organizationId)
            ->whereBetween('event_date', [$from, $to])
            ->get(['event_date', 'captured_at']);

        $credits = AttributionResult::query()
            ->where('organization_id', $organizationId)
            ->get(['computed_at']);

        $rows = [
            [
                'key' => 'google_analytics',
                'label' => 'Google Analytics 4',
                'configured' => $gaIds->isNotEmpty(),
                'rows' => $gaFacts->count(),
                'days' => $gaFacts->pluck('fact_date')->map(fn ($day) => (string) $day)->unique()->count(),
                'last_at' => $gaFacts->max('fetched_at'),
                'missing_note' => 'No active GA4 property is mapped for this scope.',
            ],
            [
                'key' => 'advertising',
                'label' => 'Advertising',
                'configured' => $accountIds->isNotEmpty(),
                'rows' => $adFacts->count(),
                'days' => $adFacts->pluck('fact_date')->map(fn ($day) => (string) $day)->unique()->count(),
                'last_at' => $adFacts->max('captured_at'),
                'missing_note' => 'No active advertising account is mapped for this scope.',
            ],
            [
                'key' => 'finance_revenue',
                'label' => 'Finance revenue',
                'configured' => true,
                'rows' => $revenueFacts->count(),
                'days' => $revenueFacts->pluck('event_date')->map(fn ($day) => (string) $day)->unique()->count(),
                'last_at' => $revenueFacts->max('captured_at'),
                'missing_note' => 'No revenue fact is stored for this period. Issue or link an invoice in Finance.',
            ],
            [
                'key' => 'attribution',
                'label' => 'Attribution credits',
                'configured' => true,
                'rows' => $credits->count(),
                'days' => null,
                'last_at' => $credits->max('computed_at'),
                'missing_note' => 'No credit has been computed yet. A won deal is credited when it closes.',
            ],
        ];

        return array_map(function (array $row) {
            $lastAt = $row['last_at'] === null ? null : CarbonImmutable::parse((string) $row['last_at']);

            return [
                'key' => $row['key'],
                'label' => $row['label'],
                'status' => $this->status($row['configured'], (int) $row['rows'], $lastAt),
                'rows' => (int) $row['rows'],
                'days' => $row['days'],
                'last_at' => $lastAt?->toDateTimeString(),
                'note' => $row['rows'] === 0 ? $row['missing_note'] : null,
            ];
        }, $rows);
    }

    /**
     * The newest stored fact and its age in hours, for the freshness banner and the staleness metric.
     *
     * @return array{newest_at: string|null, hours: float|null}
     */
    public function staleness(int $organizationId, string $product): array
    {
        $gaIds = GoogleAnalyticsConnection::query()
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->when($product !== '', fn ($query) => $query->where('product_name', $product))
            ->pluck('id');

        $accountIds = AdAccount::query()
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->when($product !== '', fn ($query) => $query->where('product_name', $product))
            ->pluck('id');

        $times = collect([
            $gaIds->isEmpty() ? null : GoogleAnalyticsDailyFact::query()
                ->whereIn('google_analytics_connection_id', $gaIds->all())->max('fetched_at'),
            $accountIds->isEmpty() ? null : AdDailyFact::query()
                ->whereIn('ad_account_id', $accountIds->all())->max('captured_at'),
            RevenueFact::query()->where('organization_id', $organizationId)->max('captured_at'),
            AttributionResult::query()->where('organization_id', $organizationId)->max('computed_at'),
        ])->filter()->map(fn ($time) => CarbonImmutable::parse((string) $time))->sort()->values();

        $newest = $times->last();
        $hours = $newest === null ? null : round($newest->diffInMinutes(CarbonImmutable::now()) / 60, 1);

        return ['newest_at' => $newest?->toDateTimeString(), 'hours' => $hours];
    }

    /**
     * The current target per metric for a period, latest period first.
     *
     * @return Collection<string, KpiTarget>
     */
    public function targetsFor(int $organizationId, string $product, string $from, string $to): Collection
    {
        return KpiTarget::query()
            ->where('organization_id', $organizationId)
            ->where('product_name', $product)
            ->where('period_start', '<=', $to)
            ->where('period_end', '>=', $from)
            ->with('owner')
            ->orderByDesc('period_end')
            ->orderByDesc('updated_at')
            ->get()
            ->unique('metric')
            ->keyBy('metric');
    }

    /**
     * The volume an alert rule must reach before its threshold counts.
     *
     * A percentage move over a handful of sessions is noise, so each metric names the sample that makes
     * it meaningful: traffic uses sessions, advertising uses clicks, and revenue or efficiency uses the
     * number of won deals that produced the money.
     */
    public function sampleVolume(string $metric, array $metrics): int
    {
        return (int) match ($metric) {
            'sessions' => $metrics['sessions'] ?? 0,
            'leads', 'qualified_leads', 'opportunities', 'won_deals' => $metrics[$metric] ?? 0,
            'ad_spend', 'impressions', 'clicks', 'platform_conversions', 'platform_roas' => $metrics['clicks'] ?? 0,
            'won_revenue', 'cost_per_lead', 'cost_per_won_deal', 'roi' => $metrics['won_deals'] ?? 0,
            default => 1,
        };
    }

    /**
     * Sum money rows per native currency and, only when every row converted, one consolidated figure.
     *
     * @param  list<array{amount: float, currency: string, converted: float|null}>  $rows
     * @return array{converted: float|null, currencies: array<string, float>, missing: list<string>, note: string}
     */
    private function money(array $rows, string $emptyNote): array
    {
        $currencies = [];
        $missing = [];
        $converted = 0.0;

        foreach ($rows as $row) {
            $currency = strtoupper(trim((string) $row['currency']));
            $currency = $currency === '' ? 'UNKNOWN' : $currency;
            $currencies[$currency] = round(($currencies[$currency] ?? 0) + (float) $row['amount'], 6);

            if ($row['converted'] === null) {
                $missing[$currency] = $currency;

                continue;
            }

            $converted += (float) $row['converted'];
        }

        ksort($currencies);
        $missing = array_values($missing);

        if ($rows === []) {
            $note = $emptyNote;
        } elseif ($missing !== []) {
            $note = 'No approved exchange rate covers '.implode(', ', $missing).', so no consolidated figure is shown.';
        } else {
            $note = 'Native amounts are kept per currency; the consolidated figure uses the rates Finance approved.';
        }

        return [
            'converted' => $rows === [] || $missing !== [] ? null : round($converted, 6),
            'currencies' => $currencies,
            'missing' => $missing,
            'note' => $note,
        ];
    }

    /** A percentage change against the previous period, or null when there is no honest baseline. */
    private function change(mixed $value, mixed $previous): ?float
    {
        if (! is_numeric($value) || ! is_numeric($previous) || (float) $previous === 0.0) {
            return null;
        }

        return round((((float) $value - (float) $previous) / abs((float) $previous)) * 100, 2);
    }

    /** One target attached to its metric, with progress and whether it is on track. */
    private function targetRow(KpiTarget $target, mixed $value): array
    {
        $targetValue = (float) $target->target;
        $progress = null;
        $onTrack = null;

        if (is_numeric($value) && $targetValue > 0) {
            $progress = $target->direction === 'down'
                ? ((float) $value > 0 ? round($targetValue / (float) $value * 100, 1) : null)
                : round((float) $value / $targetValue * 100, 1);
            $onTrack = $target->direction === 'down'
                ? (float) $value <= $targetValue
                : (float) $value >= $targetValue;
        }

        return [
            'value' => $targetValue,
            'unit' => $target->unit,
            'direction' => $target->direction,
            'period_start' => $target->period_start?->toDateString(),
            'period_end' => $target->period_end?->toDateString(),
            'progress' => $progress,
            'on_track' => $onTrack,
            'owner' => $target->owner?->name,
        ];
    }

    /**
     * The metric list grouped for display, in the order the board renders it.
     *
     * @return list<array{label: string, metrics: list<string>}>
     */
    private function groups(array $metrics): array
    {
        $groups = [];
        foreach ($metrics as $id => $metric) {
            $groups[$metric['group']][] = $id;
        }

        $rows = [];
        foreach ($groups as $label => $ids) {
            $rows[] = ['label' => $label, 'metrics' => $ids];
        }

        return $rows;
    }

    /** current, stale, missing or not configured — so a zero is never mistaken for missing data. */
    private function status(bool $configured, int $rows, ?CarbonImmutable $lastAt): string
    {
        if (! $configured) {
            return 'not_configured';
        }

        if ($rows === 0 || $lastAt === null) {
            return 'missing';
        }

        return $lastAt->diffInHours(CarbonImmutable::now()) > $this->staleAfterHours() ? 'stale' : 'current';
    }

    private function baseCurrency(): string
    {
        return strtoupper((string) config('erp.attribution.base_currency', 'GHS'));
    }

    private function staleAfterHours(): int
    {
        return max(1, (int) config('erp.executive.stale_after_hours', 26));
    }

    private function day(?string $value): ?CarbonImmutable
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}
