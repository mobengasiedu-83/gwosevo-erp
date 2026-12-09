 GWO SEVO ERP


# Marketing & Digital Management


Functional and technical implementation specification | Version 2.0 | 9 December 2026


Business owner: Marketing & Commercial. Technical owner: Commercial Technical. Proposed six-phase implementation within the existing ERP.


# 1. Executive summary


Centralise website, app, search, advertising and commercial performance without duplicating connector management or CRM. Expand Social Media Management into Marketing & Digital Management, preserving existing functionality and access.


| Current baseline | Status |
| --- | --- |

| GA4 554579060 | mCini Global; connected |

| GA4 412160375 | Connected; product identity to confirm |

| Manual 28-day report | Available; last report timestamp displayed |

| Production OAuth and automated refresh | Verify before rollout |



## Roadmap


| Phase | Scope | Estimate |
| --- | --- | --- |

| 1 | Core GA4 dashboards and product mapping | 2–3 weeks |

| 2 | Automation, history and reports | 2 weeks |

| 3 | Search Console and SEO | 1–2 weeks |

| 4 | Google Ads and Meta Ads | 2–3 weeks |

| 5 | CRM and revenue attribution | 2–3 weeks |

| 6 | Executive intelligence and AI | 2 weeks |



Total sequential estimate: 11–15 weeks, excluding external approval delays. Estimates require engineering validation.



---


# 2. Architecture and ownership


Providers → existing integration registry and OAuth → provider adapters → scheduler and queue workers → normalised MySQL aggregates → cached reporting service → marketing, CRM, finance and executive views.


Reuse existing Laravel application, frontend, organisation policies, product catalogue and integration credentials. Redis and Horizon are recommended where compatible. No separate application is required.


| Role | Access |
| --- | --- |

| Marketing manager | All authorised product reports; campaigns, targets and schedules |

| Marketing analyst | Reports, filters and exports for assigned products |

| Commercial Technical | Credentials, mappings, sync, diagnostics and technical reporting |

| Product manager | Assigned product reports |

| Sales / CRM | Lead attribution and conversion summaries |

| Finance | Approved costs, revenue and ROI summaries |

| Executive | Organisation-wide read-only summaries |

| Administrator | Role and organisation administration |



## Navigation


Overview; Website & App Analytics (acquisition, audience, engagement, pages/screens, landing pages, devices, geography, conversions, real-time); Social Media Management (existing); Search & SEO; Campaign Management; Advertising Performance; Product Analytics; Reports & Intelligence; Analytics Settings.


Integration & API Management retains secrets, connection health and technical controls. CRM owns leads and opportunities; Finance owns authoritative revenue and costs. Enforce access server-side for every query and export.



---


# 3. Phase 1 — Core GA4 module


Estimated duration: 2–3 weeks. Entry criteria: Existing GA4 connections; confirm source code and permissions.


## Implementation work packages


## Foundation


Inventory existing routes, connector models, token storage and report service. Preserve existing connector behaviour. Add navigation, permissions and feature flag.


## Mapping


Map each property to organisation, product, display name, platform and reporting timezone. Validate property access with a small report; prevent duplicate active mappings unless explicitly supported.


## GA4 adapter


Use analytics.readonly and Google Analytics Data API runReport; checkCompatibility for dimensions and metrics. Use runRealtimeReport separately. Paginate, handle quota and threshold metadata.


## Dashboards


Show active/new users, sessions, views, engagement rate, average engagement time and key events. Add date, product, channel and platform filters; comparison with previous equal period. Drill into channel, source/medium, pages/screens, country and device.


## UX


Show last successful sync, date coverage, loading, empty, stale and error states. Never display missing data as zero. Keep current 28-day report available.


## Exit and acceptance criteria


Both properties return valid reports; authorised user sees correct product; unauthorised user receives 403; totals match GA4 for same definitions, timezone and date range; existing social menus remain functional.



---


# 4. Phase 2 — Automation and reporting


Estimated duration: 2 weeks. Entry criteria: Phase 1 accepted; queue and scheduler operational.


## Implementation work packages


## Scheduling


Hourly incremental refresh; nightly reprocess recent 7 days for late data; configurable 90-day initial backfill in bounded chunks. Use property timezone and complete days; respect quotas.


## Workers


Dispatch per property/report/date chunk. Use unique job keys and locks, atomic upserts, retry with jitter on 429/5xx, honour Retry-After, pause on invalid_grant and alert on persistent failure.


## Reporting


Daily, weekly, monthly and custom ranges; comparison, CSV/XLSX/PDF export; scheduled email links with authorised access. Queue large exports; expire downloads.


## Health


Track started/finished timestamps, rows, coverage, attempts and error categories. Keep last successful snapshot on failure. Check connection health every 15 minutes using local status and quota-aware probes.


## OAuth


Encrypt tokens; refresh before expiry under lock. Preserve existing refresh token if response omits it. Move external OAuth out of testing and reauthorise; complete verification if required.


## Exit and acceptance criteria


Repeated sync produces no duplicate rows; simulated 429 retries; revoked token prompts reconnect; failed sync preserves prior data; scheduler and exports work; refresh tested after access-token expiry.



---


# 5. Phase 3 — Search Console and SEO


Estimated duration: 1–2 weeks. Entry criteria: Verified Search Console properties and authorised Google account.


## Implementation work packages


## Integration


Enable Search Console API; request webmasters.readonly. Discover sites or configure exact sc-domain: or URL-prefix property. Map site to product independently of GA4.


## Search performance


Use searchanalytics.query with date, query, page, country, device and search type. Show clicks, impressions, CTR and average position. Paginate; note that API may omit low-volume rows.


## SEO monitoring


Use sitemaps list/get and URL Inspection API for selected URLs. Display sitemap errors, last read and index verdict. Do not promise complete site-wide indexing counts from URL Inspection.


## Reporting


Compare periods; top queries, landing pages, declining pages and device/country performance. Separate search clicks from GA4 sessions.


## Optional extension


