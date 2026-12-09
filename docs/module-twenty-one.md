# Module 21 — Integration & API Management

**Edition:** 7 December 2026 · **Local status:** Installed

Open the standalone **Integration & API Management** sidebar group. Each submenu item opens its own page: **Status overview**, **Connector settings**, **Integration registry**, **API tokens**, or **Health history**. Registry, token and health links appear only when permitted. Connector cards are grouped into **Lead Capture**, **CRM Import**, **Analytics & Reporting**, and **Platform & API**; open **Connector settings** to configure them. Each category has separate view and manage permissions that can be assigned to roles in **Administration → Roles and Permissions**.

This group is the single home for connector and API integration settings. Other module menus, including Marketing & Digital Analytics, do not repeat connector or API configuration links; they show their own data pages and point here, or to the specific card page, when configuration is missing.

View access shows connector status and saved connection identifiers; manage access allows the role to connect or remove accounts. Users with explicit category permissions see only their granted categories. Existing global `integrations.view` and `integrations.manage` grants remain compatible. Shared provider OAuth/app secrets remain super-administrator-only, and HubSpot imports additionally require `leads.create`. The Administrator role receives all new permissions after running the additive identity seeder.

Organization-scoped connectors support multiple accounts/properties/forms, with no application-defined connection cap. Provider quotas and limits still apply.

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
| HubSpot CRM | CRM Import; super-administrator-managed OAuth application and multiple organization-scoped contact-read account connections |
| USSD Manager | Separately operated service and its approved interface |

For secret rotation, issue a replacement credential with the provider, update it at that source, clear Laravel's configuration cache with `php artisan optimize:clear`, and verify the service. Revoke the previous provider credential after the replacement works. For API tokens created here, create a replacement token, update the client, then revoke the old token.

## Google Analytics 4 reporting

Only a super administrator can save the shared Google OAuth client ID and secret in the **Google Analytics 4** card on **Connector settings**. Register the displayed callback URI in Google Cloud, enable the Google Analytics Data API, and request only the `analytics.readonly` scope. A role with Analytics & Reporting manage access can add multiple GA4 property IDs and connect the Google accounts that can access them. A role with view access can request read-only reports for connected properties.

Choose **Load 28-day report** for a read-only channel report covering the last 28 complete days. It shows sessions, active users and conversions. The ERP stores the encrypted refresh token, not Google account credentials. Disconnecting removes the ERP's local token; also revoke the app in Google Account permissions to revoke provider access. Adding a property and removing a connection are written to the integrations log with the organization, property ID and actor.

The connector is the configuration surface. Day-to-day viewing happens in Marketing & Digital Analytics → **Website & App Analytics**, described in Module 10. That page requests the same read-only report and stores the aggregate result in `google_analytics_snapshots`; the hourly `analytics:sync-google` schedule refreshes only the properties whose mapping is set to hourly or daily. No ERP data is ever sent to Google Analytics.

## HubSpot contact import

Only a super administrator can save the shared HubSpot OAuth client ID and secret in the **HubSpot CRM** card on **Connector settings**. Create a HubSpot OAuth app, register the displayed callback URI, and grant only `crm.objects.contacts.read` (in addition to the required OAuth scope). A role with CRM Import manage access can connect multiple HubSpot accounts; the person authorizing each app must have HubSpot's required app-install permission, typically Super Admin. Import actions also require `leads.create`. HubSpot now requires OAuth for multi-account integrations; do not use legacy private-app tokens.

Choose **Import next batch** to import up to 500 contacts at a time. Continue with subsequent batches when prompted. A scan can be restarted at any time to find newly added contacts or recover from a stale continuation cursor. Existing HubSpot contact IDs are skipped, and imported leads use the normal CRM lead-creation, scoring, duplicate review and audit flows. Contacts without a valid email address or phone are skipped. Missing names are stored as `HubSpot Contact`. This is a manual, one-way import: it does not update HubSpot, synchronize later changes automatically, or infer email/SMS marketing consent. Required custom CRM lead fields must be configured before importing.

Disconnecting removes the ERP's local token; also uninstall/revoke the app in HubSpot to revoke provider access. The HubSpot refresh token is encrypted in the organization connection.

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

The Microsoft/Bing Webmaster reporting connector is deferred. Microsoft documents that the legacy SOAP and POX APIs were retired on 31 August 2026, while the current REST reporting endpoints could not be verified in its public API documentation. The ERP does not call retired or guessed endpoints. Revisit this connector when Microsoft publishes a verifiable current reporting contract.

## Social lead connector setup

Configure Facebook Lead Ads, Google Ads Lead Forms, WhatsApp Business, LinkedIn Lead Gen Forms, and Snapchat Lead Ads from their cards on **Connector settings**. Each card opens its connector dialog and shows only the controls allowed by your role. The **Lead capture connectors** tab in Social Media Management routes directly to **Connector settings**. The Social Media Manager role receives Lead Capture view/manage access. Shared Meta and LinkedIn app secrets remain super-administrator-only.

## Connectivity checks

Choose **Check status** on **Connector settings** for an explicit, read-only probe. VitalPBX reads the tenant endpoint; Microsoft checks public OpenID discovery; Qdrant reads collection metadata; TXTConnect checks endpoint reachability without sending an SMS. Facebook Lead Ads uses the active organization's Page credential for a read-only Graph API identity request; it does not fetch lead data or verify lead retrieval permissions or webhook delivery. Google Ads Lead Forms, WhatsApp Business, LinkedIn Lead Sync, and Snapchat Lead Ads display whether local configuration exists; their incoming webhook delivery is not probed. A successful response confirms only that an endpoint responded, not that every provider operation is authorized. USSD and custom URLs are not contacted because the ERP has no approved protocol for them. Arbitrary registry URLs are never probed.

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

This module adds a registry, scoped API token management, health history, integration logging, GA4 read-only reporting, a manual HubSpot contact import, and per-user Google/Outlook calendar sync. Provider adapters remain in their existing modules. It does not provide generic inbound/outbound webhook authoring, event delivery receipts, USSD API integration, universal credential vault/rotation, a generic dead-letter system, a queue dashboard, continuous HubSpot synchronization, or Microsoft Webmaster reporting. Those require approved provider protocols and operational policies before implementation.

## Install and update

Locally, run:

```sh
php artisan migrate
php artisan db:seed --class=IdentitySeeder
php artisan optimize:clear
```

The migrations enable Module 21, create the organization registry and health-history tables, and add encrypted OAuth settings/connections for GA4, HubSpot, Google Calendar and Microsoft Calendar. Calendar connections are unique per provider/user/organization. The seeder adds category permissions while preserving existing Administrator role grants. In production, back up the database first, deploy the code, then run the same commands as the site's PHP account; keep `.env` and provider secrets server-specific. Configure the Laravel scheduler as described above so calendar sync runs every five minutes.
