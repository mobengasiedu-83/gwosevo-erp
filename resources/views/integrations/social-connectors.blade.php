<dialog class="connector-dialog" id="facebook-connector-dialog" data-connector-dialog aria-labelledby="facebook-connector-title">
    <div class="connector-dialog-panel">
        <header class="connector-dialog-header"><div><span class="connector-dialog-eyebrow">Lead capture connector</span><h2 id="facebook-connector-title">Facebook Lead Ads</h2><p>Configure Meta credentials and connect a Facebook Page for this organization.</p></div><button class="connector-dialog-close workspace-action" type="button" data-connector-close aria-label="Close Facebook settings">Close</button></header>
        <div class="connector-dialog-body">
            <p>Webhook callback URL: <code>{{ $facebookWebhookUrl }}</code></p>
            <p>Meta application credentials: <strong>{{ $facebookAppConfigured && $facebookVerifyConfigured ? 'Configured' : 'Not configured' }}</strong></p>
            @if($canManageFacebookApp)
            <form method="post" action="{{ route('social.settings.facebook-app.update') }}" class="stack-form">@csrf @method('put')
                <label>Meta App ID<input name="app_id" value="{{ $facebookAppId }}" inputmode="numeric" pattern="[0-9]+" maxlength="64"></label>
                <label>Meta App Secret<input type="password" name="app_secret" maxlength="255" autocomplete="new-password" placeholder="{{ $facebookAppConfigured ? 'Leave blank to keep saved value' : 'Enter Meta App Secret' }}" @required(!$facebookAppConfigured)></label>
                <label>Webhook Verify Token<input type="password" name="webhook_verify_token" maxlength="255" autocomplete="new-password" placeholder="{{ $facebookVerifyConfigured ? 'Leave blank to keep saved value' : 'Enter Verify Token' }}" @required(!$facebookVerifyConfigured)></label>
                <label>Graph API version<input name="graph_api_version" value="{{ $facebookGraphApiVersion }}" required pattern="v[0-9]+\.[0-9]+"></label>
                <button class="workspace-action workspace-action--primary">Save Meta settings</button>
            </form>
            <p class="mt-3 text-sm text-slate-600">Register this exact OAuth redirect URI in Meta: <code class="break-all">{{ $facebookOAuthRedirectUri }}</code></p>
            @if($facebookAppConfigured || $facebookVerifyConfigured)
            <form method="post" action="{{ route('social.settings.facebook-app.destroy') }}" class="mt-3" data-confirm="Remove the shared Meta credentials? Facebook and WhatsApp lead capture will stop until they are configured again.">@csrf @method('delete')<button class="text-sm font-medium text-rose-700 hover:underline">Remove shared Meta credentials</button></form>
            @endif
            @else
            <p class="text-sm text-slate-600">A super administrator manages the shared Meta App ID, App Secret and Verify Token.</p>
            @endif

            @if($canConfigureSocial)
            @if($facebookCanConnect)
            <a class="workspace-action workspace-action--primary mt-3" href="{{ route('social.settings.facebook-pages.oauth-start') }}">Connect Facebook and fetch Pages</a>
            @else
            <p class="mt-3 text-sm text-slate-600">Configure the Meta App ID and App Secret above before connecting Facebook. You can also use advanced manual Page setup.</p>
            @endif
            @if($facebookDiscoveredPages->isNotEmpty())
            <form method="post" action="{{ route('social.settings.facebook-pages.oauth-store') }}" class="stack-form mt-3">@csrf
                <label>Facebook Page<select name="page_id" required><option value="">Choose a Facebook Page</option>@foreach($facebookDiscoveredPages as $page)<option value="{{ $page['page_id'] }}">{{ $page['page_name'] }} ({{ $page['page_id'] }})</option>@endforeach</select></label>
                <button class="workspace-action workspace-action--primary">Connect selected Page to this organization</button>
            </form>
            @endif
            <details class="mt-4"><summary>Manual Page setup (advanced)</summary>
                <form method="post" action="{{ route('social.settings.facebook-pages.store') }}" class="stack-form mt-3">@csrf
                    <label>Facebook Page name<input name="page_name" required maxlength="160"></label>
                    <label>Facebook Page ID<input name="page_id" required inputmode="numeric" pattern="[0-9]+" maxlength="64"></label>
                    <label>Page access credential<input type="password" name="access_token" required maxlength="5000" autocomplete="new-password"></label>
                    <button class="workspace-action">Connect Page manually</button>
                </form>
            </details>
            @endif
            <div class="table-wrap mt-4"><table><thead><tr><th>Page name</th><th>Facebook Page ID</th><th>Status</th><th>Actions</th></tr></thead><tbody>
                @forelse($facebookPages as $page)
                <tr><td>
                    @if($canConfigureSocial)
                    <form method="post" action="{{ route('social.settings.facebook-pages.update', $page->id) }}" class="stack-form">@csrf @method('put')
                        <label>Page name<input name="page_name" value="{{ $page->page_name }}" required maxlength="160"></label>
                        <label>Replace access credential (leave blank to keep current)<input type="password" name="access_token" maxlength="5000" autocomplete="new-password"></label>
                        <button class="workspace-action">Save Page settings</button>
                    </form>
                    @else{{ $page->page_name }}@endif
                </td><td>{{ $page->page_id }}</td><td>{{ $page->is_active ? 'Enabled' : 'Disabled' }}</td><td>
                    @if($canConfigureSocial)
                    <form method="post" action="{{ route('integrations.connections.status', ['provider' => 'facebook_lead_ads', 'connectionId' => $page->id]) }}" @if($page->is_active) data-confirm="Disable lead capture for this Facebook Page? The Page mapping and its credential are kept." @endif>@csrf @method('put')<button class="text-sm font-medium {{ $page->is_active ? 'text-amber-700' : 'text-emerald-700' }} hover:underline">{{ $page->is_active ? 'Disable' : 'Enable' }}</button></form>
                    <form method="post" action="{{ route('social.settings.facebook-pages.destroy', $page->id) }}" data-confirm="Permanently remove this Facebook Page mapping? Use Disable to pause lead capture without deleting the mapping. Previously captured leads remain in CRM.">@csrf @method('delete')<button class="text-sm font-medium text-rose-700 hover:underline">Remove</button></form>
                    @else Configured @endif
                </td></tr>
                @empty<tr><td colspan="4">No Facebook Pages are mapped to this organization.</td>@endforelse
            </tbody></table></div>
            <p class="mt-3 text-sm text-slate-600">Page credentials are encrypted. Register the webhook callback and Verify Token in Meta; lead imports do not grant marketing consent.</p>
        </div>
    </div>