Core Web Vitals requires separate suitable data sources such as CrUX or PageSpeed Insights; do not imply Search Console API exposes its full UI reports.


## Exit and acceptance criteria


Verified site returns search data; CTR computed from clicks/impressions; sitemap and sampled inspection results display; quota and incomplete data clearly indicated.



---


# 6. Phase 4 — Advertising integrations


Estimated duration: 2–3 weeks. Entry criteria: Provider approvals, ad accounts and read permissions.


## Implementation work packages


## Google Ads


Configure OAuth adwords scope, developer token and customer IDs; login-customer-id for manager access when applicable. Use GAQL via supported Google Ads API version. Enforce read-only behaviour in ERP.


## Meta Ads


Configure Meta app and Marketing API access; ads_read permission, account IDs and approved access level. Use Insights API with explicit date range, level and attribution settings; paginate or use async reports.


## Data model


Store provider, account, campaign, ad group/ad set, ad, date, currency, spend, impressions, clicks, reported conversions and conversion value. Convert Google cost_micros; preserve native currency.


## Dashboards


Campaign comparison, spend, CTR, CPC, CPM, CPA, platform-reported ROAS. Keep provider attribution windows visible. Do not sum overlapping conversions across providers as unique sales.


## Governance


No campaign creation, budget changes or ad publishing in this phase. Finance-approved exchange rates for consolidated currency; store rate/date/source.


## Exit and acceptance criteria


Read-only data matches provider reports for same date, currency and attribution settings; zero denominators return N/A; failed account sync isolated; no write operations exposed.



---


# 7. Phase 5 — CRM and revenue attribution


Estimated duration: 2–3 weeks. Entry criteria: CRM lead lifecycle, product mapping and approved tracking taxonomy.


## Implementation work packages


## Tracking


Standardise utm_source, utm_medium, utm_campaign, utm_content and utm_term. Capture first/last touch, landing page, timestamp and consent where applicable. Preserve permitted click IDs in CRM, not GA4 PII.


## Lead linkage


Capture attribution at form submission or inbound lead integration; associate lead with contact/opportunity and product. Use deterministic identifiers; retain unmatched leads as unknown. GA4 aggregate reports cannot identify individual leads.


## Attribution


Implement first-touch and last non-direct touch with configurable lookback, documented direct/unknown rules and model version. Prevent double credit within a model; retain event history.


## Revenue


Link won deals and approved invoice/payment data. Define booked vs collected revenue, refunds, tax treatment and currency. Reconcile finance totals; do not equate GA4 conversion value with realised revenue.


## Commercial dashboards


Funnel: sessions → leads → qualified leads → opportunities → won deals. Show conversion rates, CPL, CAC, pipeline value, revenue and ROI with explicit cohort and period definitions.


## Exit and acceptance criteria


Test lead retains UTM through won deal; duplicate events do not inflate counts; unknown attribution remains visible; revenue reconciles with Finance; model totals do not double count.



---


# 8. Phase 6 — Executive intelligence and AI


Estimated duration: 2 weeks. Entry criteria: Reliable data from previous phases; approved AI provider and access policies.


## Implementation work packages


## Executive view


Organisation and product KPIs, targets, period changes, spend, revenue, conversion funnel, freshness and data coverage. Link each KPI to source report.


## Alerts


Configurable thresholds for traffic decline, spend anomalies, conversion changes and stale data. Require minimum volume, comparison baseline, cooldown and deduplication; route to responsible team.


## AI insights


Provide aggregated, authorised metrics only to approved model. Generate narrative with source report IDs, period, metric values and uncertainty. Distinguish observed changes from hypotheses; no invented causes.


## Scheduled briefings


Weekly Monday and monthly first-day reports with previous complete period; recipients and timezone configurable. Send secure links, record delivery status and allow opt-out.


## Controls


No autonomous ad changes or customer actions. Human review for recommendations; log model/version, input references and output; redact secrets and personal information.


## Exit and acceptance criteria


Executive numbers reconcile with source reports; AI cannot access unauthorised products; generated claims trace to metrics; alerts deduplicate; scheduled delivery and audit trail verified.



---


# 9. Proposed data model


Use existing tables where possible; names below are logical proposals, not confirmed migrations. All business data is organisation-scoped; use foreign keys, indexed dates and unique natural keys.


| Entity | Key fields / purpose |
| --- | --- |

| analytics_properties | organisation_id, provider, external_id, product_id, timezone, currency, connection_id, status |

| analytics_daily_facts | property_id, date, report_type, dimension_hash, dimensions, metrics, fetched_at; unique grain |

| analytics_sync_runs | property_id, report_type, date range, status, attempts, error_code, rows, timestamps |

| search_sites / search_daily | site_id, product_id, date, query/page/device grain, clicks, impressions, position |

| ad_accounts / ad_daily | account, campaign/ad group/ad, date, currency, spend, clicks, impressions, conversions |

| marketing_touches | lead/contact reference, product, source, medium, campaign, touch time, consent |

| attribution_results | deal_id, model_version, touch_id, credit, revenue, currency |

| report_schedules / exports | owner, filters, recipients, frequency, status, expiry |

| kpi_targets / alerts | metric, product, period, threshold, severity, cooldown |

| insight_runs | scope, source report references, model, output, review status |



## Aggregation rules


Do not sum daily unique users to obtain period unique users. Query GA4 for exact period totals or cache period-specific snapshots. Do not mix different dimension grains. Recompute rates from numerator and denominator where valid; weighted averages only when denominator is known. Store missing, suppressed and zero separately.



---


# 10. Application contracts and KPIs


| Proposed route | Purpose |
| --- | --- |

| GET /marketing/overview | Authorised KPI summary |

| GET /marketing/analytics | Filtered GA4 reports |

| GET /marketing/search | SEO reports |

| GET /marketing/advertising | Advertising reports |

| GET /marketing/attribution | CRM attribution |

| POST /marketing/exports | Queue report export |

| POST /integrations/analytics/sync | Authorised manual refresh |

| GET /integrations/analytics/runs | Technical sync history |



