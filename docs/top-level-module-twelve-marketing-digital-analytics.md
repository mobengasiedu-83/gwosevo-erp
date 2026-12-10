# Top-level Module 12 — Marketing & Digital Analytics

**Status:** Available locally. This guide follows the live sidebar group and gathers the campaign, analytics, advertising, attribution and executive work that the older sequential catalogue documents as [Module 10](module-ten.md). Connector and API configuration is not part of this group; it stays in [Integration & API Management](top-level-module-thirteen-integration-api-management.md).

## Menu

The sidebar groups the areas below, each shown only when the module is available and the signed-in user holds the permission behind it:

1. Marketing Dashboard — `/marketing`
2. Campaigns — `/marketing?section=campaigns`
3. Landing pages — `/marketing?section=landing-pages`
4. Affiliates & referrals — `/marketing?section=affiliates`
5. Contact preferences — `/marketing?section=consent`
6. Website & App Analytics — `/marketing/analytics`
7. Reports & sync health — `/marketing/analytics/reports`
8. Search & SEO — `/marketing/search`
9. Advertising — `/marketing/advertising`
10. Connector Insights — `/marketing/insights`
11. Connector Reporting — `/marketing/connectors`
12. Attribution — `/marketing/attribution`
13. Executive Dashboard — `/marketing/intelligence`, with **Targets**, **Alerts**, **AI insights** and **Briefings** as child tabs (`/marketing/intelligence?tab=<name>`)

Campaigns, Landing pages, Affiliates & referrals and Contact preferences are child entries of the Marketing Dashboard and open the same page at `/marketing?section=<name>`, so a section can be bookmarked or shared. **Search & SEO** keeps the older `/marketing/search-performance` bookmark working, and **Connector Insights** appears only when the user can view at least one connector category.

## Installed workflows

- **Marketing Dashboard and Campaigns:** plan a campaign by objective, primary channel, owner, dates and optional budget with optional CRM audience filters; activate, pause or complete it; record actual spend and add tasks. Audience counts are estimates from the permitted records at the time shown, because a saved filter stores its filters rather than a frozen recipient list.
- **Landing pages:** create a draft or published lead form for a campaign. A page must be published and its campaign active before the public form accepts a lead; a new submission creates a CRM lead with the campaign and any affiliate attribution.
- **Affiliates & referrals:** register organization-level referral codes and approved commission rates. The rate is reference data only — the module does not calculate commission, invoice or pay an affiliate.
- **Contact preferences:** record or withdraw email and SMS opt-ins with their source. An SMS withdrawal also synchronizes to the Module 09 SMS suppression register.
- **Website & App Analytics:** read-only Google Analytics 4 menus (**Overview**, **Acquisition**, **Audience**, **Engagement**, **Pages & screens**, **Landing pages**, **Devices**, **Geography**, **Key events**, **Product comparison**, **Realtime**) over figures the ERP already stored for the chosen period, with coverage dates, capture time and a complete, partial, stale, empty or missing status.
- **Reports & sync health:** queue hourly, nightly, backfill or exact-window property reads, save report definitions, schedule CSV, Excel or PDF delivery to named colleagues, and review export history with its expiry.
- **Search & SEO:** read-only Google Search Console menus (**Search overview**, **Queries**, **Pages**, **Devices**, **Countries**, **Sitemaps**, **URL inspection**) over a settled 28-day window, plus read-only sitemap listing and single-URL inspection. Nothing is submitted to Google.
- **Advertising:** read-only Google Ads and Meta Ads reporting for the accounts added on the Integration & API Management connector cards, per product and attribution window, with spend, conversions, CTR, CPC, CPM, CPA and platform-reported ROAS.
- **Connector Insights and Connector Reporting:** one read-only board per connector group over the snapshot stored with each connection, plus a report page per account with its latest figures, the change against the previous reading and every stored reading with its source. Lead-capture and CRM-import connectors list the leads they actually delivered.
- **Attribution:** the lead-cohort **Funnel**, credit under one versioned model at a time (**First touch** or **Last non-direct touch**) and the **Finance reconciliation** against Finance's own invoices, payments and credit notes.
- **Executive Dashboard:** the management board over the same stored facts, with metric changes, target progress, source links, a coverage table that separates *zero* from *nothing stored*, targets with their history, complete-window alert rules, human-reviewed AI narratives and scheduled briefings.

