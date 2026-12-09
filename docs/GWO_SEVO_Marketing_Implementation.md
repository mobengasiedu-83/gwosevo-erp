 GWO SEVO ERP


# Marketing & Digital Management


Functional and technical implementation specification | Version 1.0 | 9 December 2026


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