Routes are illustrative; follow existing ERP conventions. Validate date ranges, product access, dimensions and pagination. Return coverage, freshness, currency, source and warnings alongside metrics.


| KPI | Definition |
| --- | --- |

| CTR | Clicks / impressions × 100 |

| CPC / CPM | Spend / clicks; spend / impressions × 1,000 |

| CPL / CPA | Spend / leads; spend / defined acquisitions |

| ROAS | Attributed conversion value / ad spend |

| Marketing ROI | (Attributed profit before marketing cost − marketing cost) / marketing cost × 100 |

| Lead-to-win rate | Won leads / eligible leads in defined cohort |

| Engagement rate | GA4 engaged sessions / sessions |



Return N/A for zero denominators. Document whether conversions are platform-reported or CRM-confirmed; never blend without labels.



---


# 11. Security, operations and deployment


- Use encrypted credential storage, least-privilege OAuth scopes, HTTPS, state validation and exact redirect URIs. Never log tokens, secrets or authorisation codes.

- Apply organisation and product policies to queries, cache keys, jobs, exports and AI requests. Test cross-tenant access and IDOR. Audit credential changes, mappings and exports.

- Define retention with management and privacy stakeholders; proposed aggregate retention 24 months, operational logs 90 days, exports 7 days, subject to policy. Do not send personal identifiers to GA4.

- Use separate staging and production credentials, test properties and queues. Back up database and verify restore. Deploy additive migrations, feature flags and backward-compatible changes; avoid destructive rollback.

- On Laravel deployment, use existing CI/CD, run reviewed migrations, restart queue workers, verify scheduler and Horizon if installed. Monitor failed jobs, queue lag, API quota, stale data and token refresh.

- Incident runbook: identify provider and property; inspect sanitised sync error; distinguish 401/403, 429, 5xx and validation errors; reconnect or retry appropriately; backfill affected dates; reconcile and close incident.

## Release gates


Unit tests for metrics, mappings and attribution; integration tests with mocked providers and staging accounts; security and permission tests; UAT by Marketing, Commercial Technical and Finance where relevant; performance tests on representative volumes; rollback rehearsal.


## Open decisions


Confirm identity of property 412160375; actual ERP framework and schema; Google OAuth production status; provider accounts and approval requirements; marketing ownership and role assignments; attribution model/lookback; reporting timezone, currency, retention and AI provider.



---


# 12. Delivery plan and handover


| Phase | Accountable sign-off | Evidence |
| --- | --- | --- |

| 1 | Marketing + Commercial Technical | GA4 reconciliation and permissions |

| 2 | Commercial Technical | Job logs, refresh and export tests |

| 3 | Marketing + Commercial Technical | Search Console reconciliation |

| 4 | Marketing + Finance | Spend/currency reconciliation |

| 5 | Commercial + Finance | Lead-to-revenue reconciliation |

| 6 | Management + Commercial Technical | Executive UAT and AI controls |



## Developer handover


Deliver migrations, models, provider adapters, policies, queue jobs, scheduler configuration, routes, frontend components, tests, deployment notes, API documentation, user manual and operational runbook. Document configuration keys without secret values.


## Official implementation references


https://developers.google.com/analytics/devguides/reporting/data/v1


https://developers.google.com/identity/protocols/oauth2/web-server


https://developers.google.com/webmaster-tools


https://developers.google.com/google-ads/api/docs/start


https://developers.facebook.com/docs/marketing-api/


https://laravel.com/docs/queues


https://laravel.com/docs/scheduling


Validate provider API versions, quotas, access levels and verification requirements during implementation.


---

# Appendix 1 | Phase 1 development specification

Workstream: GA4 core | Accountable teams: Marketing analyst; Commercial Technical

## Entry requirements and technical setup

GA4 Data API enabled; existing OAuth; product catalogue; two connected properties.

Provider contract: analytics.readonly; runReport, checkCompatibility, runRealtimeReport.

Proposed application classes: Ga4ReportService; PropertyMappingController; AnalyticsController; ProductAnalyticsPolicy.

Permissions: analytics.view, analytics.realtime, analytics.mapping.manage. Enforce organisation and product scope on server, not only navigation.

Menus: Overview; acquisition; audience; engagement; pages/screens; landing pages; devices; geography; key events; product comparison.

## Implementation backlog

| Task ID / feature | Implementation requirement |
| --- | --- |
| 1.01 Inventory | Inspect connector callback, credential model, report loader, existing social routes and organisation policy; record reusable classes and baseline tests. |
| 1.02 Mapping | Validate numeric property ID using existing connection; obtain metadata or enter verified display name; assign product and timezone; reject cross-organisation IDs. |
| 1.03 Overview | Request exact-period activeUsers, newUsers, sessions, screenPageViews, engagedSessions and keyEvents; show engagement rate and prior equal-period comparison. |
| 1.04 Acquisition | Use sessionDefaultChannelGroup and sessionSourceMedium in separate compatible reports; display sessions, engaged sessions and key events. |

---

# Phase 1 | Build and interface contracts

| Task ID / feature | Implementation requirement |
| --- | --- |
| 1.05 Audience | Show country, deviceCategory, operatingSystem and platform in separate reports; flag thresholded demographics. |
| 1.06 Content | Use pagePath or screenName as compatible with stream; landingPage report is web-oriented; show views and engagement. |
| 1.07 Realtime | Use runRealtimeReport with supported metrics and dimensions only; refresh while visible; cache briefly and show last update. |
| 1.08 Comparison | Show each product independently; label sum of property users as non-deduplicated; use exact-period queries for unique counts. |
| 1.09 Navigation | Rename parent menu while preserving social routes and permissions; add feature flag and product-scoped filters. |

## Interface and workflow

Proposed route: GET /marketing/analytics?product_id=7&from=2026-11-11&to=2026-12-08&report=channels.

Data entities: property mappings; report snapshots.

Flow: authorised user or scheduler → policy and validated filters → provider/service → normalised records → report response → audit and freshness metadata.