</dialog>

<dialog class="connector-dialog" id="google-ads-connector-dialog" data-connector-dialog aria-labelledby="google-ads-connector-title">
    <div class="connector-dialog-panel">
        <header class="connector-dialog-header"><div><span class="connector-dialog-eyebrow">Lead capture connector</span><h2 id="google-ads-connector-title">Google Ads Lead Forms</h2><p>Configure an organization-specific webhook key for incoming lead forms.</p></div><button class="connector-dialog-close workspace-action" type="button" data-connector-close aria-label="Close Google Ads settings">Close</button></header>
        <div class="connector-dialog-body">
            <p class="text-sm text-slate-600">Google sends lead-form data to this organization's CRM webhook. This does not connect Google Ads reporting or campaign management.</p>
            @forelse($googleAdsSettings as $googleAdsConnection)
            <section class="mt-4 rounded-xl border border-slate-200 p-4">
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="font-semibold">{{ $googleAdsConnection->name }}</h3>
                    <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $googleAdsConnection->is_active ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-100 text-amber-900' }}">{{ $googleAdsConnection->is_active ? 'Enabled' : 'Disabled' }}</span>
                </div>
                <label class="mt-2">Webhook URL<input readonly value="{{ route('api.webhooks.google-ads.leads.receive', ['webhookId' => $googleAdsConnection->webhook_id]) }}"></label>
                @if(! $googleAdsConnection->is_active)
                <p class="mt-2 text-sm text-slate-600">Lead capture is paused while this connection is disabled. Its webhook key and URL are kept, and Google may retry submissions until they succeed.</p>
                @endif
                @if($canConfigureSocial)
                <form method="post" action="{{ route('social.settings.google-ads.update') }}" class="stack-form mt-3">@csrf @method('put')
                    <input type="hidden" name="connection_id" value="{{ $googleAdsConnection->id }}">
                    <label>Connection name<input name="name" value="{{ $googleAdsConnection->name }}" required maxlength="160"></label>
                    <label>Replace webhook key (leave blank to keep current)<input type="password" name="webhook_key" maxlength="255" autocomplete="new-password"></label>
                    <button class="workspace-action">Save connection</button>
                </form>
                <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2">
                    <form method="post" action="{{ route('integrations.connections.status', ['provider' => 'google_ads_lead_forms', 'connectionId' => $googleAdsConnection->id]) }}" @if($googleAdsConnection->is_active) data-confirm="Disable this Google Ads lead-form connection? The webhook key and URL are kept." @endif>@csrf @method('put')<button class="text-sm font-medium {{ $googleAdsConnection->is_active ? 'text-amber-700' : 'text-emerald-700' }} hover:underline">{{ $googleAdsConnection->is_active ? 'Disable connection' : 'Enable connection' }}</button></form>
                    <form method="post" action="{{ route('social.settings.google-ads.destroy', $googleAdsConnection->id) }}" data-confirm="Permanently remove this Google Ads webhook configuration? Use Disable to pause lead capture without deleting it.">@csrf @method('delete')<button class="text-sm font-medium text-rose-700 hover:underline">Remove connection</button></form>
                </div>
                @endif
            </section>
            @empty
            <p class="mt-3 text-sm text-slate-600">No Google Ads lead-form webhooks are configured.</p>
            @endforelse
            @if($canConfigureSocial)
            <form method="post" action="{{ route('social.settings.google-ads.update') }}" class="stack-form mt-3">@csrf @method('put')
                <label>Connection name<input name="name" required maxlength="160" placeholder="Campaign / account name"></label>
                <label>Google Ads webhook key<input type="password" name="webhook_key" required maxlength="255" autocomplete="new-password" placeholder="Set the same key in your Google Ads lead form"></label>
                <button class="workspace-action workspace-action--primary">Add Google Ads Lead Form connection</button>
            </form>
            @else<p class="text-sm text-slate-600">Social connector management permission is required.</p>@endif
            <p class="mt-3 text-sm text-slate-600">Register the URL and matching key in Google Ads. Test submissions are acknowledged but not imported. The endpoint must be publicly reachable over HTTPS.</p>
        </div>
    </div>
