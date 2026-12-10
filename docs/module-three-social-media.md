# Top-level Module 3 — Social Media Management

**Status:** Installed locally for planning, manual activity capture, and inbound CRM leads from Facebook Lead Ads, Google Ads Lead Forms, WhatsApp Business, LinkedIn Lead Gen Forms, and Snapchat Lead Ads when their provider webhooks are configured. TikTok Lead Generation is not connected.

The Social Media Management sidebar contains these 14 destinations:

1. Social Media Dashboard
2. Connected Accounts
3. Unified Social Inbox
4. Posts & Publishing
5. Content Calendar
6. Comments & Engagement
7. Social Leads
8. Campaign Management
9. Content Library
10. Social Listening
11. Team Assignments
12. Approval Workflows
13. Social Analytics
14. Automation Rules

Use **Integration & API Management → Connector settings → Lead Capture** for provider connections.

## Plan content and handle incoming activity

1. In **Connected Accounts**, save an account profile for the platform you plan to use. In **Content Library**, upload the private assets staff need for the plan.
2. In **Posts & Publishing**, create a draft, set the planned date and submit it for review. An authorized reviewer decides in **Approval Workflows**. Use **Content Calendar** to review planned dates and statuses. Publication itself takes place on the provider platform.
3. In **Unified Social Inbox**, record a conversation. Use **Comments & Engagement** for comments or interactions and **Social Listening** for mentions. Update status, assign an owner or add a response note. Response notes stay internal.
4. Use **Team Assignments** to manage responsibility and **Automation Rules** to route manually recorded items using local matching rules. Use **Social Leads** to capture a prospect in CRM and set consent only when the person gave it.
5. Open **Campaign Management** for campaign context and **Social Analytics** for local counts. Use Marketing's **Connector Insights** or **Connector Reporting** for stored provider measurement figures where a read-only connection is configured.

## What is available

- Organization-scoped account profiles, inbox items, draft posts, private content assets, local assignment rules and workspace preferences.
- Internal status updates, assignments, response notes and post approval decisions.
- Manual social lead capture into CRM. Email/SMS marketing consent is recorded only when the operator explicitly checks the matching opt-in box.
- Facebook Lead Ads webhook imports into CRM when the server operator configures Meta access and maps each Facebook Page to an active ERP organization. Imported leads appear in Social Leads and CRM; webhook retries are deduplicated.
- Google Ads Lead Form webhook submissions are validated with an organization-specific encrypted key, deduplicated, and imported into CRM.
- WhatsApp Business creates one CRM lead for the first inbound message from each contact on each mapped business number. The connector does not save message contents or outbound status events.
- LinkedIn Lead Sync subscribes to sponsored leads for an organization’s advertising account, verifies LinkedIn webhook challenges/signatures, fetches the submitted response, and deduplicates notifications.
- Snapchat Lead Ads creates a provider webhook integration for one selected form, verifies Snapchat’s HMAC signature, and deduplicates by lead ID.
- Campaign Management reuses the Module 10 marketing campaign register.
- Local reports summarize planned posts, captured inbox activity and social leads.

## Provider boundary

These connections are limited to inbound Facebook Lead Ads, Google Ads lead forms, WhatsApp Business messages, LinkedIn Lead Gen Forms, and Snapchat Lead Ads. They do not publish posts, run campaigns, send replies, or import advertising analytics. Instagram, X, and TikTok are not connected for posting, replies or lead import; their account figures can be read through the read-only Social & Media Analytics connectors described below. Account profiles remain separate from provider authorization; approval is an internal review only.

Social connector configuration is managed centrally from **Integration & API Management → Connector settings → Lead Capture**. The **Lead capture connectors** tab of the social workspace opens the central integration area; choose a provider card to open its configuration dialog. Roles can be granted separate Lead Capture view and manage permissions from **Administration → Roles and Permissions**. View access does not permit changing connection settings. Shared Meta and LinkedIn app secrets remain super-administrator-only, and existing `social.settings.manage` access remains supported. A locally configured status does not confirm that an external provider is delivering webhooks.

### Configure Facebook Lead Ads

1. A super administrator opens the **Facebook Lead Ads** card in **Integration & API Management** and saves the Meta App ID, App Secret, Verify Token, and Graph API version. Secrets are encrypted in the database and never displayed after saving. Register the displayed OAuth callback URI in the Meta app.
2. A Social Media Manager selects the active organization, chooses **Connect Facebook and fetch Pages**, grants the requested Page listing and lead retrieval permissions, then selects the Page by name and ID. Page access credentials are retained encrypted; each Page ID can be mapped to only one ERP organization.
3. Register the displayed webhook callback URL in Meta for the Page `leadgen` field and use the same Verify Token. Grant the Meta app lead retrieval access for each Page.
4. Submit a test lead from each Page. Verify it appears in the mapped organization's Social Leads/CRM views. **Connector settings** shows whether the active organization has a Page mapping and offers a read-only Page credential check; it does not verify webhook delivery or lead retrieval permission. Existing manual Page setup remains available under the advanced option.

Meta OAuth requires a publicly reachable HTTPS application URL and the exact callback URI registered in the Meta app. Localhost is not reachable by Meta for OAuth callbacks or webhook delivery.

### Configure Google Ads Lead Forms

1. A Social Media Manager opens the **Google Ads Lead Forms** card in **Integration & API Management**, creates an organization-specific webhook key, and copies the displayed HTTPS webhook URL.
2. In Google Ads, add the URL and identical key to each lead form's webhook integration. Use **Send test data** to verify the endpoint; test leads are acknowledged but are not created in CRM.
3. Real submissions are stored as `google_ads` CRM leads. The connector validates the Google key, deduplicates by Google lead ID, and does not infer email or SMS marketing consent.