UI wireframe: top bar with product/account selector, date range and freshness; KPI cards; trend chart; sortable detail table; drill-down; export where permitted. Show loading, empty, partial, stale and error states.

Example response: {"data": [], "meta": {"status": "complete", "source": "provider", "coverage": {"from": "2026-11-11", "to": "2026-12-08"}, "warnings": []}}. Empty array is illustrative, not actual provider data.

For POST requests use authenticated JSON, CSRF where session-based, validated product scope and idempotency key; return 202 with job ID for asynchronous work.

## Release requirements

Deploy additive migrations and feature flag; register policies and routes; configure provider credentials through existing encrypted connector; run phase tests in staging; obtain accountable team sign-off before enabling production.

---

# Phase 1 | Test and acceptance plan

| Test / scenario | Expected result |
| --- | --- |
| P1-01 Load both connected properties | Report matches GA4 for same dates and timezone |
| P1-02 Request unassigned product | 403; no cached data leak |
| P1-03 Provider returns empty or thresholded rows | Empty/suppressed indicator, not fabricated zero |
| P1-04 Open old social route | Existing functionality unchanged |

## Completion checklist

[ ] Entry dependencies confirmed and recorded

[ ] Every backlog item implemented and reviewed

[ ] Unit, provider integration and cross-tenant tests passed

[ ] Dashboard reconciled against source data

[ ] Failure recovery and audit logs verified

[ ] Migration and rollback rehearsed in staging

[ ] User guide and support runbook updated

[ ] Business owner and technical owner sign-off recorded

Evidence required: test run ID, screenshots of authorised views, sanitised provider responses, reconciliation report, deployment commit and sign-off record. No production release with unresolved security or data integrity defects.

---

# Appendix 2 | Phase 2 development specification

Workstream: Automation and reports | Accountable teams: Commercial Technical; Marketing manager

## Entry requirements and technical setup

Phase 1 accepted; Redis or existing queue; scheduler; mail and private storage.

Provider contract: OAuth token endpoint; existing GA4 adapter.

Proposed application classes: AnalyticsSyncService; SyncPropertyReportJob; RefreshTokenService; ExportReportJob; DeliverReportJob.

Permissions: analytics.sync.manage, reports.export, reports.schedule.manage. Enforce organisation and product scope on server, not only navigation.

Menus: Reports; schedules; export history; sync health.

## Implementation backlog

| Task ID / feature | Implementation requirement |
| --- | --- |
| 2.01 Scheduling | Dispatch hourly for completed dates; nightly re-fetch last seven days; initial 90-day backfill in seven-day chunks, adjustable per quota. |
| 2.02 Idempotency | Lock by organisation/property/report/date range; stage complete pages; atomically replace affected grain only after success; release lock in finally. |
| 2.03 Token lifecycle | Refresh under per-connection lock; preserve refresh token when omitted; on invalid_grant mark reconnect required and pause jobs. |
| 2.04 Retries | Retry 429 and transient 5xx with jitter and Retry-After; cap attempts at five; permanent 403 and invalid parameters require operator review. |

---

# Phase 2 | Build and interface contracts

| Task ID / feature | Implementation requirement |
| --- | --- |
| 2.05 Report builder | Allow only approved dimensions, metrics, dates and products; save versioned filter definition; generate exact-period distinct metrics. |
| 2.06 Exports | Queue CSV/XLSX/PDF; escape spreadsheet formula prefixes; private storage; authorise each download; expire after seven days. |
| 2.07 Email | Resolve recipients and access at delivery; send authenticated links; unique schedule occurrence key prevents duplicate sends. |
| 2.08 Health | Show queue lag, last success, coverage and errors; preserve last good snapshot; alert on stale data after agreed SLA. |

## Interface and workflow

Proposed route: POST /marketing/exports.

Data entities: sync runs; daily facts; schedules; exports.

Flow: authorised user or scheduler → policy and validated filters → provider/service → normalised records → report response → audit and freshness metadata.

UI wireframe: top bar with product/account selector, date range and freshness; KPI cards; trend chart; sortable detail table; drill-down; export where permitted. Show loading, empty, partial, stale and error states.

Example response: {"data": [], "meta": {"status": "complete", "source": "provider", "coverage": {"from": "2026-11-11", "to": "2026-12-08"}, "warnings": []}}. Empty array is illustrative, not actual provider data.

For POST requests use authenticated JSON, CSRF where session-based, validated product scope and idempotency key; return 202 with job ID for asynchronous work.

## Release requirements

Deploy additive migrations and feature flag; register policies and routes; configure provider credentials through existing encrypted connector; run phase tests in staging; obtain accountable team sign-off before enabling production.

---

# Phase 2 | Test and acceptance plan

| Test / scenario | Expected result |
| --- | --- |
| P2-01 Replay same chunk twice | No duplicates or changed totals |
| P2-02 Simulate 429 and 503 | Backoff and bounded retry |
| P2-03 Revoke OAuth token | Reconnect state; prior snapshot retained |
| P2-04 Remove recipient access before send | No unauthorised report delivered |

## Completion checklist

[ ] Entry dependencies confirmed and recorded

[ ] Every backlog item implemented and reviewed

[ ] Unit, provider integration and cross-tenant tests passed

[ ] Dashboard reconciled against source data

[ ] Failure recovery and audit logs verified

[ ] Migration and rollback rehearsed in staging

[ ] User guide and support runbook updated

[ ] Business owner and technical owner sign-off recorded

Evidence required: test run ID, screenshots of authorised views, sanitised provider responses, reconciliation report, deployment commit and sign-off record. No production release with unresolved security or data integrity defects.

---

# Appendix 3 | Phase 3 development specification

Workstream: Search Console and SEO | Accountable teams: Marketing; Commercial Technical

## Entry requirements and technical setup

Phase 2 queue foundation; verified site and account access.

Provider contract: Enable Search Console API; webmasters.readonly; sites.list, searchanalytics.query, sitemaps.list, URL Inspection.

Proposed application classes: SearchConsoleAdapter; SearchReportController; SyncSearchJob; InspectUrlJob.

