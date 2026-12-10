<?php

namespace App\Http\Controllers;

use App\Domain\Administration\Modules;
use App\Domain\Integrations\AdvertisingReporting;
use App\Domain\Integrations\AdvertisingSyncService;
use App\Domain\Integrations\MarketingPlatformCatalog;
use App\Models\AdAccount;
use App\Models\AdFxRate;
use App\Models\MarketingPlatformConnection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Advertising performance from stored Google Ads and Meta Ads figures.
 *
 * Every page here reads what the last load stored, so opening the screen never contacts a provider and
 * never spends provider quota. Reading needs `ads.view`; loading figures and changing a mapping or an
 * exchange rate needs `ads.mapping.manage`; money figures are only rendered for a user holding
 * `ads.cost.view`. Those checks run on the server, not only in the navigation.
 */
class AdvertisingController extends Controller
{
    /** The report tabs the screen can render. */
    public const REPORTS = ['overview', 'campaigns', 'ad_groups', 'ads', 'spend', 'roas'];

    /** A tab names a plural menu; the stored grain is singular. */
    public const REPORT_DIMENSIONS = ['campaigns' => 'campaign', 'ad_groups' => 'ad_group', 'ads' => 'ad'];

    public function index(Request $request, AdvertisingReporting $reporting)
    {
        $this->authorizeView($request);
        $org = $this->organisation($request);

        $report = (string) $request->query('report', 'overview');
        $report = in_array($report, self::REPORTS, true) ? $report : 'overview';
        $level = self::REPORT_DIMENSIONS[$report] ?? 'campaign';

        $accounts = AdAccount::query()
            ->with('connection')
            ->where('organization_id', $org)
            ->orderBy('id')
            ->get();

        $connections = MarketingPlatformConnection::query()
            ->where('organization_id', $org)
            ->whereIn('provider', AdAccount::PROVIDERS)
            ->orderBy('provider')
            ->orderBy('account_identifier')
            ->get();

        $mapped = $accounts->pluck('marketing_platform_connection_id')->all();
        $canManage = $request->user()->can('ads.mapping.manage');
        $canViewCost = $request->user()->can('ads.cost.view');
        $accountIds = $accounts->where('is_active', true)->pluck('id')->values();
        $period = $reporting->period($accountIds);

        $rates = $canViewCost
            ? AdFxRate::query()->where('organization_id', $org)->orderByDesc('rate_date')->orderByDesc('id')->limit(12)->get()
            : collect();

        return view('marketing.advertising', [
            'accounts' => $accounts->where('is_active', true)->values(),
            'disabledAccounts' => $accounts->where('is_active', false)->values(),
            'unmapped' => $connections->reject(fn (MarketingPlatformConnection $connection) => in_array($connection->id, $mapped, true))->values(),
            'report' => $report,
            'reports' => self::REPORTS,
            'level' => $level,
            'period' => $period,
            'summary' => $reporting->summary($accountIds, $level, $period, $canViewCost),
            'board' => $report === 'overview'
                ? null
                : $reporting->rows($accountIds, $level, $period, $canViewCost, (int) $request->query('per_page', 25), (int) $request->query('page', 1)),
            'daily' => $reporting->daily($accountIds, $level, $period, $canViewCost),
            'canManage' => $canManage,
            'canViewCost' => $canViewCost,
            'accountRows' => $this->accountRows($accounts),
            'rates' => $rates,
            'baseCurrency' => strtoupper((string) config('erp.advertising.base_currency', 'GHS')),
            'windowDays' => max(7, min(92, (int) config('erp.advertising.window_days', 28))),
            'lagDays' => max(0, min(14, (int) config('erp.advertising.lag_days', 2))),
        ]);
    }

    /**
     * Load the settled advertising windows for one mapped account, or every mapped account.
     */
    public function sync(Request $request, AdvertisingSyncService $sync)
    {
        $this->guard($request, 'ads.mapping.manage');
        $org = $this->organisation($request);
        $data = $request->validate(['account' => ['nullable', 'integer']]);

        $accountId = filled($data['account'] ?? null) ? (int) $data['account'] : null;
        if ($accountId !== null) {
            abort_unless(
                AdAccount::query()->where('organization_id', $org)->whereKey($accountId)->exists(),
                404
            );
        }

        try {
            $result = $sync->syncOrganization($org, $accountId);
        } catch (Throwable $exception) {
            return back()->withErrors(['advertising' => $exception->getMessage()]);
        }

        Log::channel('integrations')->info('Advertising figures load requested.', [
            'organization_id' => $org,
            'account_id' => $accountId,
            'synced' => $result['synced'],
            'skipped' => $result['skipped'],
            'failed' => count($result['failed']),
            'actor_id' => $request->user()->id,
        ]);

        if ($result['synced'] === 0 && $result['skipped'] === 0 && $result['failed'] === []) {
            return back()->with('warning', 'No advertising account is mapped for reporting yet. Add a Google Ads or Meta Ads connection in Integration & API Management → Connector settings, then map it on this page.');
        }

        $message = $result['synced'].' advertising account(s) stored.';
        if ($result['skipped'] > 0) {
            $message .= ' '.$result['skipped'].' account(s) were skipped because their connection is disabled or has no saved credentials.';
        }
        foreach ($result['failed'] as $failure) {
            $message .= ' '.$failure['account'].': '.$failure['message'];
        }

        return back()->with($result['failed'] === [] ? 'success' : 'warning', $message);
    }