</dialog>

<dialog class="connector-dialog" id="whatsapp-connector-dialog" data-connector-dialog aria-labelledby="whatsapp-connector-title">
    <div class="connector-dialog-panel">
        <header class="connector-dialog-header"><div><span class="connector-dialog-eyebrow">Lead capture connector</span><h2 id="whatsapp-connector-title">WhatsApp Business</h2><p>Map Cloud API phone numbers to this organization for inbound lead capture.</p></div><button class="connector-dialog-close workspace-action" type="button" data-connector-close aria-label="Close WhatsApp settings">Close</button></header>
        <div class="connector-dialog-body">
            <p class="text-sm text-slate-600">Meta webhook callback URL: <code class="break-all">{{ $whatsappWebhookUrl }}</code></p>
            <p class="text-sm text-slate-600">WhatsApp uses the shared Meta App Secret and Verify Token configured in the Facebook Lead Ads card.</p>
            @if($canConfigureSocial)
            <form method="post" action="{{ route('social.settings.whatsapp-business.numbers.store') }}" class="form-grid mt-3">@csrf
                <label>WhatsApp Business Account ID (optional)<input name="business_account_id" inputmode="numeric" pattern="[0-9]+" maxlength="64"></label>
                <label>Phone Number ID<input name="phone_number_id" required inputmode="numeric" pattern="[0-9]+" maxlength="64"></label>
                <label>Display phone number (optional)<input name="display_phone_number" maxlength="32" placeholder="+15551234567"></label>
                <button class="workspace-action workspace-action--primary">Map WhatsApp number to this organization</button>
            </form>
            @endif
            <div class="table-wrap mt-4"><table><thead><tr><th>Display number</th><th>Phone Number ID</th><th>Business Account ID</th><th>Status</th><th>Action</th></tr></thead><tbody>
                @forelse($whatsappNumbers as $number)
                <tr><td>{{ $number->display_phone_number ?: '—' }}</td><td>{{ $number->phone_number_id }}</td><td>{{ $number->business_account_id ?: '—' }}</td><td>{{ $number->is_active ? 'Enabled' : 'Disabled' }}</td><td>
                    @if($canConfigureSocial)
                    <form method="post" action="{{ route('integrations.connections.status', ['provider' => 'whatsapp_business', 'connectionId' => $number->id]) }}" @if($number->is_active) data-confirm="Disable lead capture for this WhatsApp number? The mapping and its history are kept." @endif>@csrf @method('put')<button class="text-sm font-medium {{ $number->is_active ? 'text-amber-700' : 'text-emerald-700' }} hover:underline">{{ $number->is_active ? 'Disable' : 'Enable' }}</button></form>
                    <form method="post" action="{{ route('social.settings.whatsapp-business.numbers.destroy', $number->id) }}" data-confirm="Permanently remove this WhatsApp number mapping? Use Disable to pause lead capture while keeping the mapping. Existing leads remain.">@csrf @method('delete')<button class="text-sm font-medium text-rose-700 hover:underline">Remove</button></form>
                    @else Configured @endif
                </td></tr>
                @empty<tr><td colspan="5">No WhatsApp Business numbers are mapped to this organization.</td>@endforelse
            </tbody></table></div>
            <p class="mt-3 text-sm text-slate-600">Subscribe the Meta app to the WhatsApp Business Account's <code>messages</code> webhook field. The first inbound message creates one CRM lead per contact and number.</p>
        </div>
    </div>
</dialog>

<dialog class="connector-dialog" id="linkedin-connector-dialog" data-connector-dialog aria-labelledby="linkedin-connector-title">
    <div class="connector-dialog-panel">
        <header class="connector-dialog-header"><div><span class="connector-dialog-eyebrow">Lead capture connector</span><h2 id="linkedin-connector-title">LinkedIn Lead Gen Forms</h2><p>Configure the approved Lead Sync app and sponsored account for this organization.</p></div><button class="connector-dialog-close workspace-action" type="button" data-connector-close aria-label="Close LinkedIn settings">Close</button></header>
        <div class="connector-dialog-body">
            <p class="text-sm text-slate-600">Lead Sync requires LinkedIn approval and an access token with <code>r_marketing_leadgen_automation</code>.</p>
            <p>LinkedIn app signing secret: <strong>{{ $linkedinAppConfigured ? 'Configured' : 'Not configured' }}</strong></p>
            @if($canManageLinkedInApp)
            <form method="post" action="{{ route('social.settings.linkedin-app.update') }}" class="stack-form mt-3">@csrf @method('put')
                <label>LinkedIn app client secret<input type="password" name="app_secret" maxlength="255" autocomplete="new-password" placeholder="{{ $linkedinAppConfigured ? 'Leave blank to keep saved value' : 'Enter approved LinkedIn app client secret' }}" @required(!$linkedinAppConfigured)></label>
                <button class="workspace-action">Save LinkedIn app signing secret</button>
            </form>
            <p class="text-sm text-slate-600">This shared secret validates webhook challenges and signatures. It is encrypted and never displayed again.</p>
            @endif
            @if($canConfigureSocial)
                @if($linkedinAppConfigured)
                @forelse($linkedinSettings as $linkedinConnection)
                <section class="mt-4 rounded-xl border border-slate-200 p-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="font-semibold">{{ $linkedinConnection->owner_urn }}</p>
                        <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $linkedinConnection->is_active ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-100 text-amber-900' }}">{{ $linkedinConnection->is_active ? 'Enabled' : 'Disabled' }}</span>
                    </div>
                    <p class="mt-1 text-sm text-slate-600">Subscription {{ $linkedinConnection->subscription_id ? 'active' : 'not active' }}</p>
                    @if(! $linkedinConnection->is_active)
                    <p class="mt-2 text-sm text-slate-600">Lead capture is paused while this connection is disabled. Its access token, subscription and callback URL are kept.</p>
                    @endif
                    @if($canConfigureSocial)
                    <label class="mt-2">LinkedIn notification callback URL<input readonly value="{{ route('api.webhooks.linkedin.leads.verify', ['webhookId' => $linkedinConnection->webhook_id, 'key' => $linkedinConnection->webhook_key]) }}"></label>
                    @endif
                    <form method="post" action="{{ route('social.settings.linkedin-leads.update') }}" class="stack-form mt-3">@csrf @method('put')
                        <input type="hidden" name="connection_id" value="{{ $linkedinConnection->id }}">
                        <label>Replace access token (leave blank to keep current)<input type="password" name="access_token" maxlength="5000" autocomplete="new-password"></label>
                        <label>Sponsored advertising account URN<input name="owner_urn" value="{{ $linkedinConnection->owner_urn }}" required maxlength="120" pattern="urn:li:sponsoredAccount:[0-9]+"></label>
                        <button class="workspace-action">Save connection</button>
                    </form>
                    <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2">
                        <form method="post" action="{{ route('integrations.connections.status', ['provider' => 'linkedin_lead_gen', 'connectionId' => $linkedinConnection->id]) }}" @if($linkedinConnection->is_active) data-confirm="Disable this LinkedIn Lead Sync connection? The subscription and access token are kept." @endif>@csrf @method('put')<button class="text-sm font-medium {{ $linkedinConnection->is_active ? 'text-amber-700' : 'text-emerald-700' }} hover:underline">{{ $linkedinConnection->is_active ? 'Disable connection' : 'Enable connection' }}</button></form>
                        <form method="post" action="{{ route('social.settings.linkedin-leads.destroy', $linkedinConnection->id) }}" data-confirm="Permanently remove this LinkedIn Lead Sync subscription? Use Disable to pause lead capture while keeping it.">@csrf @method('delete')<button class="text-sm font-medium text-rose-700 hover:underline">Disconnect account</button></form>
                    </div>
                </section>
                @empty
                <p class="mt-3 text-sm text-slate-600">No LinkedIn sponsored accounts are connected.</p>
                @endforelse
                <form method="post" action="{{ route('social.settings.linkedin-leads.update') }}" class="stack-form mt-4 rounded-xl border border-slate-200 p-4">@csrf @method('put')
                    <h3 class="font-semibold">Add a sponsored account</h3>
                    <label>LinkedIn Lead Sync access token<input type="password" name="access_token" required maxlength="5000" autocomplete="new-password" placeholder="Paste an approved Lead Sync access token"></label>
                    <label>Sponsored advertising account URN<input name="owner_urn" required maxlength="120" pattern="urn:li:sponsoredAccount:[0-9]+" placeholder="urn:li:sponsoredAccount:123456"></label>
                    <button class="workspace-action workspace-action--primary">Connect LinkedIn Lead Sync</button>
                </form>
                @else<p class="mt-3 text-sm text-slate-600">A super administrator must save the approved LinkedIn app client secret before connecting an account.</p>@endif
            @else
                @forelse($linkedinSettings as $linkedinConnection)
                <section class="mt-3 rounded-xl border border-slate-200 p-4">
                    <div class="flex flex-wrap items-center gap-2">
                        <p class="font-semibold">{{ $linkedinConnection->owner_urn }}</p>
                        <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $linkedinConnection->is_active ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-100 text-amber-900' }}">{{ $linkedinConnection->is_active ? 'Enabled' : 'Disabled' }}</span>
                    </div>
                    <p class="mt-1 text-sm text-slate-600">Subscription {{ $linkedinConnection->subscription_id ? 'active' : 'not active' }}</p>
                    @if($canConfigureSocial)
                    <label class="mt-2">LinkedIn notification callback URL<input readonly value="{{ route('api.webhooks.linkedin.leads.verify', ['webhookId' => $linkedinConnection->webhook_id, 'key' => $linkedinConnection->webhook_key]) }}"></label>
                    @endif
                </section>
                @empty
                <p class="mt-3 text-sm text-slate-600">No LinkedIn sponsored accounts are connected.</p>
                @endforelse
            @endif
            <p class="mt-3 text-sm text-slate-600">The callback must use publicly reachable HTTPS. Access tokens and the app secret are encrypted at rest.</p>
        </div>
    </div>
</dialog>

<dialog class="connector-dialog" id="snapchat-connector-dialog" data-connector-dialog aria-labelledby="snapchat-connector-title">
    <div class="connector-dialog-panel">
        <header class="connector-dialog-header"><div><span class="connector-dialog-eyebrow">Lead capture connector</span><h2 id="snapchat-connector-title">Snapchat Lead Ads</h2><p>Connect one Snapchat Ads account and lead form for this organization.</p></div><button class="connector-dialog-close workspace-action" type="button" data-connector-close aria-label="Close Snapchat settings">Close</button></header>
        <div class="connector-dialog-body">
            <p class="text-sm text-slate-600">Snapchat creates the webhook integration and returns an encrypted HMAC signing secret.</p>
            @if($canConfigureSocial)
            @forelse($snapchatSettings as $snapchatConnection)
            <section class="mt-4 rounded-xl border border-slate-200 p-4">
                <div class="flex flex-wrap items-center gap-2">
                    <p class="font-semibold">{{ $snapchatConnection->form_name }} ({{ $snapchatConnection->form_id }})</p>
                    <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $snapchatConnection->is_active ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-100 text-amber-900' }}">{{ $snapchatConnection->is_active ? 'Enabled' : 'Disabled' }}</span>
                </div>
                <p class="mt-1 text-sm text-slate-600">Ad account {{ $snapchatConnection->ad_account_id }} · Webhook {{ $snapchatConnection->integration_id && $snapchatConnection->webhook_secret ? 'configured' : 'not configured' }}</p>
                <label class="mt-2">Snapchat webhook callback URL<input readonly value="{{ route('api.webhooks.snapchat.leads.receive', ['webhookId' => $snapchatConnection->webhook_id]) }}"></label>
                @if(! $snapchatConnection->is_active)
                <p class="mt-2 text-sm text-slate-600">Lead capture is paused while this connection is disabled. Its webhook integration and signing secret are kept.</p>
                @endif
                <form method="post" action="{{ route('social.settings.snapchat-leads.update') }}" class="stack-form mt-3">@csrf @method('put')
                    <input type="hidden" name="connection_id" value="{{ $snapchatConnection->id }}">
                    <label>Replace Marketing API access token (leave blank to keep current)<input type="password" name="access_token" maxlength="5000" autocomplete="new-password"></label>
                    <label>Snapchat Ad Account ID<input name="ad_account_id" value="{{ $snapchatConnection->ad_account_id }}" required maxlength="64"></label>
                    <label>Lead Generation Form ID<input name="form_id" value="{{ $snapchatConnection->form_id }}" required maxlength="64"></label>
                    <label>Lead Generation Form name<input name="form_name" value="{{ $snapchatConnection->form_name }}" required maxlength="160"></label>
                    <button class="workspace-action">Save connection</button>
                </form>
                <div class="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2">
                    <form method="post" action="{{ route('integrations.connections.status', ['provider' => 'snapchat_lead_ads', 'connectionId' => $snapchatConnection->id]) }}" @if($snapchatConnection->is_active) data-confirm="Disable this Snapchat lead form connection? The webhook integration and signing secret are kept." @endif>@csrf @method('put')<button class="text-sm font-medium {{ $snapchatConnection->is_active ? 'text-amber-700' : 'text-emerald-700' }} hover:underline">{{ $snapchatConnection->is_active ? 'Disable connection' : 'Enable connection' }}</button></form>
                    <form method="post" action="{{ route('social.settings.snapchat-leads.destroy', $snapchatConnection->id) }}" data-confirm="Permanently delete this Snapchat webhook integration? Use Disable to pause lead capture while keeping it.">@csrf @method('delete')<button class="text-sm font-medium text-rose-700 hover:underline">Disconnect form</button></form>
                </div>
            </section>
            @empty
            <p class="mt-3 text-sm text-slate-600">No Snapchat lead forms are connected.</p>
            @endforelse
            <form method="post" action="{{ route('social.settings.snapchat-leads.update') }}" class="stack-form mt-4 rounded-xl border border-slate-200 p-4">@csrf @method('put')
                <h3 class="font-semibold">Add a lead form</h3>
                <label>Snapchat Marketing API access token<input type="password" name="access_token" required maxlength="5000" autocomplete="new-password" placeholder="Paste an approved Snapchat Marketing API token"></label>
                <label>Snapchat Ad Account ID<input name="ad_account_id" required maxlength="64"></label>
                <label>Lead Generation Form ID<input name="form_id" required maxlength="64"></label>
                <label>Lead Generation Form name<input name="form_name" required maxlength="160"></label>
                <button class="workspace-action workspace-action--primary">Connect Snapchat form</button>
            </form>
            @else
            @forelse($snapchatSettings as $snapchatConnection)
            <section class="mt-3 rounded-xl border border-slate-200 p-4">
                <div class="flex flex-wrap items-center gap-2">
                    <p class="font-semibold">{{ $snapchatConnection->form_name }} ({{ $snapchatConnection->form_id }})</p>
                    <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $snapchatConnection->is_active ? 'bg-emerald-50 text-emerald-800' : 'bg-amber-100 text-amber-900' }}">{{ $snapchatConnection->is_active ? 'Enabled' : 'Disabled' }}</span>
                </div>
                <p class="mt-1 text-sm text-slate-600">Ad account {{ $snapchatConnection->ad_account_id }} · Webhook {{ $snapchatConnection->integration_id && $snapchatConnection->webhook_secret ? 'configured' : 'not configured' }}</p>
                <label class="mt-2">Snapchat webhook callback URL<input readonly value="{{ route('api.webhooks.snapchat.leads.receive', ['webhookId' => $snapchatConnection->webhook_id]) }}"></label>
            </section>
            @empty
            <p class="mt-3 text-sm text-slate-600">No Snapchat lead forms are connected.</p>
            @endforelse
            @endif
            <p class="mt-3 text-sm text-slate-600">Use an Ads API token with Organization Admin access. Each form has its own webhook connection; callbacks must be publicly reachable over HTTPS.</p>
        </div>
    </div>
</dialog>