Permissions: seo.view, seo.inspect, seo.mapping.manage. Enforce organisation and product scope on server, not only navigation.

Menus: Search overview; queries; pages; devices; countries; sitemaps; URL inspection.

## Implementation backlog

| Task ID / feature | Implementation requirement |
| --- | --- |
| 3.01 Provider setup | Verify domain by DNS or URL-prefix via supported method; grant account access; request incremental OAuth consent; store exact site identifier. |
| 3.02 Search data | Fetch date and search type with separate query/page/device/country grains; paginate; retain source timezone and incomplete-data metadata. |
| 3.03 KPI | CTR = clicks/impressions; position weighted by impressions where valid; use provider totals separately from limited query rows. |
| 3.04 Sitemaps | List submitted sitemaps, last read, errors and warnings; show pending/unknown states; read-only, no submissions. |

---

# Phase 3 | Build and interface contracts

| Task ID / feature | Implementation requirement |
| --- | --- |
| 3.05 Inspection | Validate URL belongs to selected property; queue inspection on demand; store verdict, coverage, canonical and crawl timestamp; enforce quota. |
| 3.06 SEO alerts | Compare complete periods; flag declining clicks with minimum impressions; do not equate clicks to GA4 sessions. |
| 3.07 Optional CWV | Integrate CrUX or PageSpeed separately after approval; distinguish field and lab data; no full indexing count inferred from sampled URLs. |

## Interface and workflow

Proposed route: GET /marketing/search?site_id=3&report=queries.

Data entities: search sites; search facts; sitemap snapshots; inspections.

Flow: authorised user or scheduler → policy and validated filters → provider/service → normalised records → report response → audit and freshness metadata.

UI wireframe: top bar with product/account selector, date range and freshness; KPI cards; trend chart; sortable detail table; drill-down; export where permitted. Show loading, empty, partial, stale and error states.

Example response: {"data": [], "meta": {"status": "complete", "source": "provider", "coverage": {"from": "2026-11-11", "to": "2026-12-08"}, "warnings": []}}. Empty array is illustrative, not actual provider data.

For POST requests use authenticated JSON, CSRF where session-based, validated product scope and idempotency key; return 202 with job ID for asynchronous work.

## Release requirements

Deploy additive migrations and feature flag; register policies and routes; configure provider credentials through existing encrypted connector; run phase tests in staging; obtain accountable team sign-off before enabling production.

---

# Phase 3 | Test and acceptance plan

| Test / scenario | Expected result |
| --- | --- |
| P3-01 Compare clicks with Search Console | Same site, dates and search type reconcile |
| P3-02 Inspect URL outside property | 422; no provider request |
| P3-03 Query rows omit low-volume searches | Coverage warning; totals remain separate |
| P3-04 Inspection quota exhausted | Queued or deferred; no false verdict |

## Completion checklist

[ ] Entry dependencies confirmed and recorded

[ ] Every backlog item implemented and reviewed

[ ] Unit, provider integration and cross-tenant tests passed

[ ] Dashboard reconciled against source data

[ ] Failure recovery and audit logs verified

[ ] Migration and rollback rehearsed in staging

[ ] User guide and support runbook updated

[ ] Business owner and technical owner sign-off recorded

Evidence required: test run ID, screenshots of authorised views, sanitised provider responses, reconciliation report, deployment commit and sign-off record. No production release with unresolved security or data integrity defects.

---

# Appendix 4 | Phase 4 development specification

Workstream: Advertising integrations | Accountable teams: Marketing; Finance; Commercial Technical

## Entry requirements and technical setup

Approved Google Ads developer token; Meta app permissions; account IDs; FX policy.

Provider contract: Google Ads adwords scope and GAQL; Meta ads_read and Insights API.

Proposed application classes: GoogleAdsAdapter; MetaAdsAdapter; SyncAdAccountJob; AdvertisingController.

Permissions: ads.view, ads.mapping.manage, ads.cost.view. Enforce organisation and product scope on server, not only navigation.

Menus: Advertising overview; campaigns; ad groups/ad sets; ads; spend; ROAS.

## Implementation backlog

| Task ID / feature | Implementation requirement |
| --- | --- |
| 4.01 Google setup | Enable API access; configure OAuth, developer token, customer ID and manager login customer ID where needed; verify permitted account list. |
| 4.02 Meta setup | Configure business app and Marketing API; obtain ads_read access and required review; authorise ad account; pin supported Graph API version. |
| 4.03 Google extraction | Query campaign/ad group/ad separately using GAQL; segments.date, metrics.impressions, clicks, cost_micros, conversions and conversions_value; divide micros by 1e6. |
| 4.04 Meta extraction | Request Insights with level, time_increment=1, explicit attribution settings and fields spend, impressions, clicks, actions, action_values; paginate or poll async job. |

---

# Phase 4 | Build and interface contracts

| Task ID / feature | Implementation requirement |
| --- | --- |
| 4.05 Normalisation | Preserve provider action type, currency, account timezone and attribution window; do not sum campaign and ad grains. |
| 4.06 Finance | Use approved FX rate for date/currency; missing FX blocks consolidated amount; retain original and converted values. |
| 4.07 Dashboard | Display spend, CTR, CPC, CPM, CPA and platform ROAS; label conversion type and attribution settings; read-only, no budget or publishing writes. |

## Interface and workflow

Proposed route: GET /marketing/advertising?account_id=4&level=campaign.

Data entities: ad accounts; ad entities; daily facts; FX rates.

Flow: authorised user or scheduler → policy and validated filters → provider/service → normalised records → report response → audit and freshness metadata.

UI wireframe: top bar with product/account selector, date range and freshness; KPI cards; trend chart; sortable detail table; drill-down; export where permitted. Show loading, empty, partial, stale and error states.

Example response: {"data": [], "meta": {"status": "complete", "source": "provider", "coverage": {"from": "2026-11-11", "to": "2026-12-08"}, "warnings": []}}. Empty array is illustrative, not actual provider data.

