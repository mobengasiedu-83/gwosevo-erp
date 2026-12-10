# Module 21 — Integration & API Management

**Edition:** 7 December 2026 · **Local status:** Installed

Open the standalone **Integration & API Management** sidebar group. Each submenu item opens its own page: **Status overview**, **Connector settings**, **Integration registry**, **API tokens**, or **Health history**. Registry, token and health links appear only when permitted. Connector cards are grouped into **Lead Capture**, **CRM Import**, **Analytics & Reporting**, **SEO & Web Performance**, **Advertising**, **Social & Media Analytics**, and **Platform & API**; open **Connector settings** to configure them. The group heading is only the page section: every connector card opens a standalone configuration dialog for that single platform, so credentials, connections, **Add … connection**, **Check access**, disable, enable and remove apply to one platform at a time. Each category has separate view and manage permissions that can be assigned to roles in **Administration → Roles and Permissions**.

This group is the single home for connector and API integration settings. Other module menus, including Marketing & Digital Analytics, do not repeat connector or API configuration links; they show their own data pages and point here, or to the specific card page, when configuration is missing.

View access shows connector status and saved connection identifiers; manage access allows the role to connect, disable, re-enable or remove accounts. Users with explicit category permissions see only their granted categories. Existing global `integrations.view` and `integrations.manage` grants remain compatible. Shared provider OAuth/app secrets remain super-administrator-only, and HubSpot imports additionally require `leads.create`. The Administrator role receives all new permissions after running the additive identity seeder.

Organization-scoped connectors support multiple accounts/properties/forms, with no application-defined connection cap. Provider quotas and limits still apply.

## Disabling a connection without deleting it

Every organization connection listed on **Connector settings** — GA4 properties, Search Console properties, HubSpot accounts, Facebook Pages, Google Ads lead-form webhooks, WhatsApp numbers, LinkedIn Lead Sync accounts, Snapchat lead forms, and the SEO, advertising, analytics, social and media analytics platform connections — has a **Disable connection** action next to **Remove connection**. Disabling keeps the saved credentials, provider link, mapping and stored history, but stops new provider activity for that connection:

| Connector | What stops while the connection is disabled |
| --- | --- |
| Google Analytics 4 | Read-only reports, the figures shown in Website & App Analytics, and scheduled `analytics:sync-google` snapshots |
| Google Search Console | Access verification and search performance reads for that property |
| HubSpot CRM | Contact import batches and restarted scans |
| Facebook Lead Ads | Lead events for that Page; the webhook rejects the event and Meta may retry |
| Google Ads Lead Forms | New webhook submissions; Google may retry the submission later |
| WhatsApp Business | First-message lead creation for that phone number; Meta still receives a successful webhook acknowledgement |
| LinkedIn Lead Gen Forms | Signed lead notifications for that sponsored account |
| Snapchat Lead Ads | Signed lead notifications for that form |
| SEO & Web Performance platforms | Access checks and figure reads for that domain, page or site |
| Advertising platforms | Access checks and account figure reads for that ad account |

**Enable connection** restores the same configuration without authorizing it again at the provider. **Remove connection** remains available for a permanent delete. State changes require manage access for that connector category and are written to the integrations log; lead-capture changes are also written to the administration audit trail. Connector cards count only enabled connections, so disabling every connection of a category shows the card as not configured and the health check reports missing configuration. Disabling does not revoke provider-side access, delete data already captured, or cancel a paid provider subscription; revoke those at the provider when they must not be reused.

## Registry

On **Integration registry**, record a provider, a useful label, an optional HTTPS endpoint, its owner, and where its credentials are maintained. The registry deliberately stores no provider secret and does not change the provider's live configuration. Deactivating a registry row changes its documentation status only.

Keep credentials in the existing provider configuration:

| Provider | Credential/configuration source |
| --- | --- |
| VitalPBX | Server `.env` (`VITALPBX_API_*`) or an encrypted organization PBX profile in Contact Centre |
| TXTConnect | Server `.env` (`TXTCONNECT_*`); Module 09 handles sending and SMS logs |
| Microsoft 365 / Entra | Server `.env` (`ENTRA_*`) and the existing identity/knowledge settings |
| Qdrant | Server `.env` (`KNOWLEDGE_QDRANT_*`) and Module 18 |
| Facebook Lead Ads | Lead Capture; administrator-managed Meta credentials and organization-scoped Page mappings in Integration & API Management; values are encrypted in the database |
| Google Ads Lead Forms | Lead Capture; organization-scoped webhook connections, each with its own encrypted key |
| WhatsApp Business | Lead Capture; shared Meta webhook credentials and multiple organization-scoped WhatsApp Phone Number mappings |
| LinkedIn Lead Gen Forms | Lead Capture; administrator-managed webhook signing secret and multiple organization-scoped encrypted Lead Sync account subscriptions |
| Snapchat Lead Ads | Lead Capture; multiple organization-scoped encrypted Marketing API form connections |
| Google Analytics 4 | Analytics & Reporting; super-administrator-managed OAuth application and multiple organization-scoped property/refresh-token connections |
| Google Search Console | Analytics & Reporting; reuses the super-administrator-managed Google OAuth application with multiple organization-scoped property/refresh-token connections |
| HubSpot CRM | CRM Import; super-administrator-managed OAuth application and multiple organization-scoped contact-read account connections |
| SEO & Web Performance platforms | SEO & Web Performance; one standalone dialog per platform, each holding organization-scoped Bing Webmaster Tools, Semrush, Ahrefs, Moz Pro, Google PageSpeed Insights and Chrome UX Report connections with encrypted per-connection API keys |
| Advertising platforms | Advertising; one standalone dialog per platform, each holding organization-scoped Google Ads, Meta Ads, LinkedIn Ads, TikTok Ads, Microsoft Advertising, X Ads and Snapchat Ads connections with encrypted per-connection credentials |
| Analytics and behavioural platforms | Analytics & Reporting; one standalone dialog per platform, each holding organization-scoped Microsoft Clarity, Matomo, Hotjar, Plausible, Mixpanel, Amplitude, PostHog and Cloudflare connections with encrypted per-connection credentials |
| Social and media analytics platforms | Social & Media Analytics; one standalone dialog per platform, each holding organization-scoped Facebook Page Insights, Instagram Insights, LinkedIn Company Page, YouTube Analytics, TikTok Display API, X, Pinterest, WhatsApp Business Insights, Telegram Bot API and Bunny.net connections with encrypted per-connection credentials |
| USSD Manager | Separately operated service and its approved interface |

For secret rotation, issue a replacement credential with the provider, update it at that source, clear Laravel's configuration cache with `php artisan optimize:clear`, and verify the service. Revoke the previous provider credential after the replacement works. For API tokens created here, create a replacement token, update the client, then revoke the old token.

## Google Analytics 4 reporting

Only a super administrator can save the shared Google OAuth client ID and secret in the **Google Analytics 4** card on **Connector settings**. Register the displayed callback URI in Google Cloud, enable the Google Analytics Data API, and request only the `analytics.readonly` scope. A role with Analytics & Reporting manage access can add multiple GA4 property IDs and connect the Google accounts that can access them. A role with view access can request read-only reports for connected properties.

Choose **Load 28-day report** for a read-only channel report covering the last 28 complete days. It shows sessions, active users and conversions. The ERP stores the encrypted refresh token, not Google account credentials. **Disable connection** pauses reports and scheduled snapshots while keeping the property mapping and stored figures; **Remove connection** deletes the ERP's local token permanently — also revoke the app in Google Account permissions to revoke provider access. Adding a property, disabling or enabling a connection, and removing a connection are written to the integrations log with the organization, property ID and actor.

The connector is the configuration surface. Day-to-day viewing happens in Marketing & Digital Analytics → **Website & App Analytics**, described in Module 10. That page requests the same read-only report and stores one row per property, report menu, block, channel filter and period in `google_analytics_report_snapshots`; the hourly `analytics:sync-google` schedule refreshes only the properties whose mapping is set to hourly or daily, and realtime activity is read live and never stored. No ERP data is ever sent to Google Analytics.

## Google Search Console

Search Console reuses the shared Google OAuth application saved on the **Google Analytics 4** card, so only a super administrator changes provider credentials. Enable the Google Search Console API in the same Google Cloud project, register the callback URI shown in the Search Console dialog, and grant only the read-only `https://www.googleapis.com/auth/webmasters.readonly` scope. The connector never requests write access, never submits sitemaps and never changes indexing.