    /**
     * Map a saved Google Ads or Meta Ads connection to advertising reporting, or update that mapping.
     *
     * The credentials stay on the connection, so no token is asked for twice and rotating it keeps the
     * stored figures. Only the reporting choices are saved here: the product it belongs to and the
     * attribution window its conversions are read with.
     */
    public function saveAccount(Request $request)
    {
        $this->guard($request, 'ads.mapping.manage');
        $org = $this->organisation($request);

        $data = $request->validate([
            'connection' => ['required', 'integer'],
            'product_name' => ['nullable', 'string', 'max:120'],
            'attribution_window' => ['required', 'string', 'max:60'],
        ]);

        $connection = MarketingPlatformConnection::query()
            ->where('organization_id', $org)
            ->whereIn('provider', AdAccount::PROVIDERS)
            ->findOrFail((int) $data['connection']);

        $options = AdAccount::attributionOptions((string) $connection->provider);
        if (! array_key_exists((string) $data['attribution_window'], $options)) {
            return back()->withErrors([
                'attribution_window' => 'Choose one of the attribution windows this provider supports, so a stored conversion keeps its meaning.',
            ]);
        }

        $account = AdAccount::query()->updateOrCreate(
            [
                'organization_id' => $org,
                'marketing_platform_connection_id' => $connection->id,
            ],
            [
                'provider' => (string) $connection->provider,
                'product_name' => filled($data['product_name'] ?? null) ? trim((string) $data['product_name']) : null,
                'attribution_window' => (string) $data['attribution_window'],
                'is_active' => true,
            ]
        );

        Log::channel('integrations')->notice('Advertising account mapped for reporting.', [
            'organization_id' => $org,
            'account_id' => (int) $account->id,
            'connection_id' => (int) $connection->id,
            'provider' => (string) $connection->provider,
            'attribution' => (string) $account->attribution_window,
            'actor_id' => $request->user()->id,
        ]);

        return back()->with('success', $account->displayName().' is part of advertising reporting. Load the latest settled figures to store its campaigns.');
    }

    /**
     * Save one finance-approved exchange rate.
     *
     * An existing rate for the same pair and day is replaced; figures already stored keep the rate they
     * were converted with, so a later approval never rewrites history silently.
     */
    public function storeRate(Request $request)
    {
        $this->guard($request, 'ads.mapping.manage');
        $org = $this->organisation($request);

        $data = $request->validate([
            'base_currency' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'quote_currency' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'rate_date' => ['required', 'date_format:Y-m-d'],
            'rate' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'source' => ['nullable', 'string', 'max:60'],
        ]);

        $base = strtoupper((string) $data['base_currency']);
        $quote = strtoupper((string) $data['quote_currency']);
        if ($base === $quote) {
            return back()->withErrors(['quote_currency' => 'A rate is only needed between two different currencies.']);
        }

        AdFxRate::query()->updateOrCreate(
            ['organization_id' => $org, 'base_currency' => $base, 'quote_currency' => $quote, 'rate_date' => $data['rate_date']],
            [
                'rate' => $data['rate'],
                'source' => filled($data['source'] ?? null) ? trim((string) $data['source']) : 'Finance approved',
                'created_by' => $request->user()->id,
            ]
        );

        Log::channel('integrations')->notice('Advertising exchange rate saved.', [
            'base_currency' => $base,
            'quote_currency' => $quote,
            'rate_date' => (string) $data['rate_date'],
            'actor_id' => $request->user()->id,
        ]);

        return back()->with('success', 'Exchange rate saved: 1 '.$quote.' = '.$data['rate'].' '.$base.' on '.$data['rate_date'].'. Figures already stored keep the rate they were converted with; load the figures again to apply this rate.');
    }

    /**
     * One row per mapped account with its provider, currency, attribution window and freshness.
     *
     * @param  Collection<int, AdAccount>  $accounts
     * @return list<array<string, mixed>>
     */
    private function accountRows(Collection $accounts): array
    {
        return $accounts->map(function (AdAccount $account) {
            $definition = MarketingPlatformCatalog::definition((string) $account->provider);
            $summary = is_array($account->last_summary) ? $account->last_summary : [];

            return [
                'id' => (int) $account->id,
                'label' => $account->displayName(),
                'provider' => (string) $account->provider,
                'provider_label' => (string) ($definition['name'] ?? $account->provider),
                'identifier' => (string) ($account->connection?->account_identifier ?? ''),
                'product' => filled($account->product_name) ? (string) $account->product_name : null,
                'currency' => $account->currency,
                'timezone' => $account->timezone,
                'attribution' => (string) $account->attribution_window,
                'last_synced_at' => $account->last_synced_at,
                'error' => filled($account->last_error) ? (string) $account->last_error : null,
                'active' => (bool) $account->is_active,
                'facts' => (int) ($summary['facts'] ?? 0),
                'levels' => is_array($summary['levels'] ?? null) ? $summary['levels'] : [],
                'missing_fx' => is_array($summary['missing_fx'] ?? null) ? $summary['missing_fx'] : [],
                'window' => is_array($summary['reported_window'] ?? null) ? $summary['reported_window'] : null,
            ];
        })->values()->all();
    }

    private function guard(Request $request, string $ability): void
    {
        abort_unless(app(Modules::class)->enabled('marketing'), 404);
        abort_unless((bool) config('erp.features.marketing_advertising', true), 404);
        abort_unless($request->user()?->can($ability), 403);
    }

    private function authorizeView(Request $request): void
    {
        abort_unless(app(Modules::class)->enabled('marketing'), 404);
        abort_unless((bool) config('erp.features.marketing_advertising', true), 404);
        abort_unless($request->user()?->can('ads.view'), 403);
    }

    private function organisation(Request $request): int
    {
        $id = (int) $request->user()->active_organization_id;
        abort_unless($id && $request->user()->canAccessOrganization($id), 403);

        return $id;
    }
}