For POST requests use authenticated JSON, CSRF where session-based, validated product scope and idempotency key; return 202 with job ID for asynchronous work.

## Release requirements

Deploy additive migrations and feature flag; register policies and routes; configure provider credentials through existing encrypted connector; run phase tests in staging; obtain accountable team sign-off before enabling production.

---

# Phase 4 | Test and acceptance plan

| Test / scenario | Expected result |
| --- | --- |
| P4-01 Google cost_micros=1250000 | Native cost 1.25 |
| P4-02 Compare Meta spend with Ads Manager | Same dates, level and currency reconcile |
| P4-03 Missing FX rate | Native amount shown; consolidated amount unavailable |
| P4-04 Attempt campaign write | No write route or provider mutate call |

## Completion checklist

[ ] Entry dependencies confirmed and recorded

[ ] Every backlog item implemented and reviewed

[ ] Unit, provider integration and cross-tenant tests passed

[ ] Dashboard reconciled against source data

[ ] Failure recovery and audit logs verified

[ ] Migration and rollback rehearsed in staging

[ ] User guide and support runbook updated

[ ] Business owner and technical owner sign-off recorded

Evidence required: test run ID, screenshots of authorised views, sanitised provider responses, reconciliation report, deployment commit and sign-off record. No production release with unresolved security or data integrity defects.

---

# Appendix 5 | Phase 5 development specification

Workstream: CRM and revenue attribution | Accountable teams: Commercial; Finance; Marketing

## Entry requirements and technical setup

CRM lead and opportunity IDs; finance revenue definition; tracking consent and taxonomy.

Provider contract: Existing CRM events/forms and approved finance read interface; no GA4 individual identity lookup.

Proposed application classes: TouchCaptureService; AttributionEngine; ReconcileRevenueJob; FunnelController.

Permissions: attribution.view, attribution.model.manage, revenue.view. Enforce organisation and product scope on server, not only navigation.

Menus: Campaigns; lead sources; funnel; attribution; revenue reconciliation.

## Implementation backlog

| Task ID / feature | Implementation requirement |
| --- | --- |
| 5.01 Tracking | Standardise UTM fields; capture permitted first/last touch at landing and form submission; sanitise URLs and exclude PII; preserve consent. |
| 5.02 Lead intake | Use existing form and Meta lead integration; idempotency key from source/event ID; attach product and touch to CRM lead; unknown if no evidence. |
| 5.03 Lifecycle | Subscribe to lead qualified, opportunity created, won/lost and payment/refund events; retain immutable source event IDs and timestamps. |
| 5.04 Attribution | Version first-touch and last non-direct models; proposed 30-day lookback before lead creation; select deterministic timestamp/ID tie-break; unknown bucket if none. |

---

# Phase 5 | Build and interface contracts

| Task ID / feature | Implementation requirement |
| --- | --- |
| 5.05 Revenue | Link deal to approved invoice/payment lines; distinguish booked and collected, refunds and taxes; finance owns authoritative amount and FX. |
| 5.06 Funnel | Use lead cohort for downstream conversion rates; session-to-lead is aggregate ratio, not a matched user funnel; report unknown separately. |
| 5.07 Reconciliation | Compare credited revenue with eligible finance total per model; never sum across models; rerun affected deals on refunds or model changes. |

## Interface and workflow

Proposed route: GET /marketing/attribution?model=last_non_direct&product_id=7.

Data entities: touches; lead links; attribution results; revenue facts.

Flow: authorised user or scheduler → policy and validated filters → provider/service → normalised records → report response → audit and freshness metadata.

UI wireframe: top bar with product/account selector, date range and freshness; KPI cards; trend chart; sortable detail table; drill-down; export where permitted. Show loading, empty, partial, stale and error states.

Example response: {"data": [], "meta": {"status": "complete", "source": "provider", "coverage": {"from": "2026-11-11", "to": "2026-12-08"}, "warnings": []}}. Empty array is illustrative, not actual provider data.

For POST requests use authenticated JSON, CSRF where session-based, validated product scope and idempotency key; return 202 with job ID for asynchronous work.

## Release requirements

Deploy additive migrations and feature flag; register policies and routes; configure provider credentials through existing encrypted connector; run phase tests in staging; obtain accountable team sign-off before enabling production.

---

# Phase 5 | Test and acceptance plan

| Test / scenario | Expected result |
| --- | --- |
| P5-01 Replay same lead event | One lead link and touch |
| P5-02 Direct visit after paid touch | Last non-direct credits paid touch within lookback |
| P5-03 No valid touch | Unknown receives credit |
| P5-04 Refund posted | Net credited revenue reconciles to finance |

## Completion checklist

[ ] Entry dependencies confirmed and recorded

[ ] Every backlog item implemented and reviewed

[ ] Unit, provider integration and cross-tenant tests passed

[ ] Dashboard reconciled against source data

[ ] Failure recovery and audit logs verified

[ ] Migration and rollback rehearsed in staging

[ ] User guide and support runbook updated

[ ] Business owner and technical owner sign-off recorded

Evidence required: test run ID, screenshots of authorised views, sanitised provider responses, reconciliation report, deployment commit and sign-off record. No production release with unresolved security or data integrity defects.

---

# Appendix 6 | Phase 6 development specification

Workstream: Executive intelligence and AI | Accountable teams: Management; Marketing; Commercial Technical

## Entry requirements and technical setup

Prior phases accepted; approved KPI targets, AI provider and data processing policy.

Provider contract: Internal reporting service; approved LLM API; existing mail service.

Proposed application classes: ExecutiveKpiService; EvaluateAlertJob; GenerateInsightJob; DeliverBriefingJob.

Permissions: executive.view, alerts.manage, insights.generate, insights.review. Enforce organisation and product scope on server, not only navigation.

Menus: Executive dashboard; targets; alerts; AI insights; briefings.

## Implementation backlog

