<?php

namespace App\Http\Controllers;

use App\Domain\Administration\Modules;
use App\Domain\Integrations\ConnectorAccess;
use App\Domain\Integrations\ConnectorReporting;
use App\Domain\Integrations\MarketingPlatformCatalog;
use App\Domain\Integrations\MarketingPlatformInsights;
use App\Domain\Integrations\MarketingPlatformReporter;
use App\Domain\Integrations\ProviderRequestException;
use App\Models\ConnectorSnapshot;
use App\Models\FacebookLeadPage;
use App\Models\GoogleAdsLeadSettings;
use App\Models\GoogleAnalyticsConnection;
use App\Models\GoogleSearchConsoleSite;
use App\Models\HubSpotConnection;
use App\Models\Lead;
use App\Models\LinkedInLeadSettings;
use App\Models\MarketingPlatformConnection;
use App\Models\SnapchatLeadSettings;
use App\Models\WhatsAppBusinessNumber;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Reporting dashboard and per-connection report for every measurement connector.
 *
 * Platform connectors store their figures with each access check, so this screen can show the latest
 * reading, the change since the previous one, and a trend line. Connectors that keep their data
 * somewhere else in the workspace link to that home instead of inventing a figure: Google Analytics
 * and Search Console have their own dashboards, and the lead-capture connectors report the leads
 * they delivered into the CRM.
 */
class ConnectorReportingController extends Controller
{
    /**
     * Lead connectors deliver records into the CRM, so their report is real captured volume per
     * source rather than a provider total. HubSpot is listed with them because it imports contacts.
     *
     * @var array<string, array{name: string, category: string, model: class-string, sources: list<string>, note: string}>
     */
    private const LEAD_CONNECTORS = [
        'facebook_lead_ads' => [
            'name' => 'Facebook Lead Ads',
            'category' => 'lead_capture',
            'model' => FacebookLeadPage::class,
            'sources' => ['facebook'],
            'note' => 'Each Page mapping receives Meta webhook leads; duplicates are rejected per Page and lead ID.',
        ],
        'google_ads_lead_forms' => [
            'name' => 'Google Ads lead forms',
            'category' => 'lead_capture',
            'model' => GoogleAdsLeadSettings::class,
            'sources' => ['google_ads'],
            'note' => 'Form webhooks create one CRM lead per provider lead ID.',
        ],
        'whatsapp_business' => [
            'name' => 'WhatsApp Business',
            'category' => 'lead_capture',
            'model' => WhatsAppBusinessNumber::class,
            'sources' => ['whatsapp'],
            'note' => 'The first inbound message creates one lead per contact and business number.',
        ],
        'linkedin_lead_gen' => [
            'name' => 'LinkedIn Lead Gen Forms',
            'category' => 'lead_capture',
            'model' => LinkedInLeadSettings::class,
            'sources' => ['linkedin'],
            'note' => 'Sponsored account responses arrive through the LinkedIn lead notification webhook.',
        ],
        'snapchat_lead_ads' => [
            'name' => 'Snapchat Lead Ads',
            'category' => 'lead_capture',
            'model' => SnapchatLeadSettings::class,
            'sources' => ['snapchat'],
            'note' => 'Form submissions are verified against the stored webhook secret before a lead is created.',
        ],
        'hubspot' => [
            'name' => 'HubSpot CRM import',
            'category' => 'crm_import',
            'model' => HubSpotConnection::class,
            'sources' => ['hubspot'],
            'note' => 'Contacts are imported manually and read-only; each imported contact becomes one lead.',
        ],
    ];

