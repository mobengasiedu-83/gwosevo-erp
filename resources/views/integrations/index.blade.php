<x-layouts.app>
<div class="mb-6"><p class="text-sm text-slate-500">Cross-functional / Module 21</p><h1 class="text-3xl font-bold">{{ $pageTitle }}</h1><p class="mt-1 text-slate-600">{{ $pageDescription }}</p></div>

@if($section === 'api-tokens' && session('new_api_token'))<section class="mb-5 rounded-xl border border-amber-300 bg-amber-50 p-5 text-amber-950"><h2 class="font-semibold">Copy this API token now</h2><p class="mt-1 text-sm">It is shown once. Store it in the calling service's secret manager; do not paste it into source code or tickets.</p><code class="mt-3 block break-all rounded bg-white p-3 text-sm">{{ session('new_api_token') }}</code></section>@endif

@if(in_array($section, ['status', 'connectors'], true))
<section aria-label="Connector status and settings">
<h2 class="mb-3 text-xl font-semibold">{{ $section === 'status' ? 'Connector status' : 'Configure connectors' }}</h2>
@foreach($connectorCategories as $categoryKey => $categoryName)
@php($categoryProviders = $providers->where('category', $categoryKey))
@if($categoryAccess[$categoryKey]['view'] && $categoryProviders->isNotEmpty())
<section class="mb-7" aria-labelledby="connector-category-{{ $categoryKey }}">
<h2 id="connector-category-{{ $categoryKey }}" class="mb-3 text-xl font-semibold">{{ $categoryName }}</h2>
<div class="integration-provider-grid grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
@foreach($categoryProviders as $provider)
<article class="integration-provider-card rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><div class="integration-provider-heading flex items-start justify-between gap-2"><div><h3 class="text-lg font-semibold">{{ $provider['name'] }}</h3><p class="mt-1 text-xs text-slate-500">{{ $provider['source'] }}</p></div><span class="rounded-full px-3 py-1 text-xs font-semibold {{ $provider['configured'] ? 'bg-emerald-50 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">{{ $provider['configured'] ? 'Configured' : 'Not configured' }}</span></div><p class="integration-provider-note my-4 min-h-10 text-sm text-slate-600">{{ $provider['note'] }}</p>
@if($section === 'connectors')
<div class="integration-provider-actions">
@if($canCheck && in_array($provider['key'], ['vitalpbx','txtconnect','microsoft365','qdrant','ussd','custom','facebook_lead_ads'], true))<form method="POST" action="{{ route('integrations.health') }}" class="integration-health-form">@csrf<input type="hidden" name="provider" value="{{ $provider['key'] }}">@if($provider['key']==='vitalpbx' && $pbxProfiles->isNotEmpty())<label>PBX profile<select name="pbx_profile_id"><option value="">Use .env configuration</option>@foreach($pbxProfiles as $profile)<option value="{{ $profile->id }}">{{ $profile->name }}</option>@endforeach</select></label>@endif<button class="workspace-action">Check status</button></form>@endif
<div class="integration-provider-config">
@if($provider['key'] === 'facebook_lead_ads' && $canViewSocial)<button type="button" class="workspace-action" data-connector-open="facebook-connector-dialog" aria-haspopup="dialog">{{ $canConfigureSocial ? 'Configure Facebook' : 'View Facebook' }}</button>@endif
@if($provider['key'] === 'google_ads_lead_forms' && $canViewSocial)<button type="button" class="workspace-action" data-connector-open="google-ads-connector-dialog" aria-haspopup="dialog">{{ $canConfigureSocial ? 'Configure Google Ads' : 'View Google Ads' }}</button>@endif
@if($provider['key'] === 'whatsapp_business' && $canViewSocial)<button type="button" class="workspace-action" data-connector-open="whatsapp-connector-dialog" aria-haspopup="dialog">{{ $canConfigureSocial ? 'Configure WhatsApp' : 'View WhatsApp' }}</button>@endif
@if($provider['key'] === 'linkedin_lead_gen' && $canViewSocial)<button type="button" class="workspace-action" data-connector-open="linkedin-connector-dialog" aria-haspopup="dialog">{{ $canConfigureSocial ? 'Configure LinkedIn' : 'View LinkedIn' }}</button>@endif
@if($provider['key'] === 'snapchat_lead_ads' && $canViewSocial)<button type="button" class="workspace-action" data-connector-open="snapchat-connector-dialog" aria-haspopup="dialog">{{ $canConfigureSocial ? 'Configure Snapchat' : 'View Snapchat' }}</button>@endif
@if($provider['key'] === 'google_analytics' && $canViewAnalytics)<button type="button" class="workspace-action" data-connector-open="google-analytics-dialog">{{ $canManageAnalytics ? 'Configure Google Analytics' : 'View Google Analytics' }}</button>@endif
@if($provider['key'] === 'google_search_console' && $canViewAnalytics)<button type="button" class="workspace-action" data-connector-open="google-search-console-dialog">{{ $canManageAnalytics ? 'Configure Search Console' : 'View Search Console' }}</button>@endif
@if($provider['key'] === 'hubspot' && $canViewHubSpot)<button type="button" class="workspace-action" data-connector-open="hubspot-dialog">{{ $canManageHubSpot ? 'Configure HubSpot' : 'View HubSpot' }}</button>@endif
@if(in_array($provider['key'], ['google_calendar', 'microsoft_calendar'], true) && $canViewPlatformApi)<button type="button" class="workspace-action" data-connector-open="calendar-sync-dialog">Calendar sync setup</button>@endif
@if($provider['key'] === 'sharepoint' && $canViewPlatformApi)<button type="button" class="workspace-action" data-connector-open="sharepoint-app-dialog">Configure SharePoint</button>@endif
@if($provider['category'] === 'seo_insights' && $canViewSeoInsights)<button type="button" class="workspace-action" data-connector-open="seo-insights-dialog" aria-haspopup="dialog">{{ $canManageSeoInsights ? 'Configure' : 'View' }} {{ $provider['name'] }}</button>@endif
@if($provider['category'] === 'advertising' && $canViewAdvertising)<button type="button" class="workspace-action" data-connector-open="advertising-dialog" aria-haspopup="dialog">{{ $canManageAdvertising ? 'Configure' : 'View' }} {{ $provider['name'] }}</button>@endif
@if($provider['category'] === 'analytics' && isset($marketingPlatformCatalog[$provider['key']]) && $canViewAnalytics)<button type="button" class="workspace-action" data-connector-open="analytics-platforms-dialog" aria-haspopup="dialog">{{ $canManageAnalytics ? 'Configure' : 'View' }} {{ $provider['name'] }}</button>@endif
@if($provider['category'] === 'social_analytics' && isset($marketingPlatformCatalog[$provider['key']]) && $canViewSocialAnalytics)<button type="button" class="workspace-action" data-connector-open="social-analytics-dialog" aria-haspopup="dialog">{{ $canManageSocialAnalytics ? 'Configure' : 'View' }} {{ $provider['name'] }}</button>@endif
</div>
</div>
@endif
</article>
@endforeach
</section>
@endif
@endforeach
</section>
@endif

@if($section === 'connectors' && $canViewPlatformApi)
<dialog id="calendar-sync-dialog" class="connector-dialog" data-connector-dialog aria-labelledby="calendar-sync-dialog-title">
    <div class="connector-dialog-panel">
        <header class="connector-dialog-header"><div><span class="connector-dialog-eyebrow">User-authorized event sync</span><h2 id="calendar-sync-dialog-title">External calendar applications</h2><p>Configure OAuth applications here. Each user connects their own account from My Calendar.</p></div><button type="button" class="connector-dialog-close workspace-action" data-connector-close aria-label="Close calendar sync settings">Close</button></header>
        <div class="connector-dialog-body">
            @foreach(['google' => ['Google Calendar', 'openid, email, profile, https://www.googleapis.com/auth/calendar.events'], 'microsoft' => ['Outlook / Microsoft 365', 'openid, profile, email, offline_access, User.Read, Calendars.ReadWrite']] as $provider => [$providerName, $scopes])
                @php($appSettings = $calendarAppSettings->get($provider))
                <section class="connector-section">
                    <h3>{{ $providerName }} OAuth application</h3>
                    @if($canManageProviderApps)
                    <form method="POST" action="{{ route('integrations.calendar.application.update', $provider) }}" class="stack-form">@csrf @method('PUT')
                        <label>OAuth client ID<input name="client_id" required maxlength="255" value="{{ old('client_id', $appSettings?->client_id) }}" autocomplete="off"></label>
                        <label>OAuth client secret<input type="password" name="client_secret" maxlength="500" autocomplete="new-password" placeholder="{{ $appSettings ? 'Saved — leave empty to keep current' : 'Enter client secret' }}"></label>
                        <p class="muted">The secret is encrypted and never shown again. Register this exact redirect URI and enable the required delegated scopes: {{ $scopes }}.</p>
                        <code class="break-all">{{ route('workspace.calendar.callback', $provider) }}</code>
                        <button class="workspace-action workspace-action--primary">Save {{ $providerName }} application</button>
                    </form>
                    @else
                    <p class="muted">A super administrator must configure this OAuth application. Required delegated scopes: {{ $scopes }}.</p>
                    @endif
                </section>
            @endforeach
        </div>
    </div>
</dialog>
@endif

@if($section === 'connectors' && $canViewPlatformApi)
<dialog id="sharepoint-app-dialog" class="connector-dialog" data-connector-dialog aria-labelledby="sharepoint-app-dialog-title">
    <div class="connector-dialog-panel">
        <header class="connector-dialog-header"><div><span class="connector-dialog-eyebrow">Knowledge Bank · app-only access</span><h2 id="sharepoint-app-dialog-title">SharePoint / Microsoft Graph</h2><p>Configure the shared Graph application used to browse, download, and sync mapped SharePoint folders.</p></div><button type="button" class="connector-dialog-close workspace-action" data-connector-close aria-label="Close SharePoint settings">Close</button></header>
        <div class="connector-dialog-body">
            @if($canManageProviderApps)
            <form method="POST" action="{{ route('integrations.sharepoint.application.update') }}" class="stack-form">@csrf @method('PUT')
                <label>Microsoft Entra tenant ID<input name="tenant_id" required maxlength="255" value="{{ old('tenant_id', $microsoftGraphAppSettings?->tenant_id ?? config('knowledge.legacy_graph_tenant_id')) }}" autocomplete="off"></label>
                <label>Application (client) ID<input name="client_id" required maxlength="255" value="{{ old('client_id', $microsoftGraphAppSettings?->client_id ?? config('knowledge.legacy_graph_client_id')) }}" autocomplete="off"></label>
                <label>Application client secret<input type="password" name="client_secret" maxlength="500" autocomplete="new-password" placeholder="{{ $microsoftGraphAppSettings ? 'Saved — leave empty to keep current' : ($legacyGraphConfigured ? 'Legacy environment secret will be copied when saved' : 'Enter client secret') }}"></label>
                <p class="muted">The secret is encrypted at rest and never shown again. Grant the Entra app application-only Microsoft Graph read access and explicitly grant it read permission to the intended SharePoint site. This is separate from Microsoft Entra sign-in and Outlook Calendar.</p>
                @if($legacyGraphConfigured && !$microsoftGraphAppSettings)<p class="notice">Legacy environment credentials are still active. Saving these settings copies them into Integration &amp; API Management; remove the old <code>KNOWLEDGE_GRAPH_*</code> variables after confirming the connection.</p>@elseif($legacyGraphConfigured)<p class="notice">Database credentials take precedence. Remove the old <code>KNOWLEDGE_GRAPH_*</code> environment variables after confirming this configuration.</p>@endif
                <button class="workspace-action workspace-action--primary">Save SharePoint application</button>
            </form>
            @else
            <p class="muted">A super administrator must configure the shared SharePoint Graph application. Ask them to grant the app read-only access to the intended SharePoint site.</p>
            @endif
        </div>
    </div>
</dialog>
@endif

@if($section === 'connectors' && $canViewAnalytics)
<dialog id="google-analytics-dialog" class="connector-dialog" data-connector-dialog aria-labelledby="google-analytics-dialog-title">
    <div class="connector-dialog-panel">
        <header class="connector-dialog-header"><div><span class="connector-dialog-eyebrow">Read-only reporting</span><h2 id="google-analytics-dialog-title">Google Analytics 4</h2><p>Connect an Analytics property to view its channel report for the last 28 complete days.</p></div><button type="button" class="connector-dialog-close workspace-action" data-connector-close aria-label="Close Google Analytics settings">Close</button></header>
        <div class="connector-dialog-body">
            @if($canManageProviderApps)
            <form method="POST" action="{{ route('integrations.google-analytics.application.update') }}" class="grid gap-3 rounded-xl border border-slate-200 p-4">@csrf @method('PUT')
                <h3 class="font-semibold">Google OAuth application</h3>
                <label class="text-sm">OAuth client ID<input name="client_id" required maxlength="255" value="{{ old('client_id', $googleAnalyticsAppSettings?->client_id) }}" autocomplete="off" class="mt-1 w-full rounded-lg border-slate-300"></label>
                <label class="text-sm">OAuth client secret<input type="password" name="client_secret" maxlength="500" autocomplete="new-password" class="mt-1 w-full rounded-lg border-slate-300" placeholder="{{ $googleAnalyticsAppSettings ? 'Saved — leave empty to keep current' : 'Enter client secret' }}"></label>
                <p class="text-xs text-slate-500">The secret is encrypted and never shown again. Set the exact callback URI shown below in Google Cloud.</p>
                <code class="break-all rounded bg-slate-50 p-2 text-xs">{{ route('integrations.google-analytics.callback') }}</code>
                <button class="workspace-action workspace-action--primary justify-self-start">Save Google OAuth application</button>
            </form>
            @else
            <p class="rounded-xl bg-slate-50 p-4 text-sm text-slate-600">A super administrator must configure the shared Google OAuth application.</p>
            @endif

            @if($canManageAnalytics)
            <form method="POST" action="{{ route('integrations.google-analytics.connection.update') }}" class="mt-4 grid gap-3 rounded-xl border border-slate-200 p-4">@csrf @method('PUT')
                <h3 class="font-semibold">Add an Analytics property</h3>
                <label class="text-sm">GA4 Property ID<input name="property_id" required inputmode="numeric" pattern="[0-9]{1,32}" maxlength="32" class="mt-1 w-full rounded-lg border-slate-300" placeholder="123456789"></label>
                <button class="workspace-action">Add property</button>
            </form>
            @endif

            <div class="mt-4 space-y-3">
            @forelse($googleAnalyticsConnections as $connection)
                <article class="rounded-xl border border-slate-200 p-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="font-semibold">GA4 Property {{ $connection->property_id }}</p>
                        <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $connection->is_active ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-100 text-amber-900' }}">{{ $connection->is_active ? 'Enabled' : 'Disabled' }}</span>
                    </div>
                    <p class="mt-1 text-sm text-slate-600">{{ filled($connection->refresh_token) ? 'Connected' : 'Not connected' }} · Last report: {{ $connection->last_reported_at?->format('Y-m-d H:i') ?: 'not run yet' }}</p>
                    @if(! $connection->is_active)
                    <p class="mt-3 text-sm text-slate-600">Reports and scheduled syncs are paused while this connection is disabled. Its Google account link, property mapping and stored figures are kept.</p>
                    @elseif(filled($connection->refresh_token))
                    <form method="POST" action="{{ route('integrations.google-analytics.report', $connection->id) }}" class="mt-3">@csrf<button class="workspace-action workspace-action--primary">Load 28-day report</button></form>
                    @elseif($canManageAnalytics && $googleAnalyticsAppSettings?->client_id && $googleAnalyticsAppSettings?->client_secret)
                    <form method="POST" action="{{ route('integrations.google-analytics.connect') }}" class="mt-3">@csrf<input type="hidden" name="connection_id" value="{{ $connection->id }}"><button class="workspace-action workspace-action--primary">Connect Google account</button></form>
                    @endif
                    @if($canManageAnalytics)
                    <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2">
                        <form method="POST" action="{{ route('integrations.connections.status', ['provider' => 'google_analytics', 'connectionId' => $connection->id]) }}" @if($connection->is_active) data-confirm="Disable this Google Analytics property connection? Stored figures are kept, but new reports and scheduled syncs pause until it is enabled again." @endif>@csrf @method('PUT')<button class="text-sm font-medium {{ $connection->is_active ? 'text-amber-700' : 'text-emerald-700' }} hover:underline">{{ $connection->is_active ? 'Disable connection' : 'Enable connection' }}</button></form>
                        <form method="POST" action="{{ route('integrations.google-analytics.disconnect', $connection->id) }}" data-confirm="Permanently remove this Google Analytics property connection? Use Disable to pause reporting without deleting the connection. Revoke the ERP app in Google Account permissions to revoke provider access as well.">@csrf @method('DELETE')<button class="text-sm font-medium text-rose-700 hover:underline">Remove connection</button></form>
                    </div>
                    @endif
                </article>
            @empty
                <p class="text-sm text-slate-600">No Google Analytics properties are connected to this organization.</p>
            @endforelse
            </div>
        </div>
    </div>
</dialog>
@endif

@if($section === 'connectors' && $canViewAnalytics)
<dialog id="google-search-console-dialog" class="connector-dialog" data-connector-dialog aria-labelledby="google-search-console-dialog-title">
    <div class="connector-dialog-panel">
        <header class="connector-dialog-header"><div><span class="connector-dialog-eyebrow">Read-only search performance</span><h2 id="google-search-console-dialog-title">Google Search Console</h2><p>Verify exact Search Console properties so this organization can read their search performance. Sitemaps and URL inspection are never modified.</p></div><button type="button" class="connector-dialog-close workspace-action" data-connector-close aria-label="Close Google Search Console settings">Close</button></header>
        <div class="connector-dialog-body">
            <p class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600">
                Search Console reuses the shared Google OAuth application from the Google Analytics 4 connector.
                @if(filled($googleAnalyticsAppSettings?->client_id) && filled($googleAnalyticsAppSettings?->client_secret))
                Enable the Google Search Console API in that same Google Cloud project, register this exact callback URI, and grant only the read-only <code>webmasters.readonly</code> scope:
                @else
                A super administrator must first save the shared Google OAuth client ID and secret in the Google Analytics 4 connector, then register this exact callback URI in that Google Cloud project and grant only the read-only <code>webmasters.readonly</code> scope:
                @endif
                <code class="mt-2 block break-all rounded bg-white p-2 text-xs">{{ route('integrations.google-search-console.callback') }}</code>
            </p>

            @if($canManageAnalytics)
            <form method="POST" action="{{ route('integrations.google-search-console.site.store') }}" class="mt-4 grid gap-3 rounded-xl border border-slate-200 p-4">@csrf @method('PUT')
                <h3 class="font-semibold">Add a Search Console property</h3>
                <label class="text-sm">Exact property identifier<input name="site_url" required maxlength="255" class="mt-1 w-full rounded-lg border-slate-300" placeholder="sc-domain:example.com"></label>
                <p class="text-xs text-slate-500">Domain properties use <code>sc-domain:example.com</code>. URL-prefix properties use the full URL exactly as Search Console lists it, including the protocol and any trailing slash.</p>
                <label class="text-sm">Product label (optional)<input name="product_name" maxlength="120" class="mt-1 w-full rounded-lg border-slate-300" placeholder="Corporate website"></label>
                <button class="workspace-action">Add property</button>
            </form>
            @endif

            <div class="mt-4 space-y-3">
            @forelse($googleSearchConsoleSites as $site)
                <article class="rounded-xl border border-slate-200 p-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="font-semibold break-all">{{ $site->site_url }}</p>
                        <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $site->is_active ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-100 text-amber-900' }}">{{ $site->is_active ? 'Enabled' : 'Disabled' }}</span>
                    </div>
                    <p class="mt-1 text-sm text-slate-600">{{ filled($site->product_name) ? $site->product_name.' · ' : '' }}{{ filled($site->refresh_token) ? 'Google account connected' : 'Not connected' }}</p>
                    @if(filled($site->last_error))
                    <p class="mt-2 text-sm text-rose-700">Access could not be verified: {{ $site->last_error }}</p>
                    @elseif($site->last_checked_at)
                    <p class="mt-2 text-sm text-emerald-700">Access verified {{ $site->last_checked_at->format('Y-m-d H:i') }}</p>
                    @else
                    <p class="mt-2 text-sm text-slate-500">Access has not been verified yet.</p>
                    @endif
                    @if(! $site->is_active)
                    <p class="mt-3 text-sm text-slate-600">Access verification and search reads are paused while this property is disabled. Its Google account link, property mapping and verification history are kept.</p>
                    @elseif(filled($site->refresh_token))
                    <form method="POST" action="{{ route('integrations.google-search-console.verify', $site->id) }}" class="mt-3">@csrf<button class="workspace-action workspace-action--primary">Verify site access</button></form>
                    @elseif($canManageAnalytics && filled($googleAnalyticsAppSettings?->client_id) && filled($googleAnalyticsAppSettings?->client_secret))
                    <form method="POST" action="{{ route('integrations.google-search-console.connect') }}" class="mt-3">@csrf<input type="hidden" name="site_id" value="{{ $site->id }}"><button class="workspace-action workspace-action--primary">Connect Google account</button></form>
                    @endif
                    @if($canManageAnalytics)
                    <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2">
                        <form method="POST" action="{{ route('integrations.connections.status', ['provider' => 'google_search_console', 'connectionId' => $site->id]) }}" @if($site->is_active) data-confirm="Disable this Google Search Console property connection? Access verification and search reads pause, but the Google account link, property mapping and verification history are kept." @endif>@csrf @method('PUT')<button class="text-sm font-medium {{ $site->is_active ? 'text-amber-700' : 'text-emerald-700' }} hover:underline">{{ $site->is_active ? 'Disable connection' : 'Enable connection' }}</button></form>
                        <form method="POST" action="{{ route('integrations.google-search-console.disconnect', $site->id) }}" data-confirm="Permanently remove this Google Search Console property connection? Use Disable to pause reads without deleting the connection. Revoke the ERP app in Google Account permissions to revoke provider access as well.">@csrf @method('DELETE')<button class="text-sm font-medium text-rose-700 hover:underline">Remove connection</button></form>
                    </div>
                    @endif
                </article>
            @empty
                <p class="text-sm text-slate-600">No Search Console properties are added to this organization. Add the exact property identifier, then connect a Google user with Full or Restricted access to that property in Search Console.</p>
            @endforelse
            </div>
        </div>
    </div>
</dialog>
@endif

@if($section === 'connectors' && $canViewHubSpot)
<dialog id="hubspot-dialog" class="connector-dialog" data-connector-dialog aria-labelledby="hubspot-dialog-title">
    <div class="connector-dialog-panel">
        <header class="connector-dialog-header"><div><span class="connector-dialog-eyebrow">One-way CRM import</span><h2 id="hubspot-dialog-title">HubSpot</h2><p>Authorize read-only contact access, then manually import contacts as ERP leads. HubSpot is not modified.</p></div><button type="button" class="connector-dialog-close workspace-action" data-connector-close aria-label="Close HubSpot settings">Close</button></header>
        <div class="connector-dialog-body">
            @if($canManageProviderApps)
            <form method="POST" action="{{ route('integrations.hubspot.application.update') }}" class="grid gap-3 rounded-xl border border-slate-200 p-4">@csrf @method('PUT')
                <h3 class="font-semibold">HubSpot OAuth application</h3>
                <label class="text-sm">OAuth client ID<input name="client_id" required maxlength="255" value="{{ old('client_id', $hubSpotAppSettings?->client_id) }}" autocomplete="off" class="mt-1 w-full rounded-lg border-slate-300"></label>
                <label class="text-sm">OAuth client secret<input type="password" name="client_secret" maxlength="500" autocomplete="new-password" class="mt-1 w-full rounded-lg border-slate-300" placeholder="{{ $hubSpotAppSettings ? 'Saved — leave empty to keep current' : 'Enter client secret' }}"></label>
                <p class="text-xs text-slate-500">The secret is encrypted and never shown again. Grant only <code>crm.objects.contacts.read</code> (plus the required OAuth scope) and register this exact callback URI:</p>
                <code class="break-all rounded bg-slate-50 p-2 text-xs">{{ route('integrations.hubspot.callback') }}</code>
                <button class="workspace-action workspace-action--primary justify-self-start">Save HubSpot OAuth application</button>
            </form>
            @else
            <p class="rounded-xl bg-slate-50 p-4 text-sm text-slate-600">A super administrator must configure the shared HubSpot OAuth application.</p>
            @endif

            @if($hubSpotAppSettings?->client_id && $hubSpotAppSettings?->client_secret)
                @if($canManageHubSpot)
                    <form method="POST" action="{{ route('integrations.hubspot.connect') }}" class="mt-4">@csrf<button class="workspace-action workspace-action--primary">Connect another HubSpot account</button></form>
                @endif
                <div class="mt-4 space-y-3">
                @forelse($hubSpotConnections as $connection)
                    <article class="rounded-xl border border-slate-200 p-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="font-semibold">HubSpot account {{ $connection->portal_id ?: '—' }}</p>
                        <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $connection->is_active ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-100 text-amber-900' }}">{{ $connection->is_active ? 'Enabled' : 'Disabled' }}</span>
                    </div>
                    <p class="mt-1 text-sm text-slate-600">Last batch: {{ $connection->last_imported_at?->format('Y-m-d H:i') ?: 'not imported yet' }}</p>
                    @if(! $connection->is_active)
                    <p class="mt-3 text-sm text-slate-600">Contact imports are paused while this connection is disabled. Its authorization, import progress and previously imported leads are kept.</p>
                    @elseif($canImportHubSpot)
                    <form method="POST" action="{{ route('integrations.hubspot.import', $connection->id) }}" class="mt-3">@csrf
                        @if($connection->import_complete)<button name="restart" value="1" class="workspace-action workspace-action--primary">Scan from beginning for new contacts</button>
                        @else<button class="workspace-action workspace-action--primary">Import next batch (up to 500 contacts)</button><button name="restart" value="1" class="workspace-action mt-2">Restart scan from beginning</button>@endif
                    </form>
                    <p class="mt-2 text-xs text-slate-500">Imports are manual and repeatable. Existing HubSpot contact IDs are skipped; marketing consent is never inferred or changed.</p>
                    @else
                    <p class="mt-3 text-sm text-slate-600">CRM import management and CRM lead-create access are required to run an import.</p>
                    @endif
                    @if($canManageHubSpot)
                    <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2">
                        <form method="POST" action="{{ route('integrations.connections.status', ['provider' => 'hubspot', 'connectionId' => $connection->id]) }}" @if($connection->is_active) data-confirm="Disable this HubSpot connection? Import progress is kept, but new contact imports pause until it is enabled again." @endif>@csrf @method('PUT')<button class="text-sm font-medium {{ $connection->is_active ? 'text-amber-700' : 'text-emerald-700' }} hover:underline">{{ $connection->is_active ? 'Disable connection' : 'Enable connection' }}</button></form>
                        <form method="POST" action="{{ route('integrations.hubspot.disconnect', $connection->id) }}" data-confirm="Permanently remove this HubSpot connection? Use Disable to pause imports without deleting the connection. Revoke the app in HubSpot to revoke provider access as well.">@csrf @method('DELETE')<button class="text-sm font-medium text-rose-700 hover:underline">Remove connection</button></form>
                    </div>
                    @endif
                    </article>
                @empty
                    <p class="text-sm text-slate-600">No HubSpot accounts are connected to this organization.</p>
                @endforelse
                </div>
            @endif
        </div>
    </div>
</dialog>
@endif

@if($section === 'connectors' && $canViewSocial)
@include('integrations.social-connectors')
@endif

@if($section === 'connectors' && $canViewSeoInsights)
@include('integrations.marketing-platforms', [
    'marketingCategory' => 'seo_insights',
    'marketingDialogId' => 'seo-insights-dialog',
    'marketingEyebrow' => 'Search and web performance (read-only)',
    'marketingTitle' => 'SEO and web performance platforms',
    'marketingDescription' => 'Bing Webmaster Tools, Semrush, Ahrefs, Moz, PageSpeed Insights and Chrome UX Report cover crawl health, keyword visibility, backlinks and Core Web Vitals. Google Search Console stays under Analytics & Reporting.',
    'marketingCanManage' => $canManageSeoInsights,
])
@endif

@if($section === 'connectors' && $canViewAdvertising)
@include('integrations.marketing-platforms', [
    'marketingCategory' => 'advertising',
    'marketingDialogId' => 'advertising-dialog',
    'marketingEyebrow' => 'Paid media (read-only)',
    'marketingTitle' => 'Advertising platforms',
    'marketingDescription' => 'Advertising connectors read account-level spend and delivery totals for the last seven complete days so campaign performance can be reviewed in one place.',
    'marketingCanManage' => $canManageAdvertising,
])
@endif

@if($section === 'connectors' && $canViewAnalytics)
@include('integrations.marketing-platforms', [
    'marketingCategory' => 'analytics',
    'marketingDialogId' => 'analytics-platforms-dialog',
    'marketingEyebrow' => 'Behaviour and product analytics (read-only)',
    'marketingTitle' => 'Analytics and behavioural platforms',
    'marketingDescription' => 'Microsoft Clarity, Matomo, Hotjar, Plausible, Mixpanel, Amplitude, PostHog and Cloudflare cover heatmaps, privacy-friendly traffic, product engagement and edge traffic. GA4 and Search Console keep their own cards in this group.',
    'marketingCanManage' => $canManageAnalytics,
])
@endif

@if($section === 'connectors' && $canViewSocialAnalytics)
@include('integrations.marketing-platforms', [
    'marketingCategory' => 'social_analytics',
    'marketingDialogId' => 'social-analytics-dialog',
    'marketingEyebrow' => 'Social and media measurement (read-only)',
    'marketingTitle' => 'Social and media analytics platforms',
    'marketingDescription' => 'Facebook Page Insights, Instagram Insights, LinkedIn Company Page, YouTube Analytics, TikTok Display API, X, Pinterest, WhatsApp Business Insights, the Telegram Bot API and Bunny.net report reach, engagement, delivery and delivery-network performance. They complement Social Media Management without changing posts, messages or CDN settings.',
    'marketingCanManage' => $canManageSocialAnalytics,
])
@endif

@if(in_array($section, ['status', 'connectors'], true) && $canViewAnalytics && session('google_analytics_report'))
@php($analyticsReport = session('google_analytics_report'))
<section class="integration-panel mb-5 rounded-xl border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="analytics-report-title">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div><h2 id="analytics-report-title" class="text-xl font-semibold">Google Analytics report · Property {{ $analyticsReport['property_id'] }}</h2><p class="mt-1 text-sm text-slate-500">{{ $analyticsReport['period'] }}</p></div>
        @can('marketing.analytics.view')
        <a class="workspace-action" href="{{ route('marketing.analytics.index') }}">Open analytics dashboard</a>
        @endcan
    </div>
    <div class="mt-4 grid gap-3 sm:grid-cols-3">@foreach(['sessions' => 'Sessions', 'active_users' => 'Active users', 'conversions' => 'Conversions'] as $metric => $label)<div class="rounded-lg bg-slate-50 p-4"><p class="text-sm text-slate-500">{{ $label }}</p><p class="mt-1 text-xl font-semibold">{{ $analyticsReport['totals'][$metric] }}</p></div>@endforeach</div>
    <div class="mt-4 overflow-x-auto"><table class="w-full text-left text-sm"><thead class="bg-slate-100 text-slate-600"><tr><th class="p-3">Channel</th><th class="p-3">Sessions</th><th class="p-3">Active users</th><th class="p-3">Conversions</th></tr></thead><tbody>@forelse($analyticsReport['rows'] as $row)<tr class="border-t"><td class="p-3">{{ $row['channel'] }}</td><td class="p-3">{{ $row['sessions'] }}</td><td class="p-3">{{ $row['active_users'] }}</td><td class="p-3">{{ $row['conversions'] }}</td></tr>@empty<tr><td colspan="4" class="p-4 text-center text-slate-500">No channel data was returned for this period.</td></tr>@endforelse</tbody></table></div>
</section>
@endif

@if(in_array($section, ['status', 'connectors'], true) && $canViewHubSpot && session('hubspot_import'))
@php($hubSpotImport = session('hubspot_import'))
<section class="integration-panel mb-5 rounded-xl border border-slate-200 bg-white p-5 shadow-sm" aria-labelledby="hubspot-import-title">
    <h2 id="hubspot-import-title" class="text-xl font-semibold">HubSpot import batch</h2>
    <p class="mt-2 text-sm text-slate-600">Imported {{ $hubSpotImport['imported'] }} lead(s), skipped {{ $hubSpotImport['skipped'] }} contact(s), and read {{ $hubSpotImport['pages_processed'] }} page(s).{{ $hubSpotImport['more_available'] ? ' More contacts remain; run the next batch to continue.' : ' The current contact list has been scanned.' }}</p>
</section>
@endif

@if($section === 'registry' && $canViewPlatformApi)
<section class="integration-panel rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
    <h2 class="text-xl font-semibold">Integration registry</h2><p class="mb-4 mt-1 text-sm text-slate-500">Record the service owner, runtime source and approved endpoint for your organization. Credentials stay in the provider profile or server environment.</p>
    @if($canManage)<form method="POST" action="{{ route('integrations.registry.store') }}" class="integration-registry-form grid gap-3 sm:grid-cols-2">@csrf
        <label class="text-sm">Provider<select name="provider" required class="mt-1 w-full rounded-lg border-slate-300"><option value="vitalpbx">VitalPBX</option><option value="txtconnect">TXTConnect</option><option value="microsoft365">Microsoft 365 / Entra</option><option value="qdrant">Qdrant</option><option value="ussd">USSD Manager</option><option value="custom">Custom API / webhook</option></select></label>
        <label class="text-sm">Registry name<input name="name" required maxlength="160" class="mt-1 w-full rounded-lg border-slate-300" placeholder="Production PBX"></label>
        <label class="text-sm">Owner<select name="owner_id" class="mt-1 w-full rounded-lg border-slate-300"><option value="">Unassigned</option>@foreach($users as $user)<option value="{{ $user->id }}">{{ $user->name }} · {{ $user->email }}</option>@endforeach</select></label>
        <label class="text-sm">Credential source<select name="credential_source" class="mt-1 w-full rounded-lg border-slate-300"><option value="environment">Server environment (.env)</option><option value="module_profile">Existing module profile</option><option value="external_manager">External secret manager</option></select></label>
        <label class="text-sm sm:col-span-2">Approved HTTPS base URL<input type="url" name="base_url" maxlength="500" class="mt-1 w-full rounded-lg border-slate-300" placeholder="https://service.example.com"></label>
        <label class="text-sm sm:col-span-2">Purpose / operating notes<textarea name="description" rows="2" maxlength="2000" class="mt-1 w-full rounded-lg border-slate-300"></textarea></label>
        <button class="workspace-action workspace-action--primary sm:col-span-2">Add registry entry</button>
    </form>@else<p class="text-sm text-slate-500">You need <code>integrations.manage</code> to maintain the registry.</p>@endif
    <div class="mt-5 overflow-x-auto"><table class="w-full text-left text-sm"><thead class="bg-slate-100 text-slate-600"><tr><th class="p-3">Service</th><th class="p-3">Owner</th><th class="p-3">Credential source</th><th class="p-3">Status</th><th class="p-3">Action</th></tr></thead><tbody>
    @forelse($connections as $connection)<tr class="border-t align-top"><td class="p-3"><strong>{{ $connection->name }}</strong><small class="block text-slate-500">{{ strtoupper($connection->provider) }} · {{ $connection->base_url ?: 'No URL recorded' }}</small><small class="block text-slate-500">{{ $connection->description }}</small></td><td class="p-3">{{ $connection->owner_name ?: 'Unassigned' }}</td><td class="p-3">{{ str_replace('_',' ', ucfirst($connection->credential_source)) }}</td><td class="p-3">{{ ucfirst($connection->status) }}</td><td class="p-3">@if($canManage)<form method="POST" action="{{ route('integrations.registry.status', $connection->id) }}">@csrf @method('PUT')<button class="text-sm font-medium text-emerald-700 hover:underline">{{ $connection->status === 'active' ? 'Deactivate' : 'Activate' }}</button></form>@else—@endif</td></tr>@empty<tr><td colspan="5" class="p-4 text-center text-slate-500">No organization registry entries yet.</td></tr>@endforelse
    </tbody></table></div>
</section>
@endif

@if($section === 'api-tokens' && $canViewPlatformApi)
<section class="integration-panel rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
    <h2 class="text-xl font-semibold">Scoped API tokens</h2><p class="mb-4 mt-1 text-sm text-slate-500">Tokens belong to your account. Use the smallest scope and shortest expiry needed. API requests still require the user's active account, module permission and organization membership.</p>
    @if($canManageTokens)<form method="POST" action="{{ route('integrations.tokens.store') }}" class="integration-token-form grid gap-3">@csrf<label>Token name<input name="name" required maxlength="100" placeholder="Website ticket intake"></label><fieldset><legend>API scopes</legend><div class="integration-scope-grid grid gap-2 sm:grid-cols-2">@foreach($abilities as $ability)<label><input type="checkbox" name="abilities[]" value="{{ $ability }}">{{ $ability }}</label>@endforeach</div></fieldset><label>Expires in days<input type="number" name="expires_days" min="1" max="365" value="90" required></label><button class="workspace-action workspace-action--primary">Create API token</button></form>@else<p class="text-sm text-slate-500">You need <code>integrations.tokens.manage</code> to manage your own API tokens.</p>@endif
    <div class="mt-5 divide-y divide-slate-100">@forelse($tokens as $token)<div class="flex flex-wrap items-start justify-between gap-3 py-3"><div><p class="font-medium">{{ $token->name }}</p><p class="mt-1 text-xs text-slate-500">Scopes: {{ implode(', ', $token->abilities ?? []) }}</p><p class="mt-1 text-xs text-slate-500">Created {{ $token->created_at?->format('Y-m-d H:i') }} · Expires {{ $token->expires_at?->format('Y-m-d H:i') ?: 'when revoked' }}</p></div>@if($canManageTokens)<form method="POST" action="{{ route('integrations.tokens.revoke', $token->id) }}" data-confirm="Revoke this API token? Any service using it will lose access immediately.">@csrf @method('DELETE')<button class="text-sm font-medium text-rose-700 hover:underline">Revoke</button></form>@endif</div>@empty<p class="py-3 text-sm text-slate-500">No API tokens belong to your account.</p>@endforelse</div>
</section>
@endif

@if($section === 'health' && $canViewPlatformApi)
<section class="integration-panel rounded-xl border border-slate-200 bg-white p-5 shadow-sm"><h2 class="text-xl font-semibold">Connectivity and API activity</h2><p class="mb-3 mt-1 text-sm text-slate-500">Health probes use a provider-specific, read-only request. They never send SMS or probe arbitrary registry URLs. Correlation IDs help match a result with <code>storage/logs/integrations.log</code>.</p><div class="overflow-x-auto"><table class="w-full text-left text-sm"><thead class="bg-slate-100 text-slate-600"><tr><th class="p-3">Checked</th><th class="p-3">Provider</th><th class="p-3">Result</th><th class="p-3">HTTP</th><th class="p-3">Latency</th><th class="p-3">Summary / correlation</th></tr></thead><tbody>@forelse($logs as $log)<tr class="border-t"><td class="p-3">{{ \Illuminate\Support\Carbon::parse($log->checked_at)->format('Y-m-d H:i:s') }}</td><td class="p-3">{{ strtoupper($log->provider) }}</td><td class="p-3">{{ ucfirst(str_replace('_',' ', $log->outcome)) }}</td><td class="p-3">{{ $log->http_status ?: '—' }}</td><td class="p-3">{{ $log->latency_ms !== null ? $log->latency_ms.' ms' : '—' }}</td><td class="p-3">{{ $log->summary }}<small class="block text-slate-500">{{ $log->correlation_id }}</small></td></tr>@empty<tr><td colspan="6" class="p-4 text-center text-slate-500">No health checks have been run.</td></tr>@endforelse</tbody></table></div>{{ $logs->links() }}</section>
@endif

@if($section === 'status' && $canViewPlatformApi)
<section class="rounded-xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-950 xl:col-span-2"><h2 class="font-semibold">Runtime and security boundaries</h2><ul class="mt-2 list-disc space-y-1 pl-5"><li>The registry documents ownership and source; it does not replace .env values, PBX profiles, Module 09 SMS settings, Entra sign-in, or Module 18 knowledge connections.</li><li>API scopes are enforced on authenticated API routes and are combined with existing user permissions and organization checks. Public signed lead capture and signed PBX webhooks use their existing authentication schemes.</li><li>Health results show whether a read-only endpoint responded; they do not guarantee the full external workflow or downstream permissions.</li><li>USSD and custom API entries are recorded for ownership and operation; this module does not invent an undocumented provider protocol or send arbitrary webhooks.</li></ul></section>
@endif
</x-layouts.app>