A role with Analytics & Reporting manage access adds one row per property on the **Google Search Console** card. Enter the exact property identifier: domain properties use `sc-domain:example.com`, while URL-prefix properties use the full URL exactly as Search Console lists it, including the protocol and any trailing slash. Adding the same identifier twice for one organization is ignored, and each row keeps an optional product label for product mapping.

Choose **Connect Google account** and authorize a Google user with Full or Restricted access to that property in Search Console. The callback stores the encrypted refresh token and immediately verifies access. **Verify site access** repeats the check at any time: it lists the account's verified properties, matches the stored identifier, then reads a settled Search performance window (the seven days ending three days ago, because Search Console reporting lags by about two days). Verification requires view access; connecting, disabling and removing require manage access. Each successful check records the verification time on the property and logs the granted Full or Restricted permission to the integrations log. Failed checks store a short, secret-free reason on the property, which is also visible on the card and in the integrations log.

If the connected account has no matching property, verify that the Google account has access to the exact property identifier. A verification that reads a valid window can succeed with zero Search performance rows.

Verification proves access; it is not the reporting screen. The full read-only figures — clicks, impressions, average CTR and average position for a settled 28-day window, the daily series, the top queries and the top pages — are stored as snapshots and row-level facts, and reported on **Marketing & Digital Analytics → Search & SEO** (`/marketing/search`), loaded by a role with `seo.mapping.manage` (or the earlier `marketing.analytics.manage`) or by the daily `analytics:sync-search-console` command. The same screen lists submitted sitemaps read-only and inspects one URL at a time on request with `seo.inspect`, storing the verdict, coverage, canonical and crawl time. The connector still uses only the read-only `webmasters.readonly` scope, never submits or removes a sitemap and never requests indexing.

This release proves access and stores the property mapping only. Search performance dashboards, sitemap submission, URL inspection and Google Business Profile data are not included, and no ERP data is sent to Google. **Disable connection** pauses verification and reads while keeping the Google account link, mapping and verification history; **Remove connection** deletes the ERP's encrypted token permanently — also revoke the ERP app in Google Account permissions to revoke provider access.

## HubSpot contact import

Only a super administrator can save the shared HubSpot OAuth client ID and secret in the **HubSpot CRM** card on **Connector settings**. Create a HubSpot OAuth app, register the displayed callback URI, and grant only `crm.objects.contacts.read` (in addition to the required OAuth scope). A role with CRM Import manage access can connect multiple HubSpot accounts; the person authorizing each app must have HubSpot's required app-install permission, typically Super Admin. Import actions also require `leads.create`. HubSpot now requires OAuth for multi-account integrations; do not use legacy private-app tokens.

Choose **Import next batch** to import up to 500 contacts at a time. Continue with subsequent batches when prompted. A scan can be restarted at any time to find newly added contacts or recover from a stale continuation cursor. Existing HubSpot contact IDs are skipped, and imported leads use the normal CRM lead-creation, scoring, duplicate review and audit flows. Contacts without a valid email address or phone are skipped. Missing names are stored as `HubSpot Contact`. This is a manual, one-way import: it does not update HubSpot, synchronize later changes automatically, or infer email/SMS marketing consent. Required custom CRM lead fields must be configured before importing.

**Disable connection** pauses imports while keeping the account authorization, import progress and previously imported leads; **Remove connection** deletes the ERP's local token permanently — also uninstall/revoke the app in HubSpot to revoke provider access. The HubSpot refresh token is encrypted in the organization connection.

## Google Calendar and Outlook sync

Only a super administrator can save the shared OAuth client ID and secret for Google Calendar and Outlook / Microsoft 365. Configure them in the **Google Calendar** and **Outlook Calendar** cards on **Connector settings**. Secrets are encrypted in the database; users authorize their own provider accounts from **Workspace → My Calendar**. One connection per user, provider and active organization is supported.

Register these exact redirect URI paths on the provider app, using the deployed HTTPS application host:

| Provider | Redirect URI |
| --- | --- |
| Google Calendar | `https://<ERP-host>/workspace/calendar/callback/google` |
| Outlook / Microsoft 365 | `https://<ERP-host>/workspace/calendar/callback/microsoft` |

