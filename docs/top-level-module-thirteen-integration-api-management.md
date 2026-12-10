# Top-level Module 13 — Integration & API Management

**Status:** Available locally. This guide follows the live sidebar group and cross-references the fuller sequential [Module 21 integration and API guide](module-twenty-one.md) for per-provider setup, credential sources and secret rotation.

## Menu

The sidebar groups the entries below. **Status overview** and **Connector settings** are shown whenever the module is available and the user holds any integration permission; **Integration registry**, **API tokens** and **Health history** are added only for a user who may read platform and API configuration:

1. Status overview — `/integrations/status`
2. Connector settings — `/integrations/connectors`
3. Integration registry — `/integrations/registry`
4. API tokens — `/integrations/api-tokens`
5. Health history — `/integrations/health`

Connector cards on **Connector settings** are grouped into **Lead Capture**, **CRM Import**, **Analytics & Reporting**, **SEO & Web Performance**, **Advertising**, **Social & Media Analytics** and **Platform & API**. Each category has its own view and manage permission, and a user with explicit category grants sees only those categories.

## What lives here

- **Status overview:** the organization-wide picture of which connectors are configured, which connections are enabled or disabled, and what the newest access check reported.
- **Connector settings:** provider-specific configuration dialogs. Supported organization connections can be added, checked, paused, resumed or removed. Labels vary by provider. Multiple accounts, properties or forms are supported per connector; the application sets no connection cap, though provider quotas still apply.
- **Integration registry:** documentation-only rows recording a provider, label, optional HTTPS endpoint, owner and where its credentials are maintained. The registry stores no secret and never probes an arbitrary endpoint.
- **API tokens:** scoped Sanctum tokens a user issues for their own account with an expiry of 1–365 days. The plaintext value is shown once and used as `Authorization: Bearer <token>`.
- **Health history:** every check result with its provider, result, HTTP status, latency, operator and correlation ID, also written to `storage/logs/integrations.log` without keys, bearer tokens, message bodies or provider response bodies.

## Common workflows

- **Disable before removing.** **Disable connection** keeps the saved credentials, provider link, mapping and stored history but stops new provider activity for that connection, for example the figures in **Marketing & Digital Analytics → Website & App Analytics** or lead events for that Page. **Enable connection** restores the same configuration without a new provider authorization. **Remove connection** deletes it permanently.
- **Check a connection.** Where offered, use the provider-specific check to record what the credentials can access. Most lead connectors display local configuration, so confirm actual delivery with an authorized submission.
- **Rotate a secret.** Issue a replacement credential at the provider, update it at the source recorded on the registry, run `php artisan optimize:clear`, verify the connection, then revoke the previous credential. For an API token, create the replacement, update the client, then revoke the old token.
- **Scope an API token.** Grant only the scopes a client needs: `profile:read` for `GET /api/user`, `leads:create` for `POST /api/v1/leads`, `tickets:create` for `POST /api/v1/tickets` and `tickets:reply` for `POST /api/v1/tickets/{ticket}/replies`. Scopes are an additional limit: the account must stay active, keep the matching ERP permission and retain organization access, and the API routes keep their own rate limits.

## Set up and verify a connector

1. Switch to the organization that owns the connection. Open **Connector settings**, find the provider card and open its configuration dialog. Ask a super administrator to register the shared provider application where required.
2. Add the property, account, business number, Page or form the organization uses. Complete OAuth authorization or the provider-side setup described for that connector. Record an owner in the **Integration registry** where appropriate.
3. Open **Status overview** to confirm local setup, then run **Check access** or the provider-specific verification where offered. Use **Health history** for the time, outcome and correlation ID. A local setup status and an access check have different meanings.
4. Verify a permitted example in the destination. Look for a CRM lead after an authorized form submission, a stored reading after a report refresh, or an imported contact after a HubSpot batch. If it is missing, check the organization, mapping, connection state, provider permissions and scheduler or worker when applicable.

| Integration | Complete the workflow here |
| --- | --- |
| Google Calendar or Outlook | A super administrator configures the provider app here. Users authorize their own account and sync from **Workspace → My Calendar**. |
| Microsoft 365 SharePoint | A super administrator configures the Graph app here. Approved folder mapping, browsing and import live under **Knowledge & Intelligence → Sources**. |
| Microsoft sign-in | Identity and single sign-on are operated separately from Outlook Calendar and the SharePoint knowledge application. See [Identity and SSO](module-two.md). |
| VitalPBX | Set up the PBX profile and extensions under **Customer Experience → Contact Centre**. Review available connectivity checks here. |
| TXTConnect and knowledge search services | The operator configures the service for its owning module. The registry can record ownership and credential location. |
| HubSpot | Open the HubSpot connector and start the one-way contact import after connecting. Confirm the organization and inspect created, skipped and duplicate results in the import workflow. |

## Where the figures appear

This group holds configuration; the numbers it collects are reported in other groups:

| Connection | Where its figures are read |
| --- | --- |
| Google Analytics 4 | Marketing & Digital Analytics → Website & App Analytics and Reports & sync health |
| Google Search Console | Marketing & Digital Analytics → Search & SEO |
| Google Ads and Meta Ads | Marketing & Digital Analytics → Advertising |
| SEO, advertising, analytics and social connectors | Marketing & Digital Analytics → Connector Insights and Connector Reporting |
| Lead-capture and CRM-import connectors | CRM leads, plus the delivered-lead counts on Connector Reporting |

Marketing pages therefore link here when configuration is missing, and never repeat a connector dialog.

## Permissions and setup

The active Administrator role is the application superadmin and receives every registered permission; running the additive identity seeder keeps those grants current. Other roles receive, through Administration → Roles & Permissions:

- `integrations.view`, `integrations.manage`, `integrations.tokens.manage` and `integrations.health.check` for the group as a whole; existing grants of the global view and manage permissions remain compatible.
- `integrations.category.<category>.view` and `integrations.category.<category>.manage` for each of `lead_capture`, `crm_import`, `analytics`, `seo_insights`, `advertising`, `social_analytics` and `platform_api`.

View access shows connector status and saved connection identifiers; manage access allows a role to connect, disable, re-enable or remove an account. Shared provider OAuth and application secrets stay super-administrator-only. The HubSpot contact import additionally requires `leads.create`, and the social settings a super administrator configures for publishing remain behind `social.settings.manage`.

Locally, apply the release with:

```sh
php artisan migrate
php artisan db:seed --class=IdentitySeeder
php artisan optimize:clear
```

Back up the database first in production, deploy the code, and run the same commands as the site's PHP account. Keep `.env` and provider secrets server-specific, and keep the scheduler running so calendar sync and timed connector work execute.

## Commissioning limits

- The registry documents integrations; it does not install or provision an external system, store a provider secret or change a provider's live configuration. Deactivating a registry row changes its documentation status only.
- Disabling a connection does not revoke provider-side access, delete already captured data or cancel a paid provider subscription. Revoke those at the provider when they must not be reused.
- Generic inbound and outbound webhook authoring, event delivery receipts, a universal credential vault or rotation service, a dead-letter queue, and continuous synchronization are outside the integration registry workflow.
- Lead-capture connectors other than the Facebook Page identity check report local configuration only; they do not confirm external webhook delivery, and a check never fetches lead data.
- API tokens belong to the user who issues them: revoke a token when its owner leaves the role that needed it, and rotate it on the same schedule as any other credential.
- Credential ownership, connection ownership, approval of new integrations, retention of integration logs and incident escalation remain organization decisions to record before production use.