Every screen in this group reads and plans. Loading figures, refreshing a board or queuing a sync reads from a provider; no page creates a campaign, changes a budget, publishes an ad, sends a campaign or moves money.

## Permissions and setup

The active Administrator role is the application superadmin and receives every registered permission. Other roles start from `marketing.view` and add only the management permissions they need, granted through Administration → Roles & Permissions:

- Campaign work: `marketing.manage`, `marketing.tasks.manage`, `marketing.landing_pages.manage`, `marketing.affiliates.manage` and `marketing.consent.manage`.
- Analytics: `marketing.analytics.view` for the menus, `marketing.analytics.manage` to load a period, `marketing.analytics.mapping` to map a property and check it with Google, `marketing.analytics.realtime` for the live tab, `marketing.analytics.sync.manage` for queued reads, `marketing.analytics.export` for saved reports and files, and `marketing.analytics.schedule` for delivery schedules.
- Search and advertising: `seo.mapping.manage` to load Search Console figures or refresh sitemaps, `seo.inspect` for URL inspection, `ads.view`, `ads.cost.view` for spend and ROAS, and `ads.mapping.manage` to load figures or save an exchange rate.
- Attribution and executive work: `marketing.attribution.view` and `marketing.attribution.manage`, `executive.view`, `executive.manage`, `alerts.manage`, `insights.generate` and `insights.review`.

Attributed lead and campaign detail also follows `leads.view` and the user's existing CRM access scope. The group depends on the marketing module availability and six feature flags, all on by default: `marketing_analytics_core`, `marketing_analytics_automation`, `marketing_search_console_seo`, `marketing_advertising`, `marketing_attribution` and `marketing_intelligence`. After pulling a release, run the additive migration, reseed the identity permissions and keep the scheduler and a queue worker running so the sync, attribution, alert and briefing commands execute. The environment values, currency defaults and provider setup are listed in the [Module 10 guide](module-ten.md#local-deployment).

## Where configuration lives

This group reads connectors but never configures them, so the following stay in [Integration & API Management](top-level-module-thirteen-integration-api-management.md):

- Google Analytics 4, Google Search Console, Google Ads and Meta Ads applications, OAuth connections and property or account selection.
- Every lead-capture, CRM-import, SEO, advertising, social-analytics and platform connector credential.
- The access checks whose stored readings feed Connector Insights and Connector Reporting.

No marketing page renders a credential, and a connection that is disabled there stops feeding these screens. The same connection appears in both groups by design: the figures and their history live here, the key or token that produced them lives there.

## Commissioning limits

The supplied decision register leaves many marketing details to be confirmed. The current implementation provides the installed foundation without assuming those decisions:

- No campaign email or SMS is sent from this group, no landing-page layout is customized, and no affiliate commission is calculated, invoiced or paid. Use Module 09 for separately authorized, consent-checked SMS sends.
- Figures are read-only copies of what a provider returned. The ERP stores and reports them; it does not write to a provider, change a budget, publish an ad or request indexing.
- Won revenue and return on investment come from Finance's invoices, payments and credit notes, never from a platform's conversion value, and platform conversions are shown beside CRM won deals rather than added to them.
- Money stays in its own currency. A consolidated figure appears only when Finance approved a rate for every amount in scope; otherwise the native amount stays visible and the total reads **Unavailable**.
- Two attribution models are never added together, and a deal with no stored touch stays in its own **unknown** group instead of being folded into a channel.
- The AI narrative provider is off until an approved provider and data-processing policy are configured, and every generated narrative still needs an independent reviewer before distribution.
- Review privacy notices, consent evidence, retention periods and applicable marketing law with the organization before publishing a form or contacting leads. The application records the preference and its source; it does not decide whether the organization's notice or legal basis is sufficient.