Google requires the `openid`, `email`, `profile`, and `https://www.googleapis.com/auth/calendar.events` scopes. Microsoft requires delegated `openid`, `profile`, `email`, `offline_access`, `User.Read`, and `Calendars.ReadWrite` permissions. Both flows use OAuth state validation and PKCE. The ERP stores encrypted user tokens and sync cursors; it does not store provider passwords.

Personal events sync in both directions. If both sides changed an event since the last sync, the most recently modified version wins. Task and approval deadlines are published outward only and remain authoritative in the ERP; external edits are overwritten and external deletions are republished. Google sync uses the user's primary calendar. Microsoft sync covers the preceding 30 days through one year ahead. The scheduled `calendar:sync` command runs every five minutes and isolates failures by connection; run it manually for a one-off scan. The production Laravel scheduler must run `schedule:run` every minute.

Users can also choose **Sync now** from My Calendar. Provider failures produce a correlation ID and sanitized integration log entry. Disconnecting deletes local connection credentials and mappings while preserving ERP events and leaving existing provider events untouched. Users must separately revoke app access with Google or Microsoft if they want to withdraw provider consent.

## Microsoft Webmaster

Bing Webmaster Tools reporting is available through the **Bing Webmaster Tools** card in **SEO & Web Performance**. It uses the documented Bing Webmaster JSON API with the API key an account owner generates under Bing Webmaster Tools → Settings → API access, plus the verified site URL exactly as Bing lists it. The record-level `GetRankAndTrafficStats` figures shown are the provider's own click and impression totals; they are not recomputed by the ERP.

The retired legacy SOAP and POX webmaster APIs are never called. Microsoft Advertising is a separate advertising connector, described below.

## SEO and advertising platform connectors

**Connector settings** includes four read-only connector groups: **SEO & Web Performance** with six platforms, **Advertising** with seven, **Analytics & Reporting** with eight analytics and behavioural platforms alongside the GA4 and Search Console cards described above, and **Social & Media Analytics** with ten social and media measurement platforms. Combined with GA4 and Search Console they cover the marketing measurement surface without adding a second settings page. Each group also has a read-only board in **Marketing & Digital Analytics → Connector Insights**, and every account has a report page under **Connector Reporting**; see [Where the stored figures appear](#where-the-stored-figures-appear).

Select the provider card, then **Add connection** and enter the account identifier plus the credentials that platform requires. A connection belongs to the active organization, an optional label makes several accounts distinguishable, and credentials are stored encrypted. Open **Replace credentials** to rotate them: leave a field blank to keep its saved value, and change at least one field. Saved secrets are never rendered back to the browser, not even masked, and they never appear in the integrations log, health history or validation messages.

**Check status** on a connection performs an explicit read-only request with the saved credentials, then stores the provider's account-level summary, the figures it returned, and the check timestamp. Failures are written to that connection as a sanitized message plus a correlation ID in `storage/logs/integrations.log`; provider response bodies are not stored. **Disable connection** keeps the credentials and last figures while blocking checks, and **Enable connection** restores them without re-entering credentials. **Remove connection** deletes the stored credentials permanently; revoke the key or token at the provider as well when it must not be reused.

These connectors never write to a provider, never send ERP records outward, and never create campaigns, budgets or audiences. They store aggregate account figures only — not row-level provider data — and they do not add new dashboards in this release; the latest figures are shown on the connector card. Provider subscriptions, API entitlements and rate limits still apply, and a platform may require a paid plan or an approved developer app before its key works.

| Platform | Account identifier | Credentials you supply |
| --- | --- | --- |
| Bing Webmaster Tools | Verified site URL exactly as Bing lists it | API key |
| Semrush | Bare domain, such as `example.com` | API key |
| Ahrefs | Domain or subdomain target | API token with Site Explorer access |
| Moz Pro | Bare domain | Access ID and secret key |
| Google PageSpeed Insights | Page URL | API key |
| Chrome UX Report | Page or origin URL | API key |
| Google Ads | Numeric customer ID | Developer token, OAuth client ID, client secret, refresh token, optional manager (login) customer ID |
| Meta Ads | Ad account ID with or without the `act_` prefix | System user access token, optional app secret and Graph API version |
| LinkedIn Ads | Numeric sponsored ad account ID | Access token with `r_ads` and `r_ads_reporting`, optional API version |
| TikTok Ads | Advertiser ID | Access token |
| Microsoft Advertising | Numeric account ID | Developer token, OAuth client ID, client secret and refresh token |
| X Ads | Ad account ID | Consumer key, consumer secret, access token and access token secret (requests are signed with OAuth 1.0a) |
| Snapchat Ads | Ad account ID | Access token |

A role with `integrations.category.seo_insights.view` or `integrations.category.advertising.view` sees that group and its saved connections; the matching `.manage` permission is required to add, rotate, disable, enable, remove or check a connection. The Administrator role receives both permissions when the additive identity seeder runs.

A saved Google Ads or Meta Ads connection can also report its daily campaign figures, read-only, on **Marketing & Digital Analytics → Advertising**: a user with `ads.mapping.manage` maps the connection there, names the product and chooses the attribution window, and the page then reads campaigns, ad groups/ad sets and ads with the same stored credentials. The connector card keeps its account-level summary and **Check access** behaviour; the advertising page adds the per-grain history, spend in the account's own currency and the exchange-rate conversion described in the [Module 10 guide](module-ten.md#advertising-performance-read-only). Neither surface can create a campaign, change a budget or publish an ad.

## Analytics and behavioural platform connectors

The **Analytics & Reporting** group holds the Google Analytics 4 and Google Search Console cards described above plus eight read-only analytics connectors: Microsoft Clarity, Matomo, Hotjar, Plausible, Mixpanel, Amplitude, PostHog and Cloudflare. They behave like the SEO and advertising cards: each card opens its own standalone configuration dialog for that one platform, where you add one or more organization-scoped connections and choose **Check access** to read that account's figures with the saved credentials.

| Platform | Account identifier | Credentials you supply | What a check reads |
| --- | --- | --- | --- |
| Microsoft Clarity | Project ID | Data export API token | Sessions, bot sessions and distinct users for the last 24 hours of live insights |
| Matomo | Numeric `idSite` | Matomo HTTPS URL and `token_auth` | Visits summary for the last seven complete days: visits, actions, actions per visit and bounce rate |
| Hotjar | Numeric site ID | API key | Survey count for the site |
| Plausible | Site ID exactly as Plausible lists it, usually the bare domain | Stats API key | Visitors, page views, bounce rate and average visit duration for the last seven complete days |
| Mixpanel | Numeric project ID | Service account username and secret, optional data region | Top events recorded today |
| Amplitude | Numeric project ID | API key and secret key, optional data region | Tracked event taxonomy with the weekly top event and its volume |
| PostHog | Numeric project ID | Personal API key, optional data region | Project name and the event count for the last seven days |
| Cloudflare | 32-character zone ID | API token with Zone → Analytics → Read | Requests, page views, threats and bandwidth for the last seven complete days |

Provider limits shape what can be shown. Microsoft Clarity data export tokens are scoped to one project and the export API allows 10 requests per project per day, so use **Check access** sparingly; heatmaps and recordings stay in the Clarity UI. Hotjar publishes only survey data over its API, so heatmaps and recordings are not read here, and Hotjar is now part of Contentsquare: connect an existing Hotjar site with an API key, because new accounts are created on Contentsquare instead. Matomo is usually self-hosted, so the installation URL is required, must use HTTPS, and must point at the Matomo root without `index.php` — `token_auth` travels in the request query string. Mixpanel, Amplitude and PostHog read one project per connection and select `eu` (or Mixpanel `in`) as the data region when the project is stored outside the US default. Cloudflare reads the GraphQL analytics API for a single zone.

A role with `integrations.category.analytics.view` sees the whole group and its saved connections; `.manage` is required to add, rotate, disable, enable, remove or check a connection. The Administrator role receives both permissions when the additive identity seeder runs.

## Social and media analytics platform connectors

The **Social & Media Analytics** group adds ten read-only connectors that complement Social Media Management: Facebook Page Insights, Instagram Insights, LinkedIn Company Page, YouTube Analytics, TikTok Display API, X (Twitter) Analytics, Pinterest Analytics, WhatsApp Business Insights, Telegram Bot API and Bunny.net. They use the same standalone per-platform dialog, card and **Check access** behaviour as the other read-only groups, and they never publish posts, send messages, change Page settings or alter CDN configuration.

| Platform | Account identifier | Credentials you supply | What a check reads |
| --- | --- | --- | --- |
| Facebook Page Insights | Numeric Page ID | Page access token with the ANALYZE task, `read_insights` and `pages_read_engagement` | Page name, followers, Page likes and Page post engagement for the last seven complete days |
| Instagram Insights | Numeric Instagram professional account ID | Instagram Graph token with `instagram_basic` and `instagram_manage_insights` | Account handle, followers, published posts and total reach for the last seven complete days |
| LinkedIn Company Page | Numeric organization ID | Access token approved for the Community Management API, issued to a Page admin | Page impressions, members reached, engagement actions, clicks and follower counts |
| YouTube Analytics | Channel ID starting with `UC` | OAuth client ID, client secret and refresh token with `yt-analytics.readonly` | Views, watch time, average view duration, subscribers gained and total subscribers |
| TikTok Display API | `open_id` from the authorisation flow | TikTok user access token with `user.info.basic` and `user.info.stats` | Display name, followers, total likes and published videos |
| X (Twitter) Analytics | Handle without the leading `@` | App bearer token | Account, followers, following, post count plus impressions, likes, reposts and replies across the 50 most recent posts |
| Pinterest Analytics | Pinterest username | Pinterest API v5 token with `user_accounts:read` and analytics scope | Account, followers, following, impressions, engagement and outbound clicks for the last seven complete days |
| WhatsApp Business Insights | Numeric WhatsApp Business Account (WABA) ID | System user token with `whatsapp_business_management` | Messages sent, delivered and read plus the read rate for the last seven complete days |
| Telegram Bot API | Numeric bot ID | Bot token from @BotFather | Bot identity, whether a webhook is configured and the pending update count |
| Bunny.net | Numeric pull zone ID | Account API key, sent in the `AccessKey` header | Requests, bandwidth, bytes served from cache and cache hit rate for the last seven complete days |

Provider limits shape what can be shown. Meta retires Page Insights metrics on a schedule, so the Facebook connector verifies the Page and follower figures first and adds the engagement figure only when Meta still returns that metric. Instagram Insights needs a professional account linked to a Facebook Page. LinkedIn reports Page share statistics as lifetime totals rather than a rolling window, and the API requires the token to be approved for community management. YouTube needs a refreshed OAuth token per check, which is why the connector stores an OAuth client and a read-only refresh token; YouTube also reports analytics with a short lag, so the most recent day or two may be incomplete. TikTok access tokens expire after 24 hours, so replace them under **Replace credentials** when a check starts failing. X returns impression metrics only on a paid access tier. Pinterest account analytics stay subject to Pinterest approving the app. WhatsApp messaging analytics cover Cloud API numbers only, so delivery and read totals for numbers migrated to another product family are not included. The Telegram Bot API has no analytics endpoint at all: the check confirms the bot and its webhook, and interaction counts remain in the application that receives the updates. Bunny.net statistics are read per pull zone, so a Stream library reports through the pull zone that serves it.

A connection stores the account identifier, so the check confirms that the stored credentials belong to that account where the provider allows it: TikTok returns its `open_id`, Telegram returns its bot ID, Pinterest returns its username, and the others are scoped by the token itself. A mismatch fails the check instead of recording figures for a different account.

A role with `integrations.category.social_analytics.view` sees the whole group and its saved connections; `.manage` is required to add, rotate, disable, enable, remove or check a connection. The Administrator role receives both permissions when the additive identity seeder runs.

### Where the stored figures appear

Each read-only group also reports on **Marketing & Digital Analytics → Connector Insights** (`/marketing/insights`). The board reads the snapshot **Check access** stores on the connection, so the figures a check returns stay available after the dialog is closed instead of living only in the connector card. It has one tab per group plus an **All groups** summary, compares accounts on their headline figure, totals a countable metric across accounts in the same group, lists failing checks with their stored error, and offers a **Refresh figures** action that re-runs the documented check for every enabled connection the user manages in that group.

**Marketing & Digital Analytics → Connector Reporting** (`/marketing/connectors`) is the reporting home per account. Every access check, insight refresh and report refresh appends its figures to a stored reading, so each connection has a report page with its latest figures, the change against the previous reading, a trend line and the stored reading history. The dashboard also lists Google Analytics 4 and Google Search Console properties with links to their own screens, and the lead-capture and CRM-import connectors with the leads they delivered into the CRM.

Access needs `marketing.analytics.view` plus the group's category view permission; the refresh and load actions follow that group's category manage permission, and lead counts also need `leads.view`. Google Analytics keeps its dedicated **Website & App Analytics** page because it stores a 28-day history, and Search Console properties report on **Search & SEO**; both are linked from Connector Reporting. The connectors in this module still never write to a provider, and no screen renders a credential. The dashboard walkthroughs are in [Module 10](module-ten.md#connector-insights-read-only).

## Social lead connector setup

Configure Facebook Lead Ads, Google Ads Lead Forms, WhatsApp Business, LinkedIn Lead Gen Forms, and Snapchat Lead Ads from their cards on **Connector settings**. Each card opens its connector dialog and shows only the controls allowed by your role. Every Page, webhook, number, account and form row can be disabled and re-enabled without deleting it, as described in [Disabling a connection without deleting it](#disabling-a-connection-without-deleting-it). The **Lead capture connectors** tab in Social Media Management routes directly to **Connector settings**. The Social Media Manager role receives Lead Capture view/manage access. Shared Meta and LinkedIn app secrets remain super-administrator-only.

## Connectivity checks

Choose **Check status** on **Connector settings** for an explicit, read-only probe. VitalPBX reads the tenant endpoint; Microsoft checks public OpenID discovery; Qdrant reads collection metadata; TXTConnect checks endpoint reachability without sending an SMS. Facebook Lead Ads uses the active organization's Page credential for a read-only Graph API identity request; it does not fetch lead data or verify lead retrieval permissions or webhook delivery. Google Ads Lead Forms, WhatsApp Business, LinkedIn Lead Sync, and Snapchat Lead Ads display whether local configuration exists; their incoming webhook delivery is not probed. Google Analytics 4, Google Search Console, and every SEO, advertising, analytics, social and media analytics platform connection are verified from their own cards with their saved read-only credentials, not by this probe. A successful response confirms only that an endpoint responded, not that every provider operation is authorized. USSD and custom URLs are not contacted because the ERP has no approved protocol for them. Arbitrary registry URLs are never probed.

Each check stores provider, result, HTTP status, latency, operator, and correlation ID in the organization health history and `storage/logs/integrations.log`. Logs omit API keys, bearer tokens, SMS bodies and provider response bodies. A configuration-missing result means required local settings are absent or the check is intentionally unsupported.

## Scoped API tokens

On **API tokens**, an authorized user can issue and revoke their own Sanctum tokens. Select only the required scopes and an expiry of 1–365 days. The plaintext token is displayed once; copy it into the consuming service's secret store. Use it as `Authorization: Bearer <token>`.

| Scope | Route |
| --- | --- |
| `profile:read` | `GET /api/user` |
| `leads:create` | `POST /api/v1/leads` |
| `tickets:create` | `POST /api/v1/tickets` |
| `tickets:reply` | `POST /api/v1/tickets/{ticket}/replies` |

API scopes are an additional limit: the account must remain active, retain the required ERP permissions, and have organization access. API endpoints also have rate limits. Existing website capture and signed PBX event endpoints keep their separate authentication methods.

## Boundaries

This module adds a registry, scoped API token management, health history, integration logging, GA4 read-only reporting, read-only Google Search Console property verification, read-only SEO, advertising, analytics, social and media analytics platform connectors, a manual HubSpot contact import, and per-user Google/Outlook calendar sync. Provider adapters remain in their existing modules. It does not provide generic inbound/outbound webhook authoring, event delivery receipts, USSD API integration, universal credential vault/rotation, a generic dead-letter system, a queue dashboard, continuous HubSpot synchronization, or marketing performance dashboards for the new platform connectors. Those require approved provider protocols and operational policies before implementation.

## Install and update

Locally, run:

```sh
php artisan migrate
php artisan db:seed --class=IdentitySeeder
php artisan optimize:clear
```

The migrations enable Module 21, create the organization registry, health-history, calendar and marketing platform connection tables, add encrypted OAuth settings/connections for GA4, Google Search Console, HubSpot, Google Calendar and Microsoft Calendar, and add an `is_active` state to every organization connection row so a connection can be disabled without being deleted. Calendar connections are unique per provider/user/organization. The seeder adds category permissions while preserving existing Administrator role grants. In production, back up the database first, deploy the code, then run the same commands as the site's PHP account; keep `.env` and provider secrets server-specific. Configure the Laravel scheduler as described above so calendar sync runs every five minutes.