    public function index(Request $request, MarketingPlatformInsights $insights, ConnectorReporting $reporting)
    {
        $this->guard($request, 'marketing.analytics.view');
        $user = $request->user();
        $org = $this->organisation($request);

        $categories = MarketingPlatformCatalog::CATEGORIES;
        $visible = ConnectorAccess::viewable($user, $categories);

        $connections = MarketingPlatformConnection::query()
            ->where('organization_id', $org)
            ->orderBy('provider')
            ->orderBy('account_identifier')
            ->get();

        $observable = $connections->filter(fn (MarketingPlatformConnection $connection) => in_array(
            (string) (MarketingPlatformCatalog::definition((string) $connection->provider)['category'] ?? ''),
            $visible,
            true
        ))->values();

        $leads = $this->leadReport($org, $user);
        $summaries = $reporting->summaries($observable);

        return view('marketing.connectors.index', [
            'board' => $insights->board($observable, $categories, $visible),
            'summaries' => $summaries,
            'leads' => $leads,
            'analytics' => $this->analyticsReport($org, $user),
            'totals' => [
                'connections' => $observable->count(),
                'reporting' => count(array_filter($summaries, fn (array $summary) => $summary['reporting'])),
                'snapshots' => ConnectorSnapshot::query()->where('organization_id', $org)->count(),
                'leads' => array_sum(array_column($leads, 'captured_recent')),
            ],
        ]);
    }

    /** One connection report: latest figures, the change since the previous reading and the history. */
    public function show(Request $request, ConnectorReporting $reporting, string $provider, int $connection)
    {
        $this->guard($request, 'marketing.analytics.view');
        $model = $this->connection($request, $provider, $connection);

        return view('marketing.connectors.show', [
            'report' => $reporting->report($model),
            'canRefresh' => $this->canRefresh($request, (string) $model->provider),
            'canManageSettings' => ConnectorAccess::canManage(
                $request->user(),
                (string) (MarketingPlatformCatalog::definition((string) $model->provider)['category'] ?? '')
            ),
        ]);
    }

    /** Re-run the documented read-only access check and store its figures as a new reading. */
    public function refresh(Request $request, MarketingPlatformReporter $reporter, ConnectorReporting $reporting, string $provider, int $connection)
    {
        $this->guard($request, 'marketing.analytics.view');
        $model = $this->connection($request, $provider, $connection);
        $definition = MarketingPlatformCatalog::definition((string) $model->provider);
        abort_unless($definition, 404);
        abort_unless(ConnectorAccess::canManage($request->user(), (string) $definition['category']), 403);
        abort_unless(app(Modules::class)->enabled('integrations'), 404);
        abort_unless($model->is_active, 422, 'This connection is disabled. Enable it in Integration & API Management before loading figures.');
        abort_unless(is_array($model->credentials) && $model->credentials !== [], 422, 'Save the provider credentials before loading figures.');

        try {
            $result = $reporter->check($model);
        } catch (ConnectionException|ProviderRequestException $exception) {
            $model->forceFill([
                'last_checked_at' => now(),
                'last_error' => MarketingPlatformCatalog::failureSummary((string) $definition['name'], $exception),
            ])->save();
            Log::channel('integrations')->warning('Connector report refresh failed.', [
                'organization_id' => (int) $model->organization_id,
                'provider' => (string) $model->provider,
                'connection_id' => (int) $model->id,
                'actor_id' => $request->user()->id,
                'exception' => $exception::class,
            ]);

            return back()->with('warning', MarketingPlatformCatalog::failureSummary((string) $definition['name'], $exception));
        }

        $model->forceFill(['last_checked_at' => now(), 'last_error' => null, 'last_summary' => $result])->save();
        $snapshot = $reporting->record($model, $result, 'report');

        Log::channel('integrations')->info('Connector report refreshed.', [
            'organization_id' => (int) $model->organization_id,
            'provider' => (string) $model->provider,
            'connection_id' => (int) $model->id,
            'snapshot_id' => $snapshot?->id,
            'actor_id' => $request->user()->id,
        ]);

        return back()->with('success', $definition['name'].': '.$result['summary']
            .($snapshot === null ? ' The figures match the previous reading, so no new point was stored.' : ' A new reading was stored.'));
    }

    /**
     * Captured lead volume per lead-capture connector.
     *
     * These connectors do not expose an account total, so the honest report is what actually landed
     * in the CRM. A user without a CRM lead permission sees the connector state only.
     *
     * @return list<array<string, mixed>>
     */
    private function leadReport(int $org, $user): array
    {
        $sources = collect(self::LEAD_CONNECTORS)
            ->flatMap(fn (array $definition) => $definition['sources'])
            ->unique()
            ->values()
            ->all();
        $canReadLeads = $user->canAny(['leads.view', 'leads.reports.view']);
        $counts = (! $canReadLeads || $sources === []) ? collect() : Lead::query()
            ->where('organization_id', $org)
            ->whereIn('source', $sources)
            ->selectRaw('source, COUNT(*) as total, SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as recent', [now()->subDays(30)])
            ->groupBy('source')
            ->get()
            ->keyBy('source');

        $rows = [];
        foreach (self::LEAD_CONNECTORS as $key => $definition) {
            if (! ConnectorAccess::canView($user, $definition['category'])) {
                continue;
            }

            $model = $definition['model'];
            $recent = 0;
            $total = 0;
            foreach ($definition['sources'] as $source) {
                $recent += (int) ($counts->get($source)->recent ?? 0);
                $total += (int) ($counts->get($source)->total ?? 0);
            }

            $rows[] = [
                'key' => $key,
                'name' => $definition['name'],
                'note' => $definition['note'],
                'connections' => $model::query()->where('organization_id', $org)->count(),
                'active' => $model::query()->where('organization_id', $org)->where('is_active', true)->count(),
                'sources' => $definition['sources'],
                'captured_recent' => $canReadLeads ? $recent : null,
                'captured_total' => $canReadLeads ? $total : null,
                'lead_permission' => $canReadLeads,
            ];
        }

        return $rows;
    }

    /**
     * Google Analytics and Search Console keep their own reporting screens, so this dashboard only
     * states how many properties are connected and where the figures live.
     *
     * @return array<string, array{configured: int, active: int}>|null
     */
    private function analyticsReport(int $org, $user): ?array
    {
        if (! ConnectorAccess::canView($user, 'analytics')) {
            return null;
        }

        $ga = GoogleAnalyticsConnection::query()->where('organization_id', $org)->get();
        $gsc = GoogleSearchConsoleSite::query()->where('organization_id', $org)->get();

        return [
            'ga4' => ['configured' => $ga->count(), 'active' => $ga->where('is_active', true)->count()],
            'gsc' => ['configured' => $gsc->count(), 'active' => $gsc->where('is_active', true)->count()],
        ];
    }

    private function connection(Request $request, string $provider, int $connection): MarketingPlatformConnection
    {
        abort_unless(MarketingPlatformCatalog::definition($provider) !== null, 404);
        $model = MarketingPlatformConnection::query()
            ->where('organization_id', $this->organisation($request))
            ->where('provider', $provider)
            ->findOrFail($connection);
        $category = (string) (MarketingPlatformCatalog::definition($provider)['category'] ?? '');
        abort_unless(ConnectorAccess::canView($request->user(), $category), 403);

        return $model;
    }

    private function canRefresh(Request $request, string $provider): bool
    {
        $category = (string) (MarketingPlatformCatalog::definition($provider)['category'] ?? '');

        return ConnectorAccess::canManage($request->user(), $category)
            && app(Modules::class)->enabled('integrations');
    }

    private function guard(Request $request, string $ability): void
    {
        abort_unless(app(Modules::class)->enabled('marketing'), 404);
        abort_unless($request->user()->can($ability), 403);
    }

    private function organisation(Request $request): int
    {
        $id = (int) $request->user()->active_organization_id;
        abort_unless($id && $request->user()->canAccessOrganization($id), 403);

        return $id;
    }
}