| Task ID / feature | Implementation requirement |
| --- | --- |
| 6.01 Executive dashboard | Show period comparisons, targets, source coverage and freshness; drill to authorised source reports; distinguish platform conversions from CRM wins. |
| 6.02 Targets | Store metric, product, period, target value, direction and owner; validate units; preserve target history. |
| 6.03 Alerts | Evaluate complete periods only; minimum sample, threshold, cooldown and unique rule/window key; route to assigned team. |
| 6.04 AI inputs | Construct authorised aggregate snapshot with metric IDs, dates, units and source references; strip PII, secrets and untrusted free text. |

---

# Phase 6 | Build and interface contracts

| Task ID / feature | Implementation requirement |
| --- | --- |
| 6.05 AI output | Require structured observations, evidence IDs, hypotheses and recommendations; validate cited metric values; reject unsupported claims; human review before distribution. |
| 6.06 Briefings | Weekly Monday and monthly first day; previous complete period in configured timezone; secure links, delivery log and recipient authorisation. |
| 6.07 Governance | No autonomous campaign changes; record model version, prompt version, snapshot hash and review; provider failure leaves deterministic dashboard available. |

## Interface and workflow

Proposed route: POST /marketing/insights.

Data entities: KPI targets; alert rules/events; insight runs.

Flow: authorised user or scheduler → policy and validated filters → provider/service → normalised records → report response → audit and freshness metadata.

UI wireframe: top bar with product/account selector, date range and freshness; KPI cards; trend chart; sortable detail table; drill-down; export where permitted. Show loading, empty, partial, stale and error states.

Example response: {"data": [], "meta": {"status": "complete", "source": "provider", "coverage": {"from": "2026-11-11", "to": "2026-12-08"}, "warnings": []}}. Empty array is illustrative, not actual provider data.

For POST requests use authenticated JSON, CSRF where session-based, validated product scope and idempotency key; return 202 with job ID for asynchronous work.

## Release requirements

Deploy additive migrations and feature flag; register policies and routes; configure provider credentials through existing encrypted connector; run phase tests in staging; obtain accountable team sign-off before enabling production.

---

# Phase 6 | Test and acceptance plan

| Test / scenario | Expected result |
| --- | --- |
| P6-01 Alert threshold breached twice | One alert per window/cooldown |
| P6-02 AI cites nonexistent metric | Reject output; flag for review |
| P6-03 User requests restricted product | 403 before model invocation |
| P6-04 AI provider unavailable | Dashboard remains usable; retry bounded |

## Completion checklist

[ ] Entry dependencies confirmed and recorded

[ ] Every backlog item implemented and reviewed

[ ] Unit, provider integration and cross-tenant tests passed

[ ] Dashboard reconciled against source data

[ ] Failure recovery and audit logs verified

[ ] Migration and rollback rehearsed in staging

[ ] User guide and support runbook updated

[ ] Business owner and technical owner sign-off recorded

Evidence required: test run ID, screenshots of authorised views, sanitised provider responses, reconciliation report, deployment commit and sign-off record. No production release with unresolved security or data integrity defects.

---

# Appendix 7 | Physical data design

Proposed MySQL schema. All tables use BIGINT UNSIGNED primary keys, organisation_id FK, created_at and updated_at UTC unless immutable. Existing ERP IDs and types take precedence. JSON fields are validated; money uses DECIMAL(20,6), counts BIGINT UNSIGNED, ratios DECIMAL(18,8).

| Table | Columns (in addition to common fields) | Keys |
| --- | --- | --- |
| analytics_properties | connection_id BIGINT FK; product_id BIGINT FK; external_id VARCHAR(64); provider VARCHAR(32); timezone VARCHAR(64); currency CHAR(3); status VARCHAR(24) | UNIQUE(org,provider,external_id); INDEX(org,product_id) |
| analytics_daily_facts | property_id BIGINT FK; date DATE; report_type VARCHAR(64); dimension_hash CHAR(64); dimensions JSON; metrics JSON; fetched_at DATETIME | UNIQUE(property_id,date,report_type,dimension_hash) |
| analytics_period_snapshots | property_id FK; start_date/end_date DATE; filter_hash CHAR(64); report_type VARCHAR(64); payload JSON; fetched_at DATETIME | UNIQUE(property_id,start_date,end_date,report_type,filter_hash) |
| analytics_sync_runs | connection_id FK; scope_key VARCHAR(128); from_date/to_date DATE; status VARCHAR(24); attempts INT; rows_count BIGINT; error_code VARCHAR(64); started_at/finished_at DATETIME NULL | INDEX(org,status,started_at); INDEX(connection_id,finished_at) |
| search_sites | connection_id FK; product_id FK; site_url VARCHAR(512); status VARCHAR(24) | UNIQUE(org,site_url) |
| search_daily | site_id FK; date DATE; search_type VARCHAR(24); grain VARCHAR(32); dimension_hash CHAR(64); dimensions JSON; clicks/impressions BIGINT; position DECIMAL(18,8) | UNIQUE(site_id,date,search_type,grain,dimension_hash) |
| search_inspections | site_id FK; url TEXT; url_hash CHAR(64); verdict VARCHAR(32); result JSON; inspected_at DATETIME | INDEX(site_id,url_hash,inspected_at) |
| search_sitemaps | site_id FK; url_hash CHAR(64); url TEXT; result JSON; fetched_at DATETIME | UNIQUE(site_id,url_hash) |

---

# Physical data design | Advertising and CRM

