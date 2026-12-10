<?php

namespace App\Domain\Marketing;

use App\Models\AdAccount;
use App\Models\AdDailyFact;
use App\Models\AttributionResult;
use App\Models\GoogleAnalyticsConnection;
use App\Models\GoogleAnalyticsDailyFact;
use App\Models\Lead;
use App\Models\MarketingTouch;
use App\Models\Opportunity;
use App\Models\RevenueFact;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Read the stored attribution facts into the funnel, the credit table and the reconciliation view.
 *
 * The funnel starts from a lead cohort: every lead captured in the period is the denominator, and the
 * downstream stages count how many of those same leads reached qualified, opportunity and won, so the
 * rates relate to one another. Sessions are an aggregate ratio from the stored GA4 totals, not a matched
 * user journey, because GA4 cannot name a person and this ERP must not pretend it can. Leads with no
 * touch are shown as their own unknown group instead of being folded into a channel.
 *
 * One model is read at a time. Two models are never added together, because the same deal would then be
 * credited twice. Money stays in its own currency; a consolidated figure is only shown when every amount
 * could be converted with a Finance-approved rate, and a zero denominator returns "not applicable".
 */
class AttributionReporting
{
    private const MAX_RANGE_DAYS = 366;

    /** The products this organization maps a measurement or advertising account to, plus captured ones. */
    public function products(int $organizationId): array
    {
        return collect()
            ->merge(GoogleAnalyticsConnection::query()->where('organization_id', $organizationId)->whereNotNull('product_name')->pluck('product_name'))
            ->merge(AdAccount::query()->where('organization_id', $organizationId)->whereNotNull('product_name')->pluck('product_name'))
            ->merge(MarketingTouch::query()->where('organization_id', $organizationId)->whereNotNull('product_name')->distinct()->pluck('product_name'))
            ->map(fn ($name) => trim((string) $name))
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * The reporting period, defaulting to the last 28 days and never longer than a year.
     *
     * @return array{from: string, to: string}
     */
    public function period(?string $from, ?string $to): array
    {
        $end = $this->day($to) ?? CarbonImmutable::today();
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
     * The lead-cohort funnel for a period and optional product scope.
     *
     * @return array<string, mixed>
     */
    public function funnel(int $organizationId, ?string $product, string $from, string $to): array
    {
        $cohort = Lead::query()
            ->where('organization_id', $organizationId)
            ->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->when($product !== null, fn ($query) => $query->whereIn('id', $this->leadIdsForProduct($organizationId, $product)));

        $leads = (clone $cohort)->count();
        $qualified = (clone $cohort)->where(fn ($query) => $query->whereNotNull('qualified_at')->orWhereIn('status', ['qualified', 'converted']))->count();
        $opportunities = (clone $cohort)->whereNotNull('opportunity_id')->count();
        $won = (clone $cohort)->whereHas('opportunity', fn ($query) => $query->where('stage', 'won'))->count();

        $unattributed = (clone $cohort)
            ->whereNotIn('id', MarketingTouch::query()
                ->where('organization_id', $organizationId)
                ->whereNotNull('lead_id')
                ->when($product !== null, fn ($query) => $query->where('product_name', $product))
                ->select('lead_id'))
            ->count();

        $pipeline = (float) Opportunity::query()
            ->where('organization_id', $organizationId)
            ->whereIn('lead_id', (clone $cohort)->select('id'))
            ->whereNotIn('stage', ['won', 'lost'])
            ->sum('amount');

        $sessions = $this->sessions($organizationId, $product, $from, $to);
        $spend = $this->advertisingSpend($organizationId, $product, $from, $to);
        $revenue = $this->revenueForCohort($organizationId, (clone $cohort)->select('id'));

        return [
            'from' => $from,
            'to' => $to,
            'product' => $product,
            'stages' => [
                ['key' => 'sessions', 'label' => 'Sessions', 'value' => $sessions['value'], 'note' => $sessions['note']],
                ['key' => 'leads', 'label' => 'Leads captured', 'value' => $leads, 'note' => 'Lead cohort captured in this period'],
                ['key' => 'qualified', 'label' => 'Qualified leads', 'value' => $qualified, 'note' => 'Of this cohort'],
                ['key' => 'opportunities', 'label' => 'Opportunities', 'value' => $opportunities, 'note' => 'Of this cohort'],
                ['key' => 'won', 'label' => 'Won deals', 'value' => $won, 'note' => 'Of this cohort'],
            ],
            'rates' => [
                'session_to_lead' => $this->rate($sessions['value'], $leads),
                'lead_to_qualified' => $this->rate($leads, $qualified),
                'qualified_to_opportunity' => $this->rate($qualified, $opportunities),
                'opportunity_to_won' => $this->rate($opportunities, $won),
                'lead_to_win' => $this->rate($leads, $won),
            ],
            'leads' => $leads,
            'unattributed' => $unattributed,
            'pipeline' => $pipeline,
            'sessions' => $sessions,
            'spend' => $spend,
            'revenue' => $revenue,
            'cost_per_lead' => $spend['converted'] !== null && $leads > 0 ? round($spend['converted'] / $leads, 2) : null,
            'cost_per_win' => $spend['converted'] !== null && $won > 0 ? round($spend['converted'] / $won, 2) : null,
            'roi' => $this->roi($spend['converted'], $revenue['converted']),
            'base_currency' => $this->baseCurrency(),
        ];
    }

    /**
     * One page of credited deals for one model and basis, with the unknown bucket kept separate.
     *
     * @return array{rows: list<array<string, mixed>>, total: int, summary: array<string, mixed>}
     */
    public function creditRows(int $organizationId, string $model, string $basis, ?string $product, string $from, string $to, int $perPage = 25, int $page = 1): array
    {
        $results = AttributionResult::query()
            ->where('organization_id', $organizationId)
            ->where('model_version', $model)
            ->where('basis', $basis)
            ->with(['marketingTouch', 'opportunity.lead'])
            ->get()
            ->filter(fn (AttributionResult $result) => $this->within($result->opportunity?->closed_at, $from, $to))
            ->filter(fn (AttributionResult $result) => $product === null
                || $result->marketing_touch_id === null
                || (string) $result->marketingTouch?->product_name === $product)
            ->values();

        $rows = $results->map(function (AttributionResult $result) {
            $touch = $result->marketingTouch;

            return [
                'deal' => (string) ($result->opportunity?->reference ?? 'Opportunity #'.$result->opportunity_id),
                'name' => (string) ($result->opportunity?->name ?? ''),
                'lead' => (string) ($result->opportunity?->lead?->reference ?? ''),
                'closed_at' => $result->opportunity?->closed_at?->toDateString(),
                'source' => $touch?->source,
                'medium' => $touch?->medium,
                'campaign' => $touch?->campaign,
                'content' => $touch?->content,
                'term' => $touch?->term,
                'position' => $touch?->position,
                'touch_at' => $touch?->occurred_at?->toDateTimeString(),
                'intake' => $touch?->intake,
                'product' => $touch?->product_name,
                'consent' => $touch?->consent_status,
                'credit' => (float) $result->credit,
                'revenue' => $result->revenue === null ? null : (float) $result->revenue,
                'currency' => $result->currency,
                'unknown' => $result->isUnknown(),
                'computed_at' => $result->computed_at,
            ];
        })->all();

        usort($rows, function (array $a, array $b) {
            return [$b['closed_at'], $a['deal']] <=> [$a['closed_at'], $b['deal']];
        });

        $perPage = max(5, min(100, $perPage));
        $page = max(1, $page);

        return [
            'rows' => array_slice($rows, ($page - 1) * $perPage, $perPage),
            'total' => count($rows),
            'summary' => $this->summary($results),
        ];
    }

    /**
     * Compare each model's credit with the eligible Finance total, one model and basis at a time.
     *
     * @return list<array<string, mixed>>
     */
    public function reconciliation(int $organizationId, ?string $product, string $from, string $to): array
    {
        $rows = [];
        foreach (array_keys(app(AttributionEngine::class)->models()) as $version) {
            foreach (AttributionResult::BASES as $basis) {
                $results = AttributionResult::query()
                    ->where('organization_id', $organizationId)
                    ->where('model_version', $version)
                    ->where('basis', $basis)
                    ->with(['marketingTouch', 'opportunity'])
                    ->get()
                    ->filter(fn (AttributionResult $result) => $this->within($result->opportunity?->closed_at, $from, $to))
                    ->filter(fn (AttributionResult $result) => $product === null
                        || $result->marketing_touch_id === null
                        || (string) $result->marketingTouch?->product_name === $product);

                $deals = $results->pluck('opportunity_id')->unique()->values();

                $credited = [];
                foreach ($results as $result) {
                    if ($result->revenue === null || $result->currency === null) {
                        continue;
                    }
                    $credited[$result->currency] = round(($credited[$result->currency] ?? 0) + (float) $result->revenue, 6);
                }

                $finance = [];
                if ($deals->isNotEmpty()) {
                    foreach (RevenueFact::query()
                        ->where('organization_id', $organizationId)
                        ->whereIn('opportunity_id', $deals->all())
                        ->whereIn('basis', [$basis, 'refund'])
                        ->get(['amount', 'currency']) as $fact) {
                        $finance[$fact->currency] = round(($finance[$fact->currency] ?? 0) + (float) $fact->amount, 6);
                    }
                }

                $currencies = array_values(array_unique(array_merge(array_keys($credited), array_keys($finance))));
                sort($currencies);
                $variance = [];
                foreach ($currencies as $currency) {
                    $variance[$currency] = round(($credited[$currency] ?? 0) - ($finance[$currency] ?? 0), 6);
                }

                $rows[] = [
                    'model' => $version,
                    'model_label' => (string) config('erp.attribution.models.'.$version.'.label', $version),
                    'basis' => $basis,
                    'deals' => $deals->count(),
                    'credited' => $credited,
                    'finance' => $finance,
                    'variance' => $variance,
                    'unknown_deals' => $results->whereNull('marketing_touch_id')->count(),
                    'reconciled' => $currencies === [] || collect($variance)->every(fn ($value) => abs((float) $value) < 0.01),
                ];
            }
        }

        return $rows;
    }

    /**
     * When the model was last computed, and whether that is old enough to label the page stale.
     *
     * @return array{computed_at: string|null, hours: int|null, stale: bool}
     */
    public function freshness(int $organizationId, string $model): array
    {
        $latest = AttributionResult::query()
            ->where('organization_id', $organizationId)
            ->where('model_version', $model)
            ->max('computed_at');

        if ($latest === null) {
            return ['computed_at' => null, 'hours' => null, 'stale' => true];
        }

        $computed = CarbonImmutable::parse($latest);
        $hours = (int) $computed->diffInHours(CarbonImmutable::now());

        return [
            'computed_at' => $computed->toDateTimeString(),
            'hours' => $hours,
            'stale' => $hours >= max(1, (int) config('erp.attribution.stale_after_hours', 48)),
        ];
    }

    /**
     * Credited and unknown money per currency, with the last computation time.
     *
     * @param  Collection<int, AttributionResult>  $results
     * @return array<string, mixed>
     */
    private function summary(Collection $results): array
    {
        $credited = [];
        $unknown = [];
        $unknownDeals = 0;
        foreach ($results as $result) {
            if ($result->isUnknown()) {
                $unknownDeals++;
                if ($result->revenue !== null && $result->currency !== null) {
                    $unknown[$result->currency] = round(($unknown[$result->currency] ?? 0) + (float) $result->revenue, 6);
                }

                continue;
            }

            if ($result->revenue !== null && $result->currency !== null) {
                $credited[$result->currency] = round(($credited[$result->currency] ?? 0) + (float) $result->revenue, 6);
            }
        }

        ksort($credited);
        ksort($unknown);

        return [
            'deals' => $results->pluck('opportunity_id')->unique()->count(),
            'credited' => $credited,
            'unknown' => $unknown,
            'unknown_deals' => $unknownDeals,
            'computed_at' => $results->max(fn (AttributionResult $result) => $result->computed_at),
        ];
    }

    /**
     * Aggregate sessions from the stored GA4 daily totals.
     *
     * Sessions are additive, so summing stored days is exact. Unique users are never summed, and a
     * session is never matched to a lead: the funnel labels this stage aggregate only.
     *
     * @return array{value: int|null, note: string, properties: int}
     */
    private function sessions(int $organizationId, ?string $product, string $from, string $to): array
    {
        $ids = GoogleAnalyticsConnection::query()
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->when($product !== null, fn ($query) => $query->where('product_name', $product))
            ->pluck('id');

        if ($ids->isEmpty()) {
            return ['value' => null, 'note' => 'No active Google Analytics 4 property is mapped here.', 'properties' => 0];
        }

        $rows = GoogleAnalyticsDailyFact::query()
            ->whereIn('google_analytics_connection_id', $ids->all())
            ->where('report', 'overview')
            ->where('block', 'totals')
            ->whereBetween('fact_date', [$from, $to])
            ->get(['metrics']);

        if ($rows->isEmpty()) {
            return ['value' => null, 'note' => 'No stored GA4 daily totals cover this period.', 'properties' => $ids->count()];
        }

        $sessions = 0;
        foreach ($rows as $row) {
            $sessions += (int) (((array) ($row->metrics ?? []))['sessions'] ?? 0);
        }

        return [
            'value' => $sessions,
            'note' => 'Aggregate of stored GA4 daily sessions; not a matched user journey.',
            'properties' => $ids->count(),
        ];
    }

    /**
     * The leads that carry a touch for a product, as a subquery for the cohort.
     *
     * A product scope is a stored choice, not a guess: a lead only belongs to a product when a touch
     * labelled that product was captured for it.
     */
    private function leadIdsForProduct(int $organizationId, string $product): Builder
    {
        return MarketingTouch::query()
            ->where('organization_id', $organizationId)
            ->where('product_name', $product)
            ->whereNotNull('lead_id')
            ->select('lead_id');
    }

    /**
     * Finance revenue for the won deals in the cohort, with refunds subtracted.
     *
     * The booked basis is read with any refund stored beside it, because a credit note reduces what a
     * campaign may be credited with even before the payment reaches the invoice. A currency without an
     * approved rate is reported as unavailable instead of being converted by assumption.
     *
     * @param  Builder  $cohort  the lead cohort, selected by id
     * @return array{converted: float|null, currencies: array<string, float>, missing: list<string>, note: string}
     */
    private function revenueForCohort(int $organizationId, Builder $cohort): array
    {
        $dealIds = Opportunity::query()
            ->where('organization_id', $organizationId)
            ->whereIn('lead_id', $cohort)
            ->where('stage', 'won')
            ->select('id');

        $rows = RevenueFact::query()
            ->where('organization_id', $organizationId)
            ->whereIn('opportunity_id', $dealIds)
            ->whereIn('basis', ['booked', 'refund'])
            ->get(['amount', 'currency', 'converted_amount'])
            ->map(fn (RevenueFact $fact) => [
                'amount' => (float) $fact->amount,
                'currency' => (string) $fact->currency,
                'converted' => $fact->converted_amount === null ? null : (float) $fact->converted_amount,
            ]);

        return $this->money($rows->all(), 'No Finance revenue is booked for the won deals in this cohort.');
    }

    /**
     * Advertising spend stored at the campaign grain for the period.
     *
     * Only the campaign grain is summed: the ad group and ad grains hold the same money again, and
     * adding them would count one click twice.
     *
     * @return array{converted: float|null, currencies: array<string, float>, missing: list<string>, note: string, accounts: int}
     */
    private function advertisingSpend(int $organizationId, ?string $product, string $from, string $to): array
    {
        $accountIds = AdAccount::query()
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->when($product !== null, fn ($query) => $query->where('product_name', $product))
            ->pluck('id');

        if ($accountIds->isEmpty()) {
            return [
                'converted' => null,
                'currencies' => [],
                'missing' => [],
                'note' => 'No active advertising account is mapped for this scope.',
                'accounts' => 0,
            ];
        }

        $rows = AdDailyFact::query()
            ->whereIn('ad_account_id', $accountIds->all())
            ->where('level', 'campaign')
            ->whereBetween('fact_date', [$from, $to])
            ->get(['spend', 'currency', 'converted_spend'])
            ->map(fn (AdDailyFact $fact) => [
                'amount' => (float) $fact->spend,
                'currency' => (string) $fact->currency,
                'converted' => $fact->converted_spend === null ? null : (float) $fact->converted_spend,
            ]);

        return $this->money($rows->all(), 'No advertising spend is stored for this period.')
            + ['accounts' => $accountIds->count()];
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

    /** A step's conversion rate, or null when the denominator is zero because a rate over nothing is not a result. */
    private function rate(?int $denominator, ?int $numerator): ?float
    {
        if ($denominator === null || $numerator === null || $denominator <= 0) {
            return null;
        }

        return round($numerator / $denominator, 4);
    }

    /** Return on investment from the two converted figures, or null when spend is unknown or zero. */
    private function roi(?float $spend, ?float $revenue): ?float
    {
        if ($spend === null || $revenue === null || $spend <= 0) {
            return null;
        }

        return round(($revenue - $spend) / $spend, 4);
    }

    /** The currency a consolidated figure is expressed in. Finance approved the rates for it. */
    private function baseCurrency(): string
    {
        $code = strtoupper((string) config('erp.attribution.base_currency', 'GHS'));

        return preg_match('/^[A-Z]{3}$/', $code) === 1 ? $code : 'GHS';
    }

    /** A stored date, or null when the value is blank or cannot be read. */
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

    /** Whether a deal closed inside the reported period. */
    private function within(mixed $date, string $from, string $to): bool
    {
        if ($date === null) {
            return false;
        }

        $day = $date instanceof \DateTimeInterface
            ? CarbonImmutable::instance($date)->toDateString()
            : (string) $this->day((string) $date)?->toDateString();

        return $day !== '' && $day >= $from && $day <= $to;
    }
}