The endpoint must be publicly reachable over HTTPS. This integration handles lead form submissions only; it does not connect Google Ads campaign management or reporting.

### Configure LinkedIn Lead Gen Forms

1. A Super Admin saves the approved LinkedIn application's client secret in the **LinkedIn Lead Gen Forms** card in **Integration & API Management**. This shared secret validates webhook challenges and `X-LI-Signature` request signatures.
2. A Social Media Manager enters an access token issued for the approved Lead Sync product with the `r_marketing_leadgen_automation` scope and the sponsored advertising account URN (`urn:li:sponsoredAccount:<ID>`).
3. Saving subscribes that account to sponsored lead notifications. LinkedIn validates the generated webhook URL before sending notifications. The endpoint fetches the associated Lead Form Response, ignores test leads, acknowledges lead-deletion notifications without deleting CRM records, and imports new submissions into the active organization.
4. Reconnect or rotate the access token before it expires. Removing the integration also removes its LinkedIn notification subscription.

The callback must be publicly reachable over HTTPS. LinkedIn notifications require both the app-secret signature and the per-organization callback key. The connector processes push notifications and retries; it does not yet backfill missed notifications after an extended outage. Keep LinkedIn API credentials out of chat and source control.

### Configure Snapchat Lead Ads

1. A Social Media Manager enters a Snapchat Marketing API access token, ad account ID, and lead generation form ID/name in the **Snapchat Lead Ads** card in **Integration & API Management**. The account token must have Organization Admin access to the ad account.
2. Saving creates a Snapchat public webhook integration for that form and stores the returned HMAC secret encrypted. The displayed callback URL must be publicly reachable over HTTPS.
3. Snapchat sends form submissions directly to the callback. Valid signatures are required; submissions are deduplicated by lead ID and imported into CRM.
4. **Disable connection** pauses lead capture for that form while keeping the webhook integration and signing secret; **Enable connection** resumes it. Disconnecting removes the remote Snapchat webhook integration and the local token/signing secret. Existing CRM leads remain, and disabling never deletes captured leads.

This connection covers lead capture only; it does not import Snapchat reporting or manage campaigns. Multiple Snapchat forms and ad accounts can be connected for the same organization.

### Configure WhatsApp Business

1. An Administrator configures the shared Meta App Secret and Verify Token in the **Facebook Lead Ads** card in **Integration & API Management**.
2. A Social Media Manager maps the WhatsApp Cloud API Phone Number ID to the active ERP organization. The same number cannot be mapped to multiple organizations.
3. In the Meta app, use the displayed callback URL and Verify Token for the WhatsApp Business Account webhook and subscribe to the `messages` field. Meta requests are verified using the shared App Secret.
4. The first inbound message from a contact creates one CRM lead for that contact and business number. Later messages and delivery-status notifications do not create additional leads. Message text is not stored; contact details are imported only when present in the webhook payload.

The WhatsApp callback must be publicly reachable over HTTPS. CRM leads imported from WhatsApp do not automatically grant email or SMS marketing consent.

Imported records include their provider and available form/campaign identifiers. No connector infers email or SMS marketing consent from a lead submission. Do not enable a provider mapping until its organization and lead access have been verified.

## Social and media analytics

Reading provider figures is separate from this workspace. **Integration & API Management → Connector settings → Social & Media Analytics** holds ten read-only connectors — Facebook Page Insights, Instagram Insights, LinkedIn Company Page, YouTube Analytics, TikTok Display API, X (Twitter) Analytics, Pinterest Analytics, WhatsApp Business Insights, Telegram Bot API and Bunny.net — with their own view and manage permissions. They only read account-level figures: they never create posts, reply to messages, change Page settings or alter CDN configuration, and those figures do not appear in this module's reports in this release. Their stored figures are reviewed on **Marketing & Digital Analytics → Connector Insights → Social & Media Analytics**, which compares accounts and can refresh every enabled connection the viewer manages. Identifiers, credentials and provider limits are described in the [Integration & API guide](module-twenty-one.md#social-and-media-analytics-platform-connectors).

## Local setup

From the Laravel project root:

```sh
php artisan migrate --path=database/migrations/2026_10_20_300000_install_top_level_social_media_management.php
php artisan migrate --path=database/migrations/2026_12_07_152000_create_facebook_lead_integration_settings.php
php artisan migrate --path=database/migrations/2026_12_07_154500_add_meta_app_id_to_facebook_lead_settings.php
php artisan migrate --path=database/migrations/2026_12_07_160000_create_google_ads_lead_settings.php
php artisan migrate --path=database/migrations/2026_12_07_162000_create_whatsapp_business_numbers.php
php artisan migrate --path=database/migrations/2026_12_07_170000_create_linkedin_lead_integration_settings.php
php artisan migrate --path=database/migrations/2026_12_07_171000_create_snapchat_lead_integration_settings.php
php artisan db:seed --class=IdentitySeeder
```

The migrations create organization-scoped tables for account profiles, posts, inbox items, assets, assignment rules, settings, and Facebook Page connections, and enable the `social_media` module. The seeder adds the `Social Media Manager` role and its scoped social permissions. CRM lead capture also requires CRM to be enabled and the user to have `leads.view` and `leads.create`.

Do not place platform passwords or API tokens in the account-profile fields. Asset uploads are kept on Laravel's private local disk and served through an organization-scoped download route.