| Table | Columns | Keys |
| --- | --- | --- |
| ad_accounts | connection_id FK; product_id FK nullable; provider VARCHAR(24); external_id VARCHAR(64); currency CHAR(3); timezone VARCHAR(64) | UNIQUE(org,provider,external_id) |
| ad_entities | account_id FK; parent_id FK nullable; level VARCHAR(16); external_id VARCHAR(64); name VARCHAR(255) | UNIQUE(account_id,level,external_id) |
| ad_daily | entity_id FK; date DATE; attribution_hash CHAR(64); spend DECIMAL(20,6); clicks/impressions BIGINT; conversions/value DECIMAL(20,6); action_data JSON | UNIQUE(entity_id,date,attribution_hash) |
| fx_rates | rate_date DATE; from_currency/to_currency CHAR(3); rate DECIMAL(20,10); source VARCHAR(128) | UNIQUE(org,rate_date,from_currency,to_currency) |
| marketing_touches | lead_id FK nullable; product_id FK; event_key VARCHAR(128); source/medium/campaign VARCHAR(255); content/term VARCHAR(255) NULL; occurred_at DATETIME; consent_status VARCHAR(24) | UNIQUE(org,event_key); INDEX(lead_id,occurred_at) |
| attribution_results | deal_id FK; model_version VARCHAR(64); touch_id FK nullable; credit DECIMAL(18,8); revenue DECIMAL(20,6); currency CHAR(3); basis VARCHAR(16) | UNIQUE(org,deal_id,model_version,basis) for single-touch models |
| revenue_facts | deal_id FK; source_event_id VARCHAR(128); amount DECIMAL(20,6); currency CHAR(3); basis VARCHAR(16); event_date DATE | UNIQUE(org,source_event_id,basis) |

Relationships: organisation → products → property/site/account mappings → daily facts. Ad account → campaign → ad group/ad set → ad. CRM lead → touches → opportunity/deal → revenue facts and attribution results. Enforce tenant consistency on all foreign-key assignments.

---

# Physical data design | Reporting and intelligence

| Table | Columns | Keys |
| --- | --- | --- |
| report_schedules | owner_id FK; filters JSON; recipients JSON; timezone VARCHAR(64); cadence VARCHAR(32); next_run_at DATETIME; enabled BOOLEAN | INDEX(enabled,next_run_at) |
| report_exports | owner_id FK; filters JSON; format VARCHAR(8); path VARCHAR(512) NULL; status VARCHAR(24); expires_at DATETIME | INDEX(org,owner_id,status) |
| report_deliveries | schedule_id FK; occurrence_key VARCHAR(128); recipient_id FK; status VARCHAR(24); sent_at DATETIME NULL | UNIQUE(schedule_id,occurrence_key,recipient_id) |
| kpi_targets | product_id FK; metric VARCHAR(64); period_start/end DATE; target DECIMAL(20,6); unit VARCHAR(24); direction VARCHAR(8) | UNIQUE(org,product_id,metric,period_start,period_end) |
| alert_rules | product_id FK; metric VARCHAR(64); threshold DECIMAL(20,6); min_volume BIGINT; cooldown_minutes INT; enabled BOOLEAN | INDEX(org,enabled) |
| alert_events | rule_id FK; window_key VARCHAR(64); evidence JSON; status VARCHAR(24); triggered_at DATETIME | UNIQUE(rule_id,window_key) |
| insight_runs | owner_id FK; scope JSON; snapshot_hash CHAR(64); model VARCHAR(128); prompt_version VARCHAR(32); output JSON; review_status VARCHAR(24) | INDEX(org,review_status,created_at) |

Retention jobs must respect approved policy and legal holds. Delete expired exports from private storage as well as metadata. Do not cascade-delete historical facts on disconnect; deactivate mapping and apply retention policy.

---

# Appendix 8 | API, jobs and operational contracts

| Operation | Contract |
| --- | --- |
| GET /marketing/analytics | product_id, from, to, report, page; allowlisted reports; 200 with data and coverage |
| POST /marketing/exports | {"product_id":7,"report":"channels","format":"xlsx","from":"2026-11-11","to":"2026-12-08"}; 202 job_id |
| POST /integrations/analytics/sync | {"property_id":12,"from":"2026-12-01","to":"2026-12-08"}; technical permission; 202 |
| POST /marketing/seo/inspect | {"site_id":3,"url":"https://example.com/page"}; 202; property URL validation |
| POST /marketing/insights | {"product_id":7,"period":"previous_month"}; 202; aggregate scope only |
| GET /marketing/jobs/{id} | Owner/organisation policy; status, progress, safe error and authorised result link |

Errors: 401 unauthenticated; 403 forbidden; 404 missing scoped resource; 422 invalid input; 429 rate limit; 503 temporary provider failure. Error body: {"code":"PROVIDER_UNAVAILABLE","message":"Report temporarily unavailable","request_id":"..."}. Never return provider secrets.

## Queue and scheduler specification

Queues: analytics-sync, analytics-export, analytics-alerts (proposed). Job payload contains internal IDs and date ranges, not credentials. Set worker timeout below retry_after; use shared locks; monitor failed jobs. Scheduler dispatches only due jobs; workers resolve credentials and policies at execution.

---

# Appendix 9 | Deployment and handover

## Preflight and release sequence

Inspect composer.json, routes, migrations, policies, scheduler and queue configuration; record actual framework version and deployment user.

Create feature branch; back up database and verify restore in staging; use separate test OAuth credentials.

Install only approved dependencies; run existing CI, composer install and frontend build according to repository instructions.

Review php artisan migrate --pretend; apply additive migrations with php artisan migrate --force only after approval.

Run php artisan test; verify php artisan route:list and php artisan schedule:list; confirm scheduler cron and worker supervisor configuration.

Restart workers using php artisan queue:restart or Horizon termination where applicable; verify supervisor restarts workers.

Enable phase feature flag for pilot users; reconcile provider reports; expand access after sign-off.

Rollback: disable feature flag and scheduled dispatch; revert compatible application release; preserve data and restore only with approved recovery plan.

## Operational targets and decisions

Proposed targets: cached report p95 under 2 seconds at agreed load; completed-day data refreshed within 2 hours of scheduled job where provider data is available; alert after two consecutive failures. Validate load and quotas before committing.

Confirm product 412160375, OAuth production/verification, existing ERP schema, account approvals, data retention, FX source, revenue basis, attribution lookback, AI provider and recipient list. External approvals are not included in engineering estimates.

## Release sign-off

For each phase record release tag, migration version, test evidence, reconciliation variance and explanation, security review, rollback owner, business approver and technical approver. Maintain an open defect register and do not mark a phase complete until its acceptance criteria are met.