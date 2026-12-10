<?php

namespace App\Http\Controllers;

use App\Domain\Administration\AdminAudit;
use App\Domain\Administration\Modules;
use App\Domain\CRM\LeadService;
use App\Domain\Identity\Entra;
use App\Domain\Integrations\ConnectorAccess;
use App\Domain\Integrations\ConnectorReporting;
use App\Domain\Integrations\GoogleAnalyticsReporter;
use App\Domain\Integrations\GoogleSearchConsoleReporter;
use App\Domain\Integrations\HubSpotContactImporter;
use App\Domain\Integrations\MarketingPlatformCatalog;
use App\Domain\Integrations\MarketingPlatformReporter;
use App\Domain\Integrations\ProviderRequestException;
use App\Domain\Integrations\RefreshTokenService;
use App\Domain\Social\ProviderLeadCapture;
use App\Models\CalendarSyncAppSetting;
use App\Models\CalendarSyncConnection;
use App\Models\CustomField;
use App\Models\FacebookLeadPage;
use App\Models\FacebookLeadSettings;
use App\Models\GoogleAdsLeadSettings;
use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleAnalyticsConnection;
use App\Models\GoogleSearchConsoleSite;
use App\Models\HubSpotAppSettings;
use App\Models\HubSpotConnection;
use App\Models\LinkedInLeadAppSettings;
use App\Models\LinkedInLeadSettings;
use App\Models\MarketingPlatformConnection;
use App\Models\MicrosoftGraphAppSetting;
use App\Models\PbxConnection;
use App\Models\SnapchatLeadSettings;
use App\Models\User;
use App\Models\WhatsAppBusinessNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class IntegrationController extends Controller
{
    private const PROVIDERS = ['vitalpbx', 'txtconnect', 'microsoft365', 'qdrant', 'ussd', 'custom'];

    private const HEALTH_PROVIDERS = ['vitalpbx', 'txtconnect', 'microsoft365', 'qdrant', 'ussd', 'custom', 'facebook_lead_ads'];

    private const API_ABILITIES = ['profile:read', 'leads:create', 'tickets:create', 'tickets:reply'];

    /**
     * Organization-scoped connector rows that can be disabled without deleting them.
     * The category decides which permission is required to change the state.
     */
    private const TOGGLEABLE_CONNECTIONS = [
        'google_analytics' => ['category' => 'analytics', 'model' => GoogleAnalyticsConnection::class, 'label' => 'Google Analytics property connection', 'audit' => false],
        'google_search_console' => ['category' => 'analytics', 'model' => GoogleSearchConsoleSite::class, 'label' => 'Google Search Console property connection', 'audit' => false],
        'hubspot' => ['category' => 'crm_import', 'model' => HubSpotConnection::class, 'label' => 'HubSpot account connection', 'audit' => false],
        'facebook_lead_ads' => ['category' => 'lead_capture', 'model' => FacebookLeadPage::class, 'label' => 'Facebook Page connection', 'audit' => true],
        'google_ads_lead_forms' => ['category' => 'lead_capture', 'model' => GoogleAdsLeadSettings::class, 'label' => 'Google Ads lead-form connection', 'audit' => true],
        'whatsapp_business' => ['category' => 'lead_capture', 'model' => WhatsAppBusinessNumber::class, 'label' => 'WhatsApp Business number', 'audit' => true],
        'linkedin_lead_gen' => ['category' => 'lead_capture', 'model' => LinkedInLeadSettings::class, 'label' => 'LinkedIn Lead Sync connection', 'audit' => true],
        'snapchat_lead_ads' => ['category' => 'lead_capture', 'model' => SnapchatLeadSettings::class, 'label' => 'Snapchat lead form connection', 'audit' => true],
        // Every SEO, web performance and advertising platform shares one table, so the permission
        // category is resolved from the stored provider row instead of the route parameter.
        'marketing_platform' => ['category' => 'seo_insights', 'resolve_category_from_row' => true, 'model' => MarketingPlatformConnection::class, 'label' => 'Marketing platform connection', 'audit' => false],
    ];

    public function index(Request $request, Entra $entra)
    {
        return $this->renderIndex($request, $entra, 'status');
    }

    public function section(Request $request, Entra $entra, string $section)
    {
        abort_unless(in_array($section, ['status', 'connectors', 'registry', 'api-tokens', 'health'], true), 404);

        return $this->renderIndex($request, $entra, $section);
    }

    private function renderIndex(Request $request, Entra $entra, string $section)
    {
        $this->authorizeUser($request, 'integrations.view');
        $categoryAccess = $this->categoryAccess($request->user());
        abort_unless(
            ! in_array($section, ['registry', 'api-tokens', 'health'], true)
                || $categoryAccess['platform_api']['view'],
            403
        );
        $org = (int) $request->user()->active_organization_id;
        $microsoftGraphAppSettings = MicrosoftGraphAppSetting::query()->first();
        $legacyGraphConfigured = (bool) (config('knowledge.legacy_graph_tenant_id')
            && config('knowledge.legacy_graph_client_id')
            && config('knowledge.legacy_graph_client_secret'));
        $providers = collect($this->providerStatus($entra, $org, $microsoftGraphAppSettings, $legacyGraphConfigured))
            ->filter(fn ($provider) => $categoryAccess[$provider['category']]['view'])
            ->values();
        $googleAnalyticsAppSettings = GoogleAnalyticsAppSettings::query()->find(1);
        $googleAnalyticsConnections = GoogleAnalyticsConnection::query()->where('organization_id', $org)->orderBy('property_id')->get();
        $googleSearchConsoleSites = GoogleSearchConsoleSite::query()->where('organization_id', $org)->orderBy('site_url')->get();
        $marketingPlatformConnections = MarketingPlatformConnection::query()
            ->where('organization_id', $org)
            ->orderBy('provider')
            ->orderBy('account_identifier')
            ->get();
        $hubSpotAppSettings = HubSpotAppSettings::query()->find(1);
        $hubSpotConnections = HubSpotConnection::query()->where('organization_id', $org)->whereNotNull('refresh_token')->orderBy('portal_id')->get();
        $calendarAppSettings = CalendarSyncAppSetting::query()->get()->keyBy('provider');
        $socialConnectorSettings = $this->socialConnectorSettings($request, $org);
        $canImportHubSpot = $categoryAccess['crm_import']['manage']
            && ($request->user()->isSuperAdmin() || $request->user()->can('leads.create'))
            && app(Modules::class)->enabled('crm');

        return view('integrations.index', [
            'organizationId' => $org,
            'section' => $section,
            'pageTitle' => [
                'status' => 'Status overview',
                'connectors' => 'Connector settings',
                'registry' => 'Integration registry',
                'api-tokens' => 'API tokens',
                'health' => 'Health history',
            ][$section],
            'pageDescription' => [
                'status' => 'Review which integrations are configured and what each connection supports.',
                'connectors' => 'Configure provider applications and organization connections allowed by your role.',
                'registry' => 'Record provider ownership, credential sources and approved API endpoints.',
                'api-tokens' => 'Create and revoke scoped API tokens owned by your account.',
                'health' => 'Review read-only provider checks and API activity for this organization.',
            ][$section],
            'canManage' => $categoryAccess['platform_api']['manage'],
            'canViewPlatformApi' => $categoryAccess['platform_api']['view'],
            'canManageProviderApps' => $request->user()->isSuperAdmin(),
            'canImportHubSpot' => $canImportHubSpot,
            'canManageTokens' => $request->user()->isSuperAdmin()
                || $request->user()->canAny(['integrations.tokens.manage', 'integrations.category.platform_api.manage']),
            'canCheck' => $request->user()->isSuperAdmin() || $request->user()->can('integrations.health.check'),
            'canViewSocial' => $categoryAccess['lead_capture']['view'],
            'canConfigureSocial' => $categoryAccess['lead_capture']['manage'],
            'canViewAnalytics' => $categoryAccess['analytics']['view'],
            'canManageAnalytics' => $categoryAccess['analytics']['manage'],
            'canViewHubSpot' => $categoryAccess['crm_import']['view'],
            'canManageHubSpot' => $categoryAccess['crm_import']['manage'],
            'marketingPlatformCatalog' => MarketingPlatformCatalog::PROVIDERS,
            'marketingPlatformConnections' => $marketingPlatformConnections,
            'categoryAccess' => $categoryAccess,
            'connectorCategories' => ConnectorAccess::CATEGORIES,
            'googleAnalyticsAppSettings' => $googleAnalyticsAppSettings,
            'googleAnalyticsConnections' => $googleAnalyticsConnections,
            'googleSearchConsoleSites' => $googleSearchConsoleSites,
            'hubSpotAppSettings' => $hubSpotAppSettings,
            'hubSpotConnections' => $hubSpotConnections,
            'calendarAppSettings' => $calendarAppSettings,
            'microsoftGraphAppSettings' => $microsoftGraphAppSettings,
            'legacyGraphConfigured' => $legacyGraphConfigured,
            ...$socialConnectorSettings,
            'providers' => $providers,
            'connections' => DB::table('integration_registry as i')->leftJoin('users as u', 'u.id', '=', 'i.owner_id')->where('i.organization_id', $org)->select('i.*', 'u.name as owner_name')->latest('i.updated_at')->get(),
            'users' => User::query()->where('status', 'active')->whereHas('organizations', fn ($q) => $q->where('organizations.id', $org))->orderBy('name')->get(['id', 'name', 'email']),
            'pbxProfiles' => PbxConnection::where('organization_id', $org)->where('driver', 'vitalpbx')->orderBy('name')->get(),
            'tokens' => $request->user()->tokens()->latest()->get(),
            'abilities' => self::API_ABILITIES,
            'logs' => DB::table('integration_health_logs')->where('organization_id', $org)->latest('checked_at')->paginate(20),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeCategory($request, 'platform_api');
        $org = (int) $request->user()->active_organization_id;
        $data = $request->validate([
            'provider' => ['required', Rule::in(self::PROVIDERS)],
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'base_url' => ['nullable', 'url:https', 'max:500'],
            'credential_source' => ['required', Rule::in(['environment', 'module_profile', 'external_manager'])],
            'owner_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('status', 'active')],
        ]);
        if (! empty($data['owner_id'])) {
            abort_unless(User::findOrFail($data['owner_id'])->canAccessOrganization($org), 422, 'The integration owner must belong to this organization.');
        }
        DB::table('integration_registry')->insert([...$data, 'organization_id' => $org, 'status' => 'active', 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        Log::channel('integrations')->info('Integration registry entry created.', ['organization_id' => $org, 'provider' => $data['provider'], 'name' => $data['name'], 'actor_id' => $request->user()->id]);

        return back()->with('success', 'Integration registry entry created. Secrets are not stored in this registry; maintain them in the listed environment or provider profile.');
    }

    public function status(Request $request, int $registry)
    {
        $this->authorizeCategory($request, 'platform_api');
        $record = DB::table('integration_registry')->where('organization_id', $request->user()->active_organization_id)->where('id', $registry)->first();
        abort_unless($record, 404);
        $next = $record->status === 'active' ? 'inactive' : 'active';
        DB::table('integration_registry')->where('id', $registry)->update(['status' => $next, 'updated_at' => now()]);
        Log::channel('integrations')->info('Integration registry entry status changed.', ['organization_id' => $record->organization_id, 'provider' => $record->provider, 'registry_id' => $registry, 'status' => $next, 'actor_id' => $request->user()->id]);

        return back()->with('success', 'Registry entry marked '.$next.'. This does not change provider runtime configuration.');
    }

    /** Disable or re-enable one organization connection without deleting its saved configuration. */
    public function connectionStatus(Request $request, string $provider, int $connectionId)
    {
        $config = self::TOGGLEABLE_CONNECTIONS[$provider] ?? null;
        abort_unless($config, 404);

        if (! empty($config['resolve_category_from_row'])) {
            /** @var MarketingPlatformConnection $connection */
            $connection = $config['model']::query()
                ->where('organization_id', $request->user()->active_organization_id)
                ->findOrFail($connectionId);
            $definition = MarketingPlatformCatalog::definition((string) $connection->provider);
            abort_unless($definition, 404);
            $this->authorizeCategory($request, $definition['category']);
            $config['label'] = $definition['name'].' connection';
        } else {
            $this->authorizeCategory($request, $config['category']);

            /** @var Model $connection */
            $connection = $config['model']::query()
                ->where('organization_id', $request->user()->active_organization_id)
                ->findOrFail($connectionId);
        }
        $enable = ! $connection->is_active;
        $connection->forceFill(['is_active' => $enable])->save();

        Log::channel('integrations')->notice('Integration connection '.($enable ? 'enabled' : 'disabled').'.', [
            'organization_id' => $connection->organization_id,
            'provider' => $provider,
            'connection_id' => $connection->id,
            'actor_id' => $request->user()->id,
        ]);
        if ($config['audit']) {
            AdminAudit::record(
                'social.'.$provider.'.'.($enable ? 'enabled' : 'disabled'),
                $config['model'],
                (int) $connection->id,
                ['is_active' => ! $enable],
                ['is_active' => $enable],
                (int) $connection->organization_id
            );
        }

        return back()->with('success', $enable
            ? $config['label'].' enabled. New provider activity resumes for this connection.'
            : $config['label'].' disabled. Its saved configuration and history are kept, but new provider activity stops until it is enabled again.');
    }

    public function tokenStore(Request $request)
    {
        $this->authorizeTokenManagement($request);
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'abilities' => ['required', 'array', 'min:1'], 'abilities.*' => ['required', Rule::in(self::API_ABILITIES)], 'expires_days' => ['required', 'integer', 'min:1', 'max:365']]);
        $token = $request->user()->createToken($data['name'], array_values(array_unique($data['abilities'])), now()->addDays($data['expires_days']));
        Log::channel('integrations')->notice('Scoped API token created.', ['user_id' => $request->user()->id, 'token_id' => $token->accessToken->id, 'abilities' => $token->accessToken->abilities, 'expires_at' => $token->accessToken->expires_at]);

        return redirect()->route('integrations.sections', ['section' => 'api-tokens'])
            ->with('new_api_token', $token->plainTextToken)
            ->with('success', 'API token created. Copy it now; it is shown only once.');
    }

    public function tokenRevoke(Request $request, int $token)
    {
        $this->authorizeTokenManagement($request);
        $accessToken = $request->user()->tokens()->whereKey($token)->firstOrFail();
        $accessToken->delete();
        Log::channel('integrations')->notice('Scoped API token revoked.', ['user_id' => $request->user()->id, 'token_id' => $token]);

        return back()->with('success', 'Your API token was revoked.');
    }

    public function googleAnalyticsAppUpdate(Request $request)
    {
        $this->authorizeUser($request, 'integrations.manage');
        abort_unless($request->user()->isSuperAdmin(), 403);
        $data = $request->validate([
            'client_id' => ['required', 'string', 'max:255'],
            'client_secret' => ['nullable', 'string', 'max:500'],
        ]);
        $settings = GoogleAnalyticsAppSettings::query()->find(1);
        if (! $settings && blank($data['client_secret'] ?? null)) {
            return back()->withErrors(['client_secret' => 'Enter the Google OAuth client secret to configure the application.']);
        }

        $settings ??= new GoogleAnalyticsAppSettings(['id' => 1]);
        $settings->client_id = $data['client_id'];
        if (filled($data['client_secret'] ?? null)) {
            $settings->client_secret = $data['client_secret'];
        }
        $settings->save();
        Log::channel('integrations')->notice('Google Analytics OAuth application settings updated.', ['actor_id' => $request->user()->id]);

        return back()->with('success', 'Google Analytics OAuth application settings saved.');
    }

    public function googleAnalyticsConnectionUpdate(Request $request)
    {
        $this->authorizeCategory($request, 'analytics');
        $data = $request->validate(['property_id' => ['required', 'string', 'regex:/^\d{1,32}$/D']]);
        $org = (int) $request->user()->active_organization_id;
        $exists = GoogleAnalyticsConnection::query()
            ->where('organization_id', $org)
            ->where('property_id', $data['property_id'])
            ->exists();
        if ($exists) {
            return back()->with('success', 'That GA4 property is already connected to this organization.');
        }

        // A GA4 property reports to one organization at a time (task 1.02): a second organization
        // mapping the same numeric property would read another tenant's figures.
        $elsewhere = GoogleAnalyticsConnection::query()
            ->where('organization_id', '!=', $org)
            ->where('property_id', $data['property_id'])
            ->exists();
        if ($elsewhere) {
            return back()->withErrors(['google_analytics' => 'GA4 property '.$data['property_id'].' is already mapped by another organization. A property reports to one organization only, so that organization has to remove its mapping before this one can add it.']);
        }

        GoogleAnalyticsConnection::query()->create([
            'organization_id' => $org,
            'property_id' => $data['property_id'],
        ]);

        Log::channel('integrations')->info('Google Analytics property added.', ['organization_id' => $org, 'property_id' => $data['property_id'], 'actor_id' => $request->user()->id]);

        return back()->with('success', 'Google Analytics property added. Connect its Google account to enable reporting.');
    }

    public function googleAnalyticsOAuthStart(Request $request)
    {
        $this->authorizeCategory($request, 'analytics');
        $appSettings = GoogleAnalyticsAppSettings::query()->find(1);
        $data = $request->validate(['connection_id' => ['required', 'integer']]);
        $connection = GoogleAnalyticsConnection::query()
            ->where('organization_id', $request->user()->active_organization_id)
            ->findOrFail($data['connection_id']);
        abort_unless(filled($appSettings?->client_id) && filled($appSettings?->client_secret) && filled($connection?->property_id), 422, 'Configure the Google OAuth application and GA4 property before connecting.');

        $state = Str::random(48);
        $request->session()->put('integrations.google_analytics.oauth', [
            'state' => $state,
            'organization_id' => (int) $request->user()->active_organization_id,
            'user_id' => (int) $request->user()->id,
            'connection_id' => (int) $connection->id,
        ]);
        $query = http_build_query([
            'client_id' => $appSettings->client_id,
            'redirect_uri' => route('integrations.google-analytics.callback'),
            'response_type' => 'code',
            'scope' => 'https://www.googleapis.com/auth/analytics.readonly',
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);

        return redirect('https://accounts.google.com/o/oauth2/v2/auth?'.$query);
    }

    public function googleAnalyticsOAuthCallback(Request $request)
    {
        $this->authorizeCategory($request, 'analytics');
        $data = $request->validate([
            'state' => ['required', 'string', 'max:128'],
            'code' => ['nullable', 'string', 'max:2048'],
            'error' => ['nullable', 'string', 'max:100'],
        ]);
        $oauthState = $request->session()->pull('integrations.google_analytics.oauth');
        abort_unless(
            is_array($oauthState)
                && is_string($oauthState['state'] ?? null)
                && hash_equals($oauthState['state'], $data['state'])
                && (int) ($oauthState['organization_id'] ?? 0) === (int) $request->user()->active_organization_id
                && (int) ($oauthState['user_id'] ?? 0) === (int) $request->user()->id
                && is_int($oauthState['connection_id'] ?? null),
            403,
            'The Google Analytics authorization state is invalid or expired.'
        );
        if (filled($data['error'] ?? null) || blank($data['code'] ?? null)) {
            return to_route('integrations.sections', ['section' => 'connectors'])->with('warning', 'Google Analytics access was not granted.');
        }

        $appSettings = GoogleAnalyticsAppSettings::query()->findOrFail(1);
        try {
            $response = Http::asForm()
                ->connectTimeout(5)
                ->timeout(15)
                ->withOptions(['allow_redirects' => false])
                ->post('https://oauth2.googleapis.com/token', [
                    'client_id' => $appSettings->client_id,
                    'client_secret' => $appSettings->client_secret,
                    'code' => $data['code'],
                    'grant_type' => 'authorization_code',
                    'redirect_uri' => route('integrations.google-analytics.callback'),
                ]);
        } catch (ConnectionException $exception) {
            return $this->providerFailure($request, 'Google Analytics', 'authorization', $exception);
        }

        if (! $response->successful()) {
            return $this->providerFailure($request, 'Google Analytics', 'authorization', new ProviderRequestException('Google Analytics', 'authorization', $response->status()));
        }
        if (! is_string($response->json('access_token')) || $response->json('access_token') === '') {
            return $this->providerFailure($request, 'Google Analytics', 'authorization', new ProviderRequestException('Google Analytics', 'authorization'));
        }

        $connection = GoogleAnalyticsConnection::query()
            ->where('organization_id', $request->user()->active_organization_id)
            ->findOrFail($oauthState['connection_id']);
        $refreshToken = $response->json('refresh_token') ?: $connection->refresh_token;
        if (! is_string($refreshToken) || $refreshToken === '') {
            return back()->withErrors(['google_analytics' => 'Google did not return a refresh token. Reconnect and approve offline access.']);
        }
        $connection->forceFill([
            'refresh_token' => $refreshToken,
            'connected_at' => now(),
            'token_state' => 'ok',
            'token_checked_at' => now(),
            'sync_paused_at' => null,
            'validation_status' => 'unverified',
            'validation_message' => null,
            'last_error' => null,
        ])->save();
        // A reconnected property gets a fresh access token on its next read instead of a cached one.
        app(RefreshTokenService::class)->forget((int) $connection->id);
        Log::channel('integrations')->notice('Google Analytics property connected.', ['organization_id' => $connection->organization_id, 'actor_id' => $request->user()->id]);

        return to_route('integrations.sections', ['section' => 'connectors'])->with('success', 'Google Analytics connected for this organization.');
    }

    public function googleAnalyticsReport(Request $request, int $connectionId, GoogleAnalyticsReporter $reporter)
    {
        $this->authorizeCategory($request, 'analytics', false);
        $org = (int) $request->user()->active_organization_id;
        $appSettings = GoogleAnalyticsAppSettings::query()->findOrFail(1);
        $connection = GoogleAnalyticsConnection::query()->where('organization_id', $org)->findOrFail($connectionId);
        abort_unless($connection->is_active, 422, 'This Google Analytics property connection is disabled. Enable it in Integration & API Management before requesting a report.');
        abort_unless(filled($connection->refresh_token), 422, 'Connect a Google account before requesting a report.');

        try {
            $report = $reporter->report($appSettings, $connection);
        } catch (ConnectionException|ProviderRequestException $exception) {
            return $this->providerFailure($request, 'Google Analytics', 'report', $exception);
        }

        Log::channel('integrations')->info('Google Analytics read-only report completed.', ['organization_id' => $org, 'property_id' => $connection->property_id, 'actor_id' => $request->user()->id]);

        return back()->with('google_analytics_report', $report)->with('success', 'Google Analytics report loaded.');
    }

    public function googleAnalyticsDisconnect(Request $request, int $connectionId)
    {
        $this->authorizeCategory($request, 'analytics');
        $connection = GoogleAnalyticsConnection::query()->where('organization_id', $request->user()->active_organization_id)->findOrFail($connectionId);
        $connection->delete();

        Log::channel('integrations')->info('Google Analytics property connection removed.', ['organization_id' => $connection->organization_id, 'property_id' => (string) $connection->property_id, 'actor_id' => $request->user()->id]);

        return back()->with('success', 'This Google Analytics property connection was removed. Revoke the ERP app in Google Account permissions to revoke provider access as well.');
    }

    /**
     * Register one exact Search Console property identifier for this organization.
     *
     * Domain properties are stored as sc-domain:example.com; URL-prefix properties are stored exactly
     * as the full URL, including protocol and any trailing slash, because Google matches them literally.
     */
    public function googleSearchConsoleSiteStore(Request $request)
    {
        $this->authorizeCategory($request, 'analytics');
        $data = $request->validate([
            'site_url' => ['required', 'string', 'max:255', function (string $attribute, mixed $value, \Closure $fail) {
                $siteUrl = trim((string) $value);
                $domainProperty = preg_match('/^sc-domain:[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?\.[a-z]{2,}$/i', $siteUrl) === 1;
                $urlPrefixProperty = preg_match('#^https?://#i', $siteUrl) === 1
                    && filter_var($siteUrl, FILTER_VALIDATE_URL) !== false;
                if (! $domainProperty && ! $urlPrefixProperty) {
                    $fail('Enter the exact Search Console property identifier, such as sc-domain:example.com or https://www.example.com/.');
                }
            }],
            'product_name' => ['nullable', 'string', 'max:120'],
        ]);

        $org = (int) $request->user()->active_organization_id;
        $siteUrl = trim($data['site_url']);
        if (GoogleSearchConsoleSite::query()->where('organization_id', $org)->where('site_url', $siteUrl)->exists()) {
            return back()->with('success', 'That Search Console property is already added to this organization.');
        }

        GoogleSearchConsoleSite::query()->create([
            'organization_id' => $org,
            'site_url' => $siteUrl,
            'product_name' => filled($data['product_name'] ?? null) ? $data['product_name'] : null,
        ]);

        Log::channel('integrations')->info('Google Search Console property added.', [
            'organization_id' => $org,
            'site_url' => $siteUrl,
            'actor_id' => $request->user()->id,
        ]);

        return back()->with('success', 'Search Console property added. Connect a Google account that can read it to verify access.');
    }

    public function googleSearchConsoleOAuthStart(Request $request)
    {
        $this->authorizeCategory($request, 'analytics');
        $appSettings = GoogleAnalyticsAppSettings::query()->find(1);
        $data = $request->validate(['site_id' => ['required', 'integer']]);
        $site = GoogleSearchConsoleSite::query()
            ->where('organization_id', $request->user()->active_organization_id)
            ->findOrFail($data['site_id']);
        abort_unless(filled($appSettings?->client_id) && filled($appSettings?->client_secret), 422, 'Configure the shared Google OAuth application in the Google Analytics 4 connector before connecting a Search Console property.');
        abort_unless($site->is_active, 422, 'This Google Search Console property connection is disabled. Enable it before connecting a Google account.');

        $state = Str::random(48);
        $request->session()->put('integrations.google_search_console.oauth', [
            'state' => $state,
            'organization_id' => (int) $request->user()->active_organization_id,
            'user_id' => (int) $request->user()->id,
            'site_id' => (int) $site->id,
        ]);
        $query = http_build_query([
            'client_id' => $appSettings->client_id,
            'redirect_uri' => route('integrations.google-search-console.callback'),
            'response_type' => 'code',
            'scope' => 'https://www.googleapis.com/auth/webmasters.readonly',
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);

        return redirect('https://accounts.google.com/o/oauth2/v2/auth?'.$query);
    }

    public function googleSearchConsoleOAuthCallback(Request $request, GoogleSearchConsoleReporter $reporter)
    {
        $this->authorizeCategory($request, 'analytics');
        $data = $request->validate([
            'state' => ['required', 'string', 'max:128'],
            'code' => ['nullable', 'string', 'max:2048'],
            'error' => ['nullable', 'string', 'max:100'],
        ]);
        $oauthState = $request->session()->pull('integrations.google_search_console.oauth');
        abort_unless(
            is_array($oauthState)
                && is_string($oauthState['state'] ?? null)
                && hash_equals($oauthState['state'], $data['state'])
                && (int) ($oauthState['organization_id'] ?? 0) === (int) $request->user()->active_organization_id
                && (int) ($oauthState['user_id'] ?? 0) === (int) $request->user()->id
                && is_int($oauthState['site_id'] ?? null),
            403,
            'The Google Search Console authorization state is invalid or expired.'
        );
        if (filled($data['error'] ?? null) || blank($data['code'] ?? null)) {
            return to_route('integrations.sections', ['section' => 'connectors'])->with('warning', 'Google Search Console access was not granted.');
        }

        $appSettings = GoogleAnalyticsAppSettings::query()->findOrFail(1);
        try {
            $response = Http::asForm()
                ->connectTimeout(5)
                ->timeout(15)
                ->withOptions(['allow_redirects' => false])
                ->post('https://oauth2.googleapis.com/token', [
                    'client_id' => $appSettings->client_id,
                    'client_secret' => $appSettings->client_secret,
                    'code' => $data['code'],
                    'grant_type' => 'authorization_code',
                    'redirect_uri' => route('integrations.google-search-console.callback'),
                ]);
        } catch (ConnectionException $exception) {
            return $this->providerFailure($request, 'Google Search Console', 'authorization', $exception);
        }

        if (! $response->successful()) {
            return $this->providerFailure($request, 'Google Search Console', 'authorization', new ProviderRequestException('Google Search Console', 'authorization', $response->status()));
        }
        if (! is_string($response->json('access_token')) || $response->json('access_token') === '') {
            return $this->providerFailure($request, 'Google Search Console', 'authorization', new ProviderRequestException('Google Search Console', 'authorization'));
        }

        $site = GoogleSearchConsoleSite::query()
            ->where('organization_id', $request->user()->active_organization_id)
            ->findOrFail($oauthState['site_id']);
        $refreshToken = $response->json('refresh_token') ?: $site->refresh_token;
        if (! is_string($refreshToken) || $refreshToken === '') {
            return back()->withErrors(['google_search_console' => 'Google did not return a refresh token. Reconnect and approve offline access.']);
        }
        $site->forceFill(['refresh_token' => $refreshToken, 'connected_at' => now()])->save();
        Log::channel('integrations')->notice('Google Search Console property connected.', [
            'organization_id' => $site->organization_id,
            'site_url' => $site->site_url,
            'actor_id' => $request->user()->id,
        ]);

        try {
            $verification = $reporter->verifySite($appSettings, $site);
        } catch (ConnectionException|ProviderRequestException $exception) {
            $site->forceFill(['last_checked_at' => now(), 'last_error' => $this->searchConsoleFailureSummary($exception)])->save();
            Log::channel('integrations')->warning('Google Search Console access verification failed after authorization.', [
                'organization_id' => $site->organization_id,
                'site_url' => $site->site_url,
                'actor_id' => $request->user()->id,
                'exception' => $exception::class,
            ]);

            return to_route('integrations.sections', ['section' => 'connectors'])
                ->with('warning', 'Google Search Console account connected, but site access could not be verified yet: '.$this->searchConsoleFailureSummary($exception).' Choose Verify site access to retry.');
        }

        $site->forceFill(['last_checked_at' => now(), 'last_error' => null])->save();

        return to_route('integrations.sections', ['section' => 'connectors'])
            ->with('success', 'Google Search Console connected. Site access verified with '.$verification['permission_level'].' permission.');
    }

    public function googleSearchConsoleVerify(Request $request, int $siteId, GoogleSearchConsoleReporter $reporter)
    {
        $this->authorizeCategory($request, 'analytics', false);
        $org = (int) $request->user()->active_organization_id;
        $site = GoogleSearchConsoleSite::query()->where('organization_id', $org)->findOrFail($siteId);
        abort_unless($site->is_active, 422, 'This Google Search Console property connection is disabled. Enable it before verifying access.');
        abort_unless(filled($site->refresh_token), 422, 'Connect a Google account before verifying Search Console access.');
        $appSettings = GoogleAnalyticsAppSettings::query()->findOrFail(1);

        try {
            $verification = $reporter->verifySite($appSettings, $site);
        } catch (ConnectionException|ProviderRequestException $exception) {
            $site->forceFill(['last_checked_at' => now(), 'last_error' => $this->searchConsoleFailureSummary($exception)])->save();
            Log::channel('integrations')->warning('Google Search Console access verification failed.', [
                'organization_id' => $org,
                'site_url' => $site->site_url,
                'actor_id' => $request->user()->id,
                'exception' => $exception::class,
            ]);

            return $this->providerFailure($request, 'Google Search Console', 'site access verification', $exception);
        }

        $site->forceFill(['last_checked_at' => now(), 'last_error' => null])->save();
        Log::channel('integrations')->info('Google Search Console access verified.', [
            'organization_id' => $org,
            'site_url' => $site->site_url,
            'permission_level' => $verification['permission_level'],
            'actor_id' => $request->user()->id,
        ]);

        $summary = $verification['rows'] > 0
            ? $verification['period'].': '.$verification['impressions'].' impression(s) and '.$verification['clicks'].' click(s) in the verification window.'
            : 'No search rows were returned for the '.$verification['period'].' verification window. Google may withhold low-volume searches; access itself is confirmed.';

        return back()->with('success', 'Search Console access verified for '.$verification['site_url'].' ('.$verification['permission_level'].'). '.$summary);
    }

    public function googleSearchConsoleDisconnect(Request $request, int $siteId)
    {
        $this->authorizeCategory($request, 'analytics');
        $site = GoogleSearchConsoleSite::query()->where('organization_id', $request->user()->active_organization_id)->findOrFail($siteId);
        $site->delete();

        Log::channel('integrations')->info('Google Search Console property connection removed.', [
            'organization_id' => $site->organization_id,
            'site_url' => (string) $site->site_url,
            'actor_id' => $request->user()->id,
        ]);

        return back()->with('success', 'This Google Search Console property connection was removed. Revoke the ERP app in Google Account permissions to revoke provider access as well.');
    }

    /**
     * Save one read-only marketing platform connection with its encrypted credential set.
     *
     * The account identifier is validated against the catalog format and stored per organization so
     * the same provider can be reported for several sites, domains or ad accounts.
     */
    public function marketingPlatformStore(Request $request)
    {
        $provider = (string) $request->input('provider');
        $definition = MarketingPlatformCatalog::definition($provider);
        abort_unless($definition, 404);
        $this->authorizeCategory($request, $definition['category']);

        $data = $request->validate($this->marketingPlatformRules($definition, true, true));
        $org = (int) $request->user()->active_organization_id;
        $identifier = MarketingPlatformCatalog::normalizeIdentifier(
            $definition['identifier']['format'],
            (string) $data['account_identifier']
        );
        $duplicate = MarketingPlatformConnection::query()
            ->where('organization_id', $org)
            ->where('provider', $provider)
            ->where('account_identifier', $identifier)
            ->exists();
        if ($duplicate) {
            return back()->with('success', 'That '.$definition['name'].' connection is already registered for this organization.');
        }

        $connection = MarketingPlatformConnection::query()->create([
            'organization_id' => $org,
            'provider' => $provider,
            'account_identifier' => $identifier,
            'label' => filled($data['label'] ?? null) ? trim((string) $data['label']) : null,
            'credentials' => $this->marketingPlatformCredentials($definition, (array) ($data['credentials'] ?? [])),
            'is_active' => true,
            'connected_at' => now(),
        ]);

        Log::channel('integrations')->notice('Marketing platform connection created.', [
            'organization_id' => $org,
            'provider' => $provider,
            'connection_id' => $connection->id,
            'actor_id' => $request->user()->id,
        ]);

        return back()->with('success', $definition['name'].' connection saved for '.$identifier.'. Credentials are encrypted and never displayed. Run Check access to confirm that '.$definition['name'].' accepts them.');
    }

    /**
     * Replace one or more saved credentials without deleting the connection.
     *
     * Blank inputs keep the stored value, so a token can be rotated without re-entering the rest.
     */
    public function marketingPlatformCredentialsUpdate(Request $request, int $connectionId)
    {
        $connection = $this->marketingPlatformConnection($request, $connectionId, true);
        $definition = MarketingPlatformCatalog::definition((string) $connection->provider);
        abort_unless($definition, 404);

        $data = $request->validate($this->marketingPlatformRules($definition, false, false));
        $existing = is_array($connection->credentials) ? $connection->credentials : [];
        $credentials = $this->marketingPlatformCredentials($definition, (array) ($data['credentials'] ?? []), $existing);
        if ($credentials === $existing) {
            return back()->withErrors(['credentials' => 'Enter at least one new credential value to save.']);
        }
        foreach ($definition['fields'] as $field => $config) {
            if (($config['required'] ?? false) && blank($credentials[$field] ?? null)) {
                return back()->withErrors(['credentials' => 'All required credentials must be saved before this connection can be used.']);
            }
        }

        $connection->forceFill(['credentials' => $credentials, 'last_error' => null])->save();

        Log::channel('integrations')->notice('Marketing platform credentials updated.', [
            'organization_id' => $connection->organization_id,
            'provider' => (string) $connection->provider,
            'connection_id' => $connection->id,
            'actor_id' => $request->user()->id,
        ]);

        return back()->with('success', $definition['name'].' credentials updated. Run Check access to confirm the new values.');
    }

    /** Verify the stored credentials with the provider and keep a small, secret-free figure snapshot. */
    public function marketingPlatformCheck(Request $request, int $connectionId, MarketingPlatformReporter $reporter, ConnectorReporting $reporting)
    {
        $connection = $this->marketingPlatformConnection($request, $connectionId);
        $definition = MarketingPlatformCatalog::definition((string) $connection->provider);
        abort_unless($definition, 404);
        abort_unless($connection->is_active, 422, 'This '.$definition['name'].' connection is disabled. Enable it before checking access.');
        abort_unless(is_array($connection->credentials) && $connection->credentials !== [], 422, 'Save the provider credentials before checking access.');

        try {
            $result = $reporter->check($connection);
        } catch (ConnectionException|ProviderRequestException $exception) {
            $connection->forceFill([
                'last_checked_at' => now(),
                'last_error' => $this->marketingPlatformFailureSummary($definition['name'], $exception),
            ])->save();
            Log::channel('integrations')->warning('Marketing platform access check failed.', [
                'organization_id' => $connection->organization_id,
                'provider' => (string) $connection->provider,
                'connection_id' => $connection->id,
                'actor_id' => $request->user()->id,
                'exception' => $exception::class,
            ]);

            return $this->providerFailure($request, $definition['name'], 'access check', $exception);
        }

        $connection->forceFill(['last_checked_at' => now(), 'last_error' => null, 'last_summary' => $result])->save();
        // Keep every reading so Connector Reporting can show a trend for this account.
        $reporting->record($connection, $result, 'check');
        Log::channel('integrations')->info('Marketing platform access check completed.', [
            'organization_id' => $connection->organization_id,
            'provider' => (string) $connection->provider,
            'connection_id' => $connection->id,
            'actor_id' => $request->user()->id,
        ]);

        return back()->with('success', $definition['name'].': '.$result['summary']);
    }

    /** Remove one marketing platform connection; the provider credentials are discarded with it. */
    public function marketingPlatformDestroy(Request $request, int $connectionId)
    {
        $connection = $this->marketingPlatformConnection($request, $connectionId, true);
        $definition = MarketingPlatformCatalog::definition((string) $connection->provider);
        abort_unless($definition, 404);

        $organizationId = $connection->organization_id;
        $provider = (string) $connection->provider;
        $connection->delete();

        Log::channel('integrations')->notice('Marketing platform connection removed.', [
            'organization_id' => $organizationId,
            'provider' => $provider,
            'connection_id' => $connectionId,
            'actor_id' => $request->user()->id,
        ]);

        return back()->with('success', $definition['name'].' connection removed. Revoke the credentials at the provider if they should no longer be usable.');
    }

    /** Short, secret-free verification failure text stored with the connection and shown in the connector list. */
    private function searchConsoleFailureSummary(ConnectionException|ProviderRequestException $exception): string
    {
        if (! $exception instanceof ProviderRequestException) {
            return 'Google Search Console could not be reached.';
        }

        return 'Google Search Console '.$exception->operation.' failed'
            .($exception->httpStatus ? ' (HTTP '.$exception->httpStatus.')' : '')
            .'.';
    }

    /** Resolve one organization marketing platform connection and enforce the category permission. */
    private function marketingPlatformConnection(Request $request, int $connectionId, bool $manage = false): MarketingPlatformConnection
    {
        $this->authorizeUser($request, 'integrations.view');
        $connection = MarketingPlatformConnection::query()
            ->where('organization_id', $request->user()->active_organization_id)
            ->findOrFail($connectionId);
        $definition = MarketingPlatformCatalog::definition((string) $connection->provider);
        abort_unless($definition, 404);
        $this->authorizeCategory($request, $definition['category'], $manage);

        return $connection;
    }

    /** @param array<string, mixed> $definition */
    private function marketingPlatformRules(array $definition, bool $includeIdentifier, bool $includeProvider): array
    {
        $format = (string) $definition['identifier']['format'];
        $rules = ['label' => ['nullable', 'string', 'max:120']];

        if ($includeProvider) {
            $rules['provider'] = ['required', Rule::in(array_keys(MarketingPlatformCatalog::PROVIDERS))];
        }
        if ($includeIdentifier) {
            $rules['account_identifier'] = ['required', 'string', 'max:190', function (string $attribute, mixed $value, \Closure $fail) use ($definition, $format) {
                if (! MarketingPlatformCatalog::identifierMatches($format, trim((string) $value))) {
                    $fail('Enter a valid '.$definition['identifier']['label'].'. '.$definition['identifier']['help']);
                }
            }];
        }
        foreach ($definition['fields'] as $field => $config) {
            $required = $includeIdentifier && ($config['required'] ?? false);
            $rules['credentials.'.$field] = [$required ? 'required' : 'nullable', 'string', 'max:2000'];
        }

        return $rules;
    }

    /**
     * Keep only the catalog fields for this provider and never overwrite a saved value with a blank.
     *
     * @param  array<string, mixed>  $definition
     * @param  array<string, mixed>  $input
     * @param  array<string, string>  $existing
     * @return array<string, string>
     */
    private function marketingPlatformCredentials(array $definition, array $input, array $existing = []): array
    {
        $credentials = $existing;
        foreach (array_keys($definition['fields']) as $field) {
            $value = $input[$field] ?? null;
            if (is_string($value) && trim($value) !== '') {
                $credentials[$field] = trim($value);
            }
        }

        return $credentials;
    }

    /** Short, secret-free failure text for a marketing platform access check. */
    private function marketingPlatformFailureSummary(string $provider, ConnectionException|ProviderRequestException $exception): string
    {
        return MarketingPlatformCatalog::failureSummary($provider, $exception);
    }

    public function hubSpotAppUpdate(Request $request)
    {
        $this->authorizeUser($request, 'integrations.manage');
        abort_unless($request->user()->isSuperAdmin(), 403);
        $data = $request->validate([
            'client_id' => ['required', 'string', 'max:255'],
            'client_secret' => ['nullable', 'string', 'max:500'],
        ]);
        $settings = HubSpotAppSettings::query()->find(1);
        if (! $settings && blank($data['client_secret'] ?? null)) {
            return back()->withErrors(['client_secret' => 'Enter the HubSpot OAuth client secret to configure the application.']);
        }

        $settings ??= new HubSpotAppSettings(['id' => 1]);
        $settings->client_id = $data['client_id'];
        if (filled($data['client_secret'] ?? null)) {
            $settings->client_secret = $data['client_secret'];
        }
        $settings->save();
        Log::channel('integrations')->notice('HubSpot OAuth application settings updated.', ['actor_id' => $request->user()->id]);

        return back()->with('success', 'HubSpot OAuth application settings saved.');
    }

    public function calendarAppUpdate(Request $request, string $provider)
    {
        $this->authorizeUser($request, 'integrations.manage');
        abort_unless($request->user()->isSuperAdmin(), 403);
        abort_unless(in_array($provider, ['google', 'microsoft'], true), 404);
        $data = $request->validate([
            'client_id' => ['required', 'string', 'max:255'],
            'client_secret' => ['nullable', 'string', 'max:500'],
        ]);
        $settings = CalendarSyncAppSetting::query()->where('provider', $provider)->first();
        if (! $settings && blank($data['client_secret'] ?? null)) {
            return back()->withErrors(['client_secret' => 'Enter the OAuth client secret to configure the application.']);
        }

        $settings ??= new CalendarSyncAppSetting(['provider' => $provider]);
        $settings->client_id = $data['client_id'];
        if (filled($data['client_secret'] ?? null)) {
            $settings->client_secret = $data['client_secret'];
        }
        $settings->save();
        Log::channel('integrations')->notice('External calendar OAuth application settings updated.', [
            'provider' => $provider,
            'actor_id' => $request->user()->id,
        ]);

        return back()->with('success', ucfirst($provider).' calendar OAuth application settings saved.');
    }

    public function microsoftGraphAppUpdate(Request $request)
    {
        $this->authorizeUser($request, 'integrations.manage');
        abort_unless($request->user()->isSuperAdmin(), 403);
        $data = $request->validate([
            'tenant_id' => ['required', 'string', 'max:255'],
            'client_id' => ['required', 'string', 'max:255'],
            'client_secret' => ['nullable', 'string', 'max:500'],
        ]);
        $settings = MicrosoftGraphAppSetting::query()->first();
        $legacySecret = config('knowledge.legacy_graph_client_secret');
        if (! $settings && blank($data['client_secret'] ?? null) && blank($legacySecret)) {
            return back()->withErrors(['client_secret' => 'Enter the Microsoft Graph application client secret.']);
        }

        $settings ??= new MicrosoftGraphAppSetting;
        $settings->tenant_id = $data['tenant_id'];
        $settings->client_id = $data['client_id'];
        if (filled($data['client_secret'] ?? null)) {
            $settings->client_secret = $data['client_secret'];
        } elseif (! $settings->exists) {
            $settings->client_secret = $legacySecret;
        }
        $settings->save();
        Log::channel('integrations')->notice('Microsoft Graph SharePoint application settings updated.', [
            'actor_id' => $request->user()->id,
        ]);

        return back()->with('success', 'Microsoft Graph SharePoint application settings saved encrypted.');
    }

    public function hubSpotOAuthStart(Request $request)
    {
        $this->authorizeCategory($request, 'crm_import');
        $appSettings = HubSpotAppSettings::query()->find(1);
        abort_unless(filled($appSettings?->client_id) && filled($appSettings?->client_secret), 422, 'Configure the HubSpot OAuth application before connecting.');

        $state = Str::random(48);
        $request->session()->put('integrations.hubspot.oauth', [
            'state' => $state,
            'organization_id' => (int) $request->user()->active_organization_id,
            'user_id' => (int) $request->user()->id,
        ]);
        $query = http_build_query([
            'client_id' => $appSettings->client_id,
            'redirect_uri' => route('integrations.hubspot.callback'),
            'scope' => 'oauth crm.objects.contacts.read',
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);

        return redirect('https://app.hubspot.com/oauth/authorize?'.$query);
    }

    public function hubSpotOAuthCallback(Request $request)
    {
        $this->authorizeCategory($request, 'crm_import');
        $data = $request->validate([
            'state' => ['required', 'string', 'max:128'],
            'code' => ['nullable', 'string', 'max:2048'],
            'error' => ['nullable', 'string', 'max:100'],
        ]);
        $oauthState = $request->session()->pull('integrations.hubspot.oauth');
        abort_unless(
            is_array($oauthState)
                && is_string($oauthState['state'] ?? null)
                && hash_equals($oauthState['state'], $data['state'])
                && (int) ($oauthState['organization_id'] ?? 0) === (int) $request->user()->active_organization_id
                && (int) ($oauthState['user_id'] ?? 0) === (int) $request->user()->id,
            403,
            'The HubSpot authorization state is invalid or expired.'
        );
        if (filled($data['error'] ?? null) || blank($data['code'] ?? null)) {
            return to_route('integrations.sections', ['section' => 'connectors'])->with('warning', 'HubSpot access was not granted.');
        }

        $appSettings = HubSpotAppSettings::query()->findOrFail(1);
        try {
            $response = Http::asForm()
                ->connectTimeout(5)
                ->timeout(15)
                ->withOptions(['allow_redirects' => false])
                ->post('https://api.hubapi.com/oauth/v3/token', [
                    'client_id' => $appSettings->client_id,
                    'client_secret' => $appSettings->client_secret,
                    'code' => $data['code'],
                    'grant_type' => 'authorization_code',
                    'redirect_uri' => route('integrations.hubspot.callback'),
                ]);
        } catch (ConnectionException $exception) {
            return $this->providerFailure($request, 'HubSpot', 'authorization', $exception);
        }

        $scopes = $response->json('scopes', []);
        if (! $response->successful()) {
            return $this->providerFailure($request, 'HubSpot', 'authorization', new ProviderRequestException('HubSpot', 'authorization', $response->status()));
        }
        if (! is_string($response->json('refresh_token'))
            || $response->json('refresh_token') === ''
            || ! is_array($scopes)
            || ! in_array('crm.objects.contacts.read', $scopes, true)
        ) {
            return $this->providerFailure($request, 'HubSpot', 'authorization', new ProviderRequestException('HubSpot', 'authorization'));
        }

        $portalId = $response->json('hub_id');
        if ((! is_string($portalId) && ! is_int($portalId)) || ! preg_match('/^\d{1,32}$/D', (string) $portalId)) {
            return $this->providerFailure($request, 'HubSpot', 'authorization', new ProviderRequestException('HubSpot', 'account identity'));
        }
        $org = (int) $request->user()->active_organization_id;
        $portalId = (string) $portalId;
        $connection = HubSpotConnection::query()->firstOrNew([
            'organization_id' => $org,
            'portal_id' => $portalId,
        ]);
        $connection->forceFill([
            'portal_id' => $portalId,
            'refresh_token' => $response->json('refresh_token'),
            'connected_at' => now(),
        ])->save();
        Log::channel('integrations')->notice('HubSpot account connected.', ['organization_id' => $org, 'portal_id' => $portalId, 'actor_id' => $request->user()->id]);

        return to_route('integrations.sections', ['section' => 'connectors'])->with('success', 'HubSpot connected with read-only contact access.');
    }

    public function hubSpotImport(Request $request, int $connectionId, HubSpotContactImporter $importer, LeadService $leadService, ProviderLeadCapture $capture)
    {
        $this->authorizeCategory($request, 'crm_import');
        abort_unless($request->user()->isSuperAdmin() || $request->user()->can('leads.create'), 403);
        if (! app(Modules::class)->enabled('crm')) {
            return back()->withErrors(['hubspot_import' => 'Enable the CRM module before importing contacts.']);
        }
        $org = (int) $request->user()->active_organization_id;
        $appSettings = HubSpotAppSettings::query()->findOrFail(1);
        $connection = HubSpotConnection::query()->where('organization_id', $org)->findOrFail($connectionId);
        $data = $request->validate(['restart' => ['nullable', 'boolean']]);
        abort_unless($connection->is_active, 422, 'This HubSpot connection is disabled. Enable it in Integration & API Management before importing contacts.');
        abort_unless(filled($connection->refresh_token), 422, 'Connect HubSpot before importing contacts.');
        if (CustomField::query()->where('record_type', 'lead')->where('is_active', true)->where('is_required', true)->exists()) {
            return back()->withErrors(['hubspot_import' => 'HubSpot import does not map required custom CRM lead fields. Configure those fields before importing.']);
        }

        try {
            $result = $importer->import($appSettings, $connection, $request->user(), $leadService, $capture, (bool) ($data['restart'] ?? false));
        } catch (ConnectionException|ProviderRequestException $exception) {
            return $this->providerFailure($request, 'HubSpot', 'contact import', $exception);
        }

        Log::channel('integrations')->info('HubSpot contact import completed.', ['organization_id' => $org, 'actor_id' => $request->user()->id, ...$result]);

        return back()->with('hubspot_import', $result)->with('success', 'HubSpot contact import batch completed.');
    }

    public function hubSpotDisconnect(Request $request, int $connectionId)
    {
        $this->authorizeCategory($request, 'crm_import');
        HubSpotConnection::query()->where('organization_id', $request->user()->active_organization_id)->findOrFail($connectionId)->delete();

        return back()->with('success', 'This HubSpot account connection was removed. Revoke the ERP app in HubSpot to revoke provider access as well.');
    }

    public function health(Request $request, Entra $entra)
    {
        $this->authorizeUser($request, 'integrations.health.check');
        $org = (int) $request->user()->active_organization_id;
        $data = $request->validate(['provider' => ['required', Rule::in(self::HEALTH_PROVIDERS)], 'registry_id' => ['nullable', 'integer'], 'pbx_profile_id' => ['nullable', 'integer']]);
        $registry = null;
        if (! empty($data['registry_id'])) {
            $registry = DB::table('integration_registry')->where('organization_id', $org)->where('id', $data['registry_id'])->first();
            abort_unless($registry && $registry->provider === $data['provider'], 404);
        }
        $correlationId = (string) Str::uuid();
        $started = microtime(true);
        $httpStatus = null;
        try {
            [$outcome, $summary, $httpStatus] = $this->probe($data['provider'], $data['pbx_profile_id'] ?? null, $org, $entra);
        } catch (Throwable $exception) {
            $outcome = 'unavailable';
            $summary = 'The connectivity check failed. Review the server log using correlation ID '.$correlationId.'.';
            Log::channel('integrations')->warning('Integration health probe failed.', ['provider' => $data['provider'], 'organization_id' => $org, 'correlation_id' => $correlationId, 'exception' => $exception::class]);
        }
        $latency = (int) round((microtime(true) - $started) * 1000);
        DB::table('integration_health_logs')->insert(['organization_id' => $org, 'registry_id' => $registry?->id, 'provider' => $data['provider'], 'correlation_id' => $correlationId, 'outcome' => $outcome, 'http_status' => $httpStatus, 'latency_ms' => $latency, 'summary' => $summary, 'checked_by' => $request->user()->id, 'checked_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        Log::channel('integrations')->info('Integration health probe completed.', ['provider' => $data['provider'], 'organization_id' => $org, 'correlation_id' => $correlationId, 'outcome' => $outcome, 'http_status' => $httpStatus, 'latency_ms' => $latency]);

        return back()->with($outcome === 'available' ? 'success' : 'warning', $summary.' Correlation ID: '.$correlationId);
    }

    private function probe(string $provider, ?int $pbxProfileId, int $org, Entra $entra): array
    {
        if ($provider === 'facebook_lead_ads') {
            $settings = FacebookLeadSettings::query()->find(1);
            if (! filled($settings?->app_secret) || ! filled($settings?->webhook_verify_token)) {
                return ['configuration_missing', 'Administrator Meta app credentials are not configured in Social Media Settings.', null];
            }

            $page = FacebookLeadPage::query()->where('organization_id', $org)->where('is_active', true)->orderBy('id')->first();
            if (! $page || ! filled($page->access_token)) {
                return ['configuration_missing', 'No active Facebook Page access credential is configured for this organization.', null];
            }

            $version = (string) $settings->graph_api_version;
            if (preg_match('/^v\d+\.\d+$/D', $version) !== 1) {
                return ['configuration_missing', 'The configured Facebook Graph API version is invalid.', null];
            }

            $response = Http::acceptJson()
                ->withToken($page->access_token)
                ->connectTimeout(5)
                ->timeout(10)
                ->withOptions(['allow_redirects' => false])
                ->get("https://graph.facebook.com/{$version}/me", ['fields' => 'id,name']);

            return $response->successful()
                ? ['available', 'Meta accepted the configured Page access credential. This check does not verify lead retrieval permissions or webhook delivery.', $response->status()]
                : ['unavailable', 'Meta Graph API returned HTTP '.$response->status().'. Check the Page credential and app permissions.', $response->status()];
        }

        if ($provider === 'vitalpbx') {
            $base = (string) config('vitalpbx.base_url');
            $key = (string) config('vitalpbx.api_key');
            $tenant = config('vitalpbx.tenant');
            if ($pbxProfileId) {
                $profile = PbxConnection::where('organization_id', $org)->whereKey($pbxProfileId)->where('driver', 'vitalpbx')->firstOrFail();
                $base = $profile->base_url;
                $key = $profile->api_token;
                $tenant = $profile->settings['tenant'] ?? $tenant;
            }
            if (! $base || ! $key || parse_url($base, PHP_URL_SCHEME) !== 'https') {
                return ['configuration_missing', 'Set a valid HTTPS VitalPBX endpoint and API key in .env or select a configured PBX profile.', null];
            }
            $http = Http::acceptJson()->withHeader('app-key', $key)->connectTimeout(5)->timeout((int) config('vitalpbx.timeout'));
            if ($tenant) {
                $http = $http->withHeader('tenant', $tenant);
            }
            $response = $http->withOptions(['allow_redirects' => false])->get(rtrim($base, '/').'/api/v2/tenants');

            return $response->successful() ? ['available', 'VitalPBX API responded successfully over HTTPS.', $response->status()] : ['unavailable', 'VitalPBX returned HTTP '.$response->status().'. Check the API key, tenant and access rules.', $response->status()];
        }
        if ($provider === 'txtconnect') {
            $base = (string) config('services.txtconnect.base_url');
            if (! filled(config('services.txtconnect.key')) || ! filled(config('services.txtconnect.sender')) || parse_url($base, PHP_URL_SCHEME) !== 'https') {
                return ['configuration_missing', 'TXTConnect HTTPS endpoint, API key and approved sender are not all configured.', null];
            }
            $response = Http::acceptJson()->connectTimeout(5)->timeout((int) config('services.txtconnect.timeout'))->withOptions(['allow_redirects' => false])->get(rtrim($base, '/'));

            return $response->status() < 500 ? ['available', 'TXTConnect endpoint is reachable. The provider credentials and sender are not validated by this non-sending probe.', $response->status()] : ['unavailable', 'TXTConnect endpoint returned HTTP '.$response->status().'.', $response->status()];
        }
        if ($provider === 'microsoft365') {
            if (! $entra->ready()) {
                return ['configuration_missing', 'Microsoft Entra is disabled or its tenant, application, secret or callback configuration is incomplete.', null];
            }
            $tenant = config('identity.entra.tenant_id');
            $response = Http::acceptJson()->connectTimeout(5)->timeout(10)->withOptions(['allow_redirects' => false])->get('https://login.microsoftonline.com/'.$tenant.'/v2.0/.well-known/openid-configuration');

            return $response->successful() ? ['available', 'Microsoft identity discovery endpoint is reachable. This check does not perform sign-in or Graph access.', $response->status()] : ['unavailable', 'Microsoft identity discovery returned HTTP '.$response->status().'.', $response->status()];
        }
        if ($provider === 'qdrant') {
            $base = (string) config('knowledge.qdrant_url');
            if (! config('knowledge.semantic_enabled') || ! $base || parse_url($base, PHP_URL_SCHEME) !== 'https') {
                return ['configuration_missing', 'Semantic search is disabled or the Qdrant HTTPS URL is not configured.', null];
            }
            $http = Http::acceptJson()->connectTimeout(5)->timeout(10);
            if (filled(config('knowledge.qdrant_api_key'))) {
                $http = $http->withHeader('api-key', config('knowledge.qdrant_api_key'));
            }
            $response = $http->withOptions(['allow_redirects' => false])->get(rtrim($base, '/').'/collections');

            return $response->successful() ? ['available', 'Qdrant responded to an authenticated collections request.', $response->status()] : ['unavailable', 'Qdrant returned HTTP '.$response->status().'. Check the endpoint and key.', $response->status()];
        }
        if ($provider === 'ussd') {
            return ['configuration_missing', 'USSD Manager is a separately operated service. Register its approved HTTPS endpoint and check it through its own operator tools.', null];
        }

        return ['configuration_missing', 'Custom endpoints are recorded in the registry but are not contacted by this health check.', null];
    }

    private function socialConnectorSettings(Request $request, int $org): array
    {
        $facebookSettings = FacebookLeadSettings::query()->find(1);
        $facebookPages = FacebookLeadPage::query()->where('organization_id', $org)->orderBy('page_name')->get(['id', 'page_id', 'page_name', 'is_active']);
        $discovery = $request->session()->get('social.facebook_discovery_pages', []);
        $discoveryIsCurrent = ($discovery['organization_id'] ?? null) === $org
            && ($discovery['user_id'] ?? null) === (int) $request->user()->id;
        $facebookDiscoveredPages = collect($discoveryIsCurrent ? ($discovery['pages'] ?? []) : [])
            ->map(fn ($page) => ['page_id' => $page['page_id'], 'page_name' => $page['page_name']])
            ->reject(fn ($page) => FacebookLeadPage::query()->where('page_id', $page['page_id'])->exists())
            ->values();
        $googleAdsSettings = GoogleAdsLeadSettings::query()->where('organization_id', $org)->orderBy('name')->get();
        $whatsappNumbers = WhatsAppBusinessNumber::query()->where('organization_id', $org)->orderBy('display_phone_number')->get();
        $linkedinAppSettings = LinkedInLeadAppSettings::query()->find(1);
        $linkedinSettings = LinkedInLeadSettings::query()->where('organization_id', $org)->orderBy('owner_urn')->get();
        $snapchatSettings = SnapchatLeadSettings::query()->where('organization_id', $org)->orderBy('ad_account_id')->orderBy('form_name')->get();

        return [
            'facebookSettings' => $facebookSettings,
            'facebookAppId' => $facebookSettings?->app_id,
            'facebookAppConfigured' => filled($facebookSettings?->app_secret),
            'facebookVerifyConfigured' => filled($facebookSettings?->webhook_verify_token),
            'facebookGraphApiVersion' => $facebookSettings?->graph_api_version ?? 'v25.0',
            'facebookPages' => $facebookPages,
            'facebookDiscoveredPages' => $facebookDiscoveredPages,
            'facebookWebhookUrl' => route('api.webhooks.facebook.leads.verify'),
            'facebookOAuthRedirectUri' => route('social.settings.facebook-pages.oauth-callback'),
            'facebookCanConnect' => filled($facebookSettings?->app_id) && filled($facebookSettings?->app_secret),
            'canManageFacebookApp' => $request->user()->isSuperAdmin(),
            'googleAdsSettings' => $googleAdsSettings,
            'whatsappNumbers' => $whatsappNumbers,
            'whatsappWebhookUrl' => route('api.webhooks.whatsapp.leads.verify'),
            'linkedinAppConfigured' => filled($linkedinAppSettings?->app_secret),
            'linkedinSettings' => $linkedinSettings,
            'canManageLinkedInApp' => $request->user()->isSuperAdmin(),
            'snapchatSettings' => $snapchatSettings,
        ];
    }

    private function providerStatus(
        Entra $entra,
        int $org,
        ?MicrosoftGraphAppSetting $microsoftGraphAppSettings,
        bool $legacyGraphConfigured
    ): array {
        $pbx = PbxConnection::where('organization_id', $org)->where('driver', 'vitalpbx')->count();
        $facebookSettings = FacebookLeadSettings::query()->find(1);
        $facebookPageRows = FacebookLeadPage::query()->where('organization_id', $org)->get(['id', 'is_active']);
        $facebookPages = $facebookPageRows->where('is_active', true)->count();
        $facebookPagesDisabled = $facebookPageRows->where('is_active', false)->count();
        $facebookConfigured = filled($facebookSettings?->app_secret)
            && filled($facebookSettings?->webhook_verify_token)
            && $facebookPages > 0;
        $googleAdsRows = GoogleAdsLeadSettings::query()->where('organization_id', $org)->get(['id', 'is_active']);
        $googleAdsCount = $googleAdsRows->where('is_active', true)->count();
        $googleAdsDisabledCount = $googleAdsRows->where('is_active', false)->count();
        $whatsappNumberRows = WhatsAppBusinessNumber::query()->where('organization_id', $org)->get(['id', 'is_active']);
        $whatsappNumbers = $whatsappNumberRows->where('is_active', true)->count();
        $whatsappNumbersDisabled = $whatsappNumberRows->where('is_active', false)->count();
        $whatsappConfigured = filled($facebookSettings?->app_secret)
            && filled($facebookSettings?->webhook_verify_token)
            && $whatsappNumbers > 0;
        $linkedinSettings = LinkedInLeadSettings::query()->where('organization_id', $org)->get();
        $linkedinActive = $linkedinSettings->where('is_active', true);
        $linkedinDisabledCount = $linkedinSettings->count() - $linkedinActive->count();
        $linkedinAppSettings = LinkedInLeadAppSettings::query()->find(1);
        $snapchatSettings = SnapchatLeadSettings::query()->where('organization_id', $org)->get();
        $snapchatActive = $snapchatSettings->where('is_active', true);
        $snapchatDisabledCount = $snapchatSettings->count() - $snapchatActive->count();
        $googleAnalyticsAppSettings = GoogleAnalyticsAppSettings::query()->find(1);
        $googleAnalyticsConnections = GoogleAnalyticsConnection::query()->where('organization_id', $org)->get();
        $googleAnalyticsActive = $googleAnalyticsConnections->where('is_active', true);
        $googleAnalyticsDisabledCount = $googleAnalyticsConnections->count() - $googleAnalyticsActive->count();
        $googleSearchConsoleSites = GoogleSearchConsoleSite::query()->where('organization_id', $org)->get();
        $googleSearchConsoleActive = $googleSearchConsoleSites->where('is_active', true);
        $googleSearchConsoleDisabledCount = $googleSearchConsoleSites->count() - $googleSearchConsoleActive->count();
        $marketingConnections = MarketingPlatformConnection::query()
            ->where('organization_id', $org)
            ->get(['id', 'provider', 'is_active']);
        $hubSpotAppSettings = HubSpotAppSettings::query()->find(1);
        $hubSpotConnections = HubSpotConnection::query()->where('organization_id', $org)->whereNotNull('refresh_token')->get();
        $hubSpotActive = $hubSpotConnections->where('is_active', true);
        $hubSpotDisabledCount = $hubSpotConnections->count() - $hubSpotActive->count();
        $googleCalendarApp = CalendarSyncAppSetting::query()->where('provider', 'google')->first();
        $microsoftCalendarApp = CalendarSyncAppSetting::query()->where('provider', 'microsoft')->first();
        $googleCalendarConnections = CalendarSyncConnection::query()->where('organization_id', $org)->where('provider', 'google')->count();
        $microsoftCalendarConnections = CalendarSyncConnection::query()->where('organization_id', $org)->where('provider', 'microsoft')->count();
        $sharePointAppConfigured = filled($microsoftGraphAppSettings?->tenant_id)
            && filled($microsoftGraphAppSettings?->client_id)
            && filled($microsoftGraphAppSettings?->client_secret);
        $sharePointConfigured = $sharePointAppConfigured || $legacyGraphConfigured;

        $rows = [
            ['category' => 'platform_api', 'key' => 'vitalpbx', 'name' => 'VitalPBX', 'configured' => (bool) (config('vitalpbx.api_key') && config('vitalpbx.base_url')) || $pbx > 0, 'source' => $pbx ? 'Contact Centre profiles / VITALPBX_API_*' : '.env · VITALPBX_API_*', 'note' => $pbx.' organization PBX profile(s). Health check is a read-only tenants request.'],
            ['category' => 'platform_api', 'key' => 'txtconnect', 'name' => 'TXTConnect', 'configured' => (bool) (config('services.txtconnect.key') && config('services.txtconnect.sender')), 'source' => '.env · TXTCONNECT_*', 'note' => 'SMS sends and provider responses are handled by Module 09. Health probe sends no SMS.'],
            ['category' => 'platform_api', 'key' => 'microsoft365', 'name' => 'Microsoft 365 / Entra', 'configured' => $entra->ready(), 'source' => '.env · ENTRA_*', 'note' => 'Microsoft Entra sign-in configuration. SharePoint Graph settings are managed separately below.'],
            ['category' => 'platform_api', 'key' => 'sharepoint', 'name' => 'SharePoint / Microsoft Graph', 'configured' => $sharePointConfigured, 'source' => $sharePointAppConfigured ? 'Integration & API Management · encrypted app settings' : ($legacyGraphConfigured ? 'Legacy server environment · move settings into Integration & API Management' : 'Integration & API Management'), 'note' => 'App-only, read-only SharePoint access for Knowledge Bank. Grant the app read access only to the intended SharePoint site.'],
            ['category' => 'platform_api', 'key' => 'qdrant', 'name' => 'Qdrant', 'configured' => (bool) (config('knowledge.semantic_enabled') && config('knowledge.qdrant_url')), 'source' => '.env · KNOWLEDGE_QDRANT_*', 'note' => 'Semantic indexing is managed by Module 18. Health check reads collection metadata.'],
            ['category' => 'lead_capture', 'key' => 'facebook_lead_ads', 'name' => 'Facebook Lead Ads', 'configured' => (bool) $facebookConfigured, 'source' => 'Integration & API Management · encrypted app credentials', 'note' => $facebookPages.' active Page mapping(s) for this organization'.($facebookPagesDisabled ? ' · '.$facebookPagesDisabled.' disabled' : '').'. The status check validates a Page credential; it does not fetch leads.'],
            ['category' => 'lead_capture', 'key' => 'google_ads_lead_forms', 'name' => 'Google Ads Lead Forms', 'configured' => $googleAdsCount > 0, 'source' => 'Integration & API Management · organization webhook keys', 'note' => $googleAdsCount.' active webhook connection(s)'.($googleAdsDisabledCount ? ' · '.$googleAdsDisabledCount.' disabled' : '').'. Test payloads are acknowledged without creating leads.'],
            ['category' => 'lead_capture', 'key' => 'whatsapp_business', 'name' => 'WhatsApp Business', 'configured' => (bool) $whatsappConfigured, 'source' => 'Integration & API Management · Meta webhook and organization number mappings', 'note' => $whatsappNumbers.' active number(s) mapped'.($whatsappNumbersDisabled ? ' · '.$whatsappNumbersDisabled.' disabled' : '').'. First inbound messages create one CRM lead per contact and number.'],
            ['category' => 'lead_capture', 'key' => 'linkedin_lead_gen', 'name' => 'LinkedIn Lead Gen Forms', 'configured' => (bool) (filled($linkedinAppSettings?->app_secret) && $linkedinActive->contains(fn ($connection) => filled($connection->access_token) && filled($connection->subscription_id))), 'source' => 'Integration & API Management · encrypted app secret and organization account tokens', 'note' => $linkedinActive->count().' active sponsored account connection(s)'.($linkedinDisabledCount ? ' · '.$linkedinDisabledCount.' disabled' : '').'.'],
            ['category' => 'lead_capture', 'key' => 'snapchat_lead_ads', 'name' => 'Snapchat Lead Ads', 'configured' => $snapchatActive->contains(fn ($connection) => filled($connection->integration_id) && filled($connection->webhook_secret)), 'source' => 'Integration & API Management · encrypted organization account credentials', 'note' => $snapchatActive->count().' active form connection(s)'.($snapchatDisabledCount ? ' · '.$snapchatDisabledCount.' disabled' : '').'.'],
            ['category' => 'analytics', 'key' => 'google_analytics', 'name' => 'Google Analytics 4', 'configured' => (bool) (filled($googleAnalyticsAppSettings?->client_id) && filled($googleAnalyticsAppSettings?->client_secret) && $googleAnalyticsActive->contains(fn ($connection) => filled($connection->refresh_token))), 'source' => 'Integrations · encrypted OAuth credentials', 'note' => $googleAnalyticsActive->count().' active GA4 property connection(s)'.($googleAnalyticsDisabledCount ? ' · '.$googleAnalyticsDisabledCount.' disabled' : '').' · read-only reports for the last 28 complete days.'],
            ['category' => 'analytics', 'key' => 'google_search_console', 'name' => 'Google Search Console', 'configured' => (bool) (filled($googleAnalyticsAppSettings?->client_id) && filled($googleAnalyticsAppSettings?->client_secret) && $googleSearchConsoleActive->contains(fn ($site) => filled($site->refresh_token))), 'source' => 'Integrations · shared encrypted Google OAuth application', 'note' => $googleSearchConsoleActive->count().' active Search Console property connection(s)'.($googleSearchConsoleDisabledCount ? ' · '.$googleSearchConsoleDisabledCount.' disabled' : '').' · read-only search performance, sitemap listing and on-demand URL inspection with the webmasters.readonly scope.'],
            ['category' => 'crm_import', 'key' => 'hubspot', 'name' => 'HubSpot CRM', 'configured' => (bool) (filled($hubSpotAppSettings?->client_id) && filled($hubSpotAppSettings?->client_secret) && $hubSpotActive->isNotEmpty()), 'source' => 'Integrations · encrypted OAuth credentials', 'note' => $hubSpotActive->count().' active HubSpot account connection(s)'.($hubSpotDisabledCount ? ' · '.$hubSpotDisabledCount.' disabled' : '').' · manual, read-only contact import into ERP leads.'],
            ['category' => 'platform_api', 'key' => 'google_calendar', 'name' => 'Google Calendar', 'configured' => (bool) (filled($googleCalendarApp?->client_id) && filled($googleCalendarApp?->client_secret)), 'source' => 'Integration & API Management · encrypted OAuth application', 'note' => $googleCalendarConnections.' user connection(s) for this organization. User-authorized two-way personal event sync and one-way task/approval deadlines.'],
            ['category' => 'platform_api', 'key' => 'microsoft_calendar', 'name' => 'Outlook Calendar', 'configured' => (bool) (filled($microsoftCalendarApp?->client_id) && filled($microsoftCalendarApp?->client_secret)), 'source' => 'Integration & API Management · encrypted OAuth application', 'note' => $microsoftCalendarConnections.' user connection(s) for this organization. User-authorized two-way personal event sync and one-way task/approval deadlines.'],
            ['category' => 'platform_api', 'key' => 'ussd', 'name' => 'USSD Manager', 'configured' => false, 'source' => 'Separate USSD Manager', 'note' => 'No request payloads or secrets are sent by this ERP.'],
            ['category' => 'platform_api', 'key' => 'custom', 'name' => 'Custom API / Webhook', 'configured' => false, 'source' => 'Organization registry', 'note' => 'Registry entries are descriptive; arbitrary URLs are never probed.'],
        ];

        foreach (MarketingPlatformCatalog::PROVIDERS as $providerKey => $definition) {
            $providerRows = $marketingConnections->where('provider', $providerKey);
            $active = $providerRows->where('is_active', true)->count();
            $disabled = $providerRows->count() - $active;
            $rows[] = [
                'category' => $definition['category'],
                'key' => $providerKey,
                'name' => $definition['name'],
                'configured' => $active > 0,
                'source' => 'Integrations · encrypted provider credentials',
                'note' => $active.' active connection(s)'.($disabled ? ' · '.$disabled.' disabled' : '').' · '.$definition['retrieves'].'. Read-only access check; nothing is written to '.$definition['name'].'.',
            ];
        }

        return $rows;
    }

    private function providerFailure(
        Request $request,
        string $provider,
        string $operation,
        ConnectionException|ProviderRequestException $exception
    ): RedirectResponse {
        $correlationId = (string) Str::uuid();
        $httpStatus = $exception instanceof ProviderRequestException ? $exception->httpStatus : null;
        Log::channel('integrations')->warning('Integration provider request failed.', [
            'provider' => $provider,
            'operation' => $operation,
            'organization_id' => $request->user()->active_organization_id,
            'actor_id' => $request->user()->id,
            'correlation_id' => $correlationId,
            'http_status' => $httpStatus,
            'exception' => $exception::class,
        ]);
        $status = $httpStatus ? ' (HTTP '.$httpStatus.')' : '';

        return back()->withErrors([
            strtolower(str_replace(' ', '_', $provider)) => $provider.' '.$operation.' failed'.$status.'. Check the provider app permissions and try again. Reference: '.$correlationId,
        ]);
    }

    private function authorizeUser(Request $request, string $permission): void
    {
        abort_unless(app(Modules::class)->enabled('integrations'), 404);
        $user = $request->user();
        $categoryPermissions = collect(array_keys(ConnectorAccess::CATEGORIES))
            ->flatMap(fn ($category) => ["integrations.category.{$category}.view", "integrations.category.{$category}.manage"])
            ->all();
        $permitted = $user && ($permission === 'integrations.view'
            ? $user->canAny(['integrations.view', 'integrations.manage', 'integrations.tokens.manage', 'integrations.health.check', 'social.settings.manage', ...$categoryPermissions])
            : $user->can($permission));
        abort_unless($user && ($user->isSuperAdmin() || $permitted), 403);
        abort_unless($user->active_organization_id && $user->canAccessOrganization((int) $user->active_organization_id), 403);
    }

    private function authorizeCategory(Request $request, string $category, bool $manage = true): void
    {
        $this->authorizeUser($request, 'integrations.view');
        $access = $this->categoryAccess($request->user())[$category] ?? null;
        abort_unless(
            isset(ConnectorAccess::CATEGORIES[$category], $access)
                && $access[$manage ? 'manage' : 'view'],
            403
        );
    }

    private function authorizeTokenManagement(Request $request): void
    {
        $this->authorizeUser($request, 'integrations.view');
        abort_unless(
            $request->user()->isSuperAdmin()
                || $request->user()->canAny(['integrations.tokens.manage', 'integrations.category.platform_api.manage']),
            403
        );
    }

    /** Category view/manage access resolved by the shared connector permission rules. */
    private function categoryAccess(User $user): array
    {
        return ConnectorAccess::map($user);
    }
}
