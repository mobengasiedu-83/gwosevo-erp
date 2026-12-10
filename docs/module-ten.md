# Module 10 — Marketing campaigns and lead generation

**Status:** Installed locally. The migration creates campaign, task, affiliate, landing-page, consent, and lead-attribution storage. It does not send campaign messages or create commission payments.

## Access

The module appears in the sidebar as **Marketing & Digital Analytics**, with **Marketing Dashboard** and its child sections — **Campaigns**, **Landing pages**, **Affiliates & referrals** and **Contact preferences** — followed by **Website & App Analytics**, **Reports & sync health**, **Search & SEO**, **Advertising**, **Attribution**, **Connector Insights** and **Connector Reporting**. Each child section opens the same dashboard at `/marketing?section=<name>` and shows only its own panel, so a colleague can bookmark the section they use. Connector configuration is not part of this menu: every connector and API integration setting stays in **Integration & API Management** (see Module 21). The dashboard is the same campaign workspace previously reached from Commercial → **Marketing campaigns**. The active Administrator role is the application superadmin and receives all registered permissions, including the Module 10 permissions. Other roles need `marketing.view` and the relevant management permissions:

- `marketing.manage` — create campaigns and update status, owner, and actual spend.
- `marketing.tasks.manage` — add, complete, or reopen campaign tasks.
- `marketing.landing_pages.manage` — create draft or published landing pages.
- `marketing.affiliates.manage` — register referral partners and approved commission rates.
- `marketing.consent.manage` — record or withdraw contact preferences and view destination details.
- `marketing.analytics.view` — see the read-only Google Analytics 4 report menus.
- `marketing.analytics.manage` — load a report menu for the chosen period and manage property mapping, sync frequency and property checks.
- `marketing.analytics.mapping` — the mapping, sync-frequency and “check this property with Google” actions without the load action.
- `marketing.analytics.realtime` — read the live Realtime tab.
- `marketing.analytics.sync.manage` — queue hourly, nightly, backfill or exact-window property reads (`analytics.sync.manage` in the specification).
- `marketing.analytics.export` — save GA4 report definitions, queue CSV/XLSX/PDF exports and download a colleague's export (`reports.export` in the specification).
- `marketing.analytics.schedule` — create and stop email delivery schedules for saved GA4 reports (`reports.schedule.manage` in the specification).

- `marketing.attribution.view` — read the lead-cohort funnel, one model's credit and the Finance reconciliation.
- `marketing.attribution.manage` — queue a refresh that re-prices the organization's closed deals from Finance's documents.
- `executive.view` — read the executive KPI board, its coverage, targets and briefings.
- `executive.manage` — save targets and weekly or monthly briefing schedules.
- `alerts.manage` — create, pause and acknowledge executive alert rules.
- `insights.generate` — queue an AI narrative over the aggregate executive snapshot.
- `insights.review` — approve or reject a generated narrative before it can be distributed.

Grant permissions through Administration → Roles & Permissions. CRM audience filters and attributed lead details also require `leads.view`; results stay within the user's existing lead access scope.

## Dashboard sections

The dashboard keeps one shared header, four key figures (campaigns, active campaigns, attributed leads, converted leads) and a section tab bar. Each tab is a real URL, so a refresh or a shared link opens the same section:

| Section | URL | What it holds |
| --- | --- | --- |
| Overview | `/marketing` | Status donut, planned-budget-versus-spend bars per channel, and the five most recent campaigns. |
| Campaigns | `/marketing?section=campaigns` | The campaign planning form and the full paginated campaign register. |
| Landing pages | `/marketing?section=landing-pages` | The landing-page form and every page grouped under its campaign, marked **Published** or **Draft**. |
| Affiliates & referrals | `/marketing?section=affiliates` | The referral-partner form and the partner register with approved commission rates. |
| Contact preferences | `/marketing?section=consent` | The consent form and the recorded marketing preferences, shown only to `marketing.consent.manage` holders. |

An unknown `section` value falls back to the overview. The header actions (**Plan a campaign**, **Website & app analytics**) are always available, and the analytics button appears only with `marketing.analytics.view`.

The two overview charts are drawn with plain CSS and SVG, so no charting library, browser extension or external request is involved:

- The **status donut** is a conic gradient whose segments come from the campaign counts. Its centre states the campaign total, and the legend repeats each status with its count and percentage. Screen readers read the whole mix from the chart's accessible label.
- The **budget and spend bars** compare planned budget with recorded actual spend for each primary channel, scaled against the largest value in the organization. Each channel also states its campaign count and, where a budget exists, the percentage already spent; the panel closes with organization totals. These are planning figures and never finance transactions.

An organization with no campaigns sees an empty state instead of an empty chart, and a colleague without a management permission sees which permission an administrator must grant instead of a form.

## Website and app analytics (read-only)

**Website & App Analytics** shows the organization's Google Analytics 4 figures. Configuration stays in Module 21: a super administrator saves the shared Google OAuth application and a role with Analytics & Reporting manage access adds the GA4 property IDs and authorizes each Google account. This page never sends ERP data to Google Analytics and never requests visitor-level identifiers; it asks only for aggregate totals and breakdowns of the period you choose.

1. Open **Marketing & Digital Analytics → Website & App Analytics**. The report menus are **Overview**, **Acquisition**, **Audience**, **Engagement**, **Pages & screens**, **Landing pages**, **Devices**, **Geography**, **Key events**, **Product comparison** and **Realtime**. Each menu keeps its own tab in the URL, so a bookmarked menu opens where it was left; links written as `?report=channels` or with `?product_id=<mapped property>` open the same menu and property.
2. Choose the period and scope in **Period and scope**: a start and end date (the default is the last 28 complete days ending yesterday, and one report may cover at most 366 days), one property or every enabled property, one platform (**Website** or **Mobile app**, where a property mapped to both belongs to either) and one default channel group or every channel. A hand-entered range that is incomplete, reversed or longer than 366 days falls back to the default window and the page says so.
3. Reading a dated menu never calls Google. The page renders what the ERP stored for that menu, period, property set and filters, together with the coverage dates, the capture time, and a status: complete, partial (a property has nothing stored for the period), stale (older than twelve hours), empty or missing (nothing stored yet). A user with `marketing.analytics.manage` presses **Load <menu> for <period>** to ask Google once for the property in scope or for every enabled property; the successful answer replaces that menu's stored blocks for those filters and the button names the period it acts on.
4. **Export <menu> (CSV)** downloads the figures exactly as the screen shows them, with the report name, period, channel, status and capture time above one block per breakdown. Exporting needs `marketing.analytics.view` and never contains a figure the reader could not see; **Realtime** and **Product comparison** are assembled differently and are not exported.
5. **Overview** shows active users, new users, sessions, views, engaged sessions, key events, engagement rate, engagement time and average engagement time for the exact period, each with the change against the previous period of the same length, followed by the daily sessions chart. Average engagement time is engagement time divided by active users, because Google reports the total rather than the average. Read the chart by its numbers: the header states the period, the session total, the highest day and the daily average, and the highest day keeps its value above the marker. Hover or focus the chart to show a crosshair and a read-out for the nearest day with its sessions, active users and difference from the daily average; with the chart focused, the left and right arrow keys step through the days, Home and End jump to the first and last day, and Escape clears the read-out. The **Sessions** and **Average …** buttons in the chart legend hide or show those layers, and **Show the daily numbers** opens the same figures as a scrollable table.
6. **Acquisition**, **Audience**, **Engagement**, **Pages & screens**, **Landing pages**, **Devices**, **Geography** and **Key events** list the stored rows of their dimension with the metric columns and a totals row, mark rows Google withheld for privacy, and say when the property returned no rows for the period instead of showing zeros. **Audience** asks for country, device category, operating system and platform as four separate reports, because Google refuses to combine unrelated demographic dimensions. Google withholds demographic detail below its privacy threshold, so suppressed rows appear as “(other)” and the visible rows can add up to less than the footer total.
7. **Product comparison** keeps one line per property with its figures, its change against the previous period, the period it actually covers, when it was stored and what Google's last property check answered. Properties are never added together here, because a combined line would hide which product lost traffic, and active users appear once per property.
8. **Realtime** reads Google's “last 30 minutes” view live for one property at a time: active users, views and key events plus a table of active screens. Nothing on this tab is stored, an answer is held for at most 30 seconds so reloading the page does not repeat the request, and **Refresh realtime figures** asks Google again. Reading it needs `marketing.analytics.realtime` or `marketing.analytics.manage`; other users see the stored menus and an explanation that live activity needs that permission.
9. Map each property to its product name, display name on reports, platform, business owner and technical owner so colleagues select a product instead of a GA4 property ID, and choose the sync frequency per property: **On demand only**, **Daily (scheduled)** or **Hourly (scheduled)**. **Check this property with Google** asks Google which of the approved report fields the property can answer and stores the answer on the property card, so an empty menu explains itself before someone loads it.

The daily sessions chart is drawn as an SVG line inside the page. Pointing at a day or moving through the days with the arrow keys highlights the marker and the matching crosshair, and the read-out above the plot names the date with its sessions, active users and difference from the daily average. Every figure is rendered on the server, so without JavaScript the page still shows all the numbers, the labelled peak and the daily table; the motion-only effects are disabled when the operating system asks for reduced motion.

Figures are stored in `google_analytics_report_snapshots`, one row per property, report menu, block, channel filter and period, so a menu renders the last good read without contacting Google again. A channel-filtered read and the unfiltered read of the same period are kept side by side, so clearing the filter shows the figures that were stored for it; the scheduled command always stores the unfiltered read. The hourly `analytics:sync-google` schedule refreshes only properties marked daily or hourly and skips anything still inside its window; `php artisan analytics:sync-google --connection=<id> --tab=<menu>` refreshes one property or one menu for troubleshooting, and `--force` includes properties marked on demand only. A failed request is recorded on the property card and in the integrations log instead of interrupting the other properties, and the previous successful read stays on screen. A property whose connection is disabled in Module 21 → **Connector settings** is excluded from the figures and from scheduled loads, and the page states how many connections are disabled.

Phase 2 automation is described below. Both phases read the same property mappings and share one read-only connector; nothing here sends ERP data to Google Analytics, requests a user identifier or writes to a property.

Every user with `marketing.analytics.view` sees the same organization-level figures. A link that names a property mapped to another organization is refused with 403 instead of being ignored, so a hand-edited address cannot widen the screen. Totals add the properties in scope, so a person who used two products is counted in both; Google Analytics processing delays can still change the newest days; and advertising cost, revenue attribution and return on investment need integrations that this module does not include. The connector remains one-way: revoking access in the Google Account ends reporting for that property.

## Reports, delivery schedules and sync health

**Reports & sync health** (`/marketing/analytics/reports`) is the automation page for the same Google Analytics 4 properties. It needs `marketing.analytics.view`; each action needs its own permission. It sits behind the `marketing_analytics_automation` feature flag (`MARKETING_ANALYTICS_AUTOMATION`, default on) and returns 404 when the flag is off.

| Area | What it shows | Action and permission |
| --- | --- | --- |
| Sync health | One row per mapped property: status (Current, On demand, Stale, Failing, Reconnect needed), last successful read, stored coverage in days, and the newest attempt with its menu, window, attempt count and provider error. Tiles count queued chunks, the age of the oldest one, properties needing attention and stored exports. | `marketing.analytics.sync.manage` queues a read: Hourly (newest complete day), Nightly catch-up (last 7 days), Backfill (last 90 days in 7-day chunks) or an exact window. |
| Recent sync runs | One row per property, menu and window with mode, status, attempts, stored rows and finish time. | — |
| Saved reports | Approved definitions: one dated menu, one product, one platform, one channel and one window (last 7, 28 or 90 complete days, or fixed dates). Re-saving a name increments its version; the stored definition is frozen with its metrics. | `marketing.analytics.export` or `marketing.analytics.manage`. |
| Delivery schedules | Frequency (daily, weekly, monthly), format, recipient count, next send, last send and the last error. | `marketing.analytics.schedule` or `marketing.analytics.manage`. **Stop** ends a schedule. |
| Export history | Every export with its period, format, status, rows, size, expiry, and a **Download** link while the file exists. | `marketing.analytics.export` or `marketing.analytics.manage` queues an export; the requester or an export-permission holder downloads it. |

A unit of work is a chunk: one property, one report menu and one date window. The page and the scheduler call the same service (`AnalyticsSyncService`), so a manual and a scheduled read produce the same grain. Each chunk is dispatched as `SyncPropertyReportJob`, which is unique per property, menu and window, and the service also takes a cache lock on that grain before reading. Every block of the chunk is read before anything is written; the answers and the affected daily rows are then replaced inside one transaction. The consequences: replaying a chunk updates its own rows instead of duplicating them, a chunk that fails halfway keeps the previous figures, and the sync-run row records attempts, outcome and the provider's error code.

Days are complete in the property's own timezone. The hourly mode reads the newest complete day and refreshes the rolling 28-day display window; the nightly mode re-reads the last seven complete days because Google keeps revising them; a backfill walks 90 days seven days at a time; an exact window reads only the dates chosen. Properties marked **On demand only** are never picked up by the scheduler. Daily history lives in `google_analytics_daily_facts`, one row per property, menu, block, dimension value and day, which is also the coverage the health table reports. Period figures still come from Google's exact-period answer; daily rows are never added together to invent a period total.

Access tokens are cached (encrypted) until shortly before Google says they expire, and refreshed under a per-connection lock. When the token answer omits the refresh token the stored one is kept; when Google answers `invalid_grant` the property is paused, marked **Reconnect needed** and every queued read for it is skipped until somebody reconnects the account in Module 21 → **Connector settings** — the stored figures stay in place throughout. A 429 or a transient 5xx is retried with Google's `Retry-After` when it sends one, otherwise with a jittered exponential wait, up to five attempts; a permanent 403 or 400 is recorded for operator review instead of being retried.

Exports are queued (`POST /marketing/analytics/exports`) and written by `ExportReportJob` into private storage under `analytics/exports/<organization>/`. CSV, Excel (XLSX) and PDF are produced without an extra package, from the same stored board the screen renders, so queueing an export never spends Google quota. Every text cell that begins with `=`, `+`, `-`, `@`, a tab or a carriage return is prefixed with an apostrophe, so a provider dimension value cannot become a spreadsheet formula. A file is offered only when it is complete, downloaded through a route that authorises the organization, the requester and the expiry on every click, and deleted seven days later by `analytics:prune-exports`; the row stays in the history with its expiry noted.

A schedule stores only recipient user ids. `DeliverReportJob` creates one delivery occurrence per schedule run time (the `occurrence_key` is unique, so two workers or an overlapping scheduler produce one export and one mail), `ExportReportJob` writes the file, and `DeliverAnalyticsExportJob` resolves the recipients again at that moment: an inactive account, a removed organization membership or a withdrawn analytics permission receives nothing, and the schedule records why. Each mail links to a signed download that is bound to that recipient and expires with the file.

No provider probe runs on the fifteen-minute health check: it reads the last successful run, the newest attempt, the token state and the stored coverage, so it never spends the property's quota. A stale property (no success in 26 hours) or a failing one is alerted in the integrations log at most once an hour and marked on the health table. Health therefore distinguishes *no data yet* from *zero traffic*, and a failed read never erases the last good figures.

### Commands and schedules

| Command | Purpose |
| --- | --- |
| `php artisan analytics:dispatch --mode=hourly` | Queue the newest complete day and the rolling display window for hourly properties (scheduled hourly at :05). |
| `php artisan analytics:dispatch --mode=nightly` | Queue the seven-day late-data re-read for daily and hourly properties (scheduled 02:15). |
| `php artisan analytics:dispatch --mode=backfill --connection=<id>` | Queue the 90-day backfill in seven-day chunks for one property; add `--from=`/`--to=` for a bounded window. |
| `php artisan analytics:dispatch --mode=manual --connection=<id> --from=YYYY-MM-DD --to=YYYY-MM-DD` | Queue exactly one window. |
| `php artisan analytics:deliver-reports` | Queue the delivery schedules that are due (scheduled every five minutes). |
| `php artisan analytics:prune-exports` | Delete export files whose seven-day window has closed (scheduled 03:30). |
| `php artisan analytics:check-health` | Record and alert the health of every mapped property (scheduled every fifteen minutes). |
| `php artisan analytics:sync-google` | Phase 1 command: refresh the stored report menus directly, for troubleshooting. |
| `php artisan analytics:sync-ads` | Phase 4 command: store the settled advertising windows for every mapped Google Ads and Meta Ads account (scheduled 04:40); `--account=`, `--organization=` and `--queue` narrow it or hand each account to the queue. |
| `php artisan marketing:reconcile-attribution` | Phase 5 command: rebuild the revenue facts from Finance's issued invoices, posted payments and issued credit notes, then re-credit every won deal (scheduled hourly at :20); `--organization=` narrows it and `--queue` hands the run to the queue. |
| `php artisan marketing:evaluate-alerts` | Phase 6 command: evaluate every enabled executive alert rule against complete windows (scheduled daily at 05:50); `--organization=` narrows it and `--queue` hands each organization to the queue. |
| `php artisan marketing:deliver-briefings` | Phase 6 command: dispatch every due weekly or monthly executive briefing (scheduled every fifteen minutes); `--organization=` narrows it and `--queue` hands each briefing to the queue. |

### Deploying the automation

Run the additive migration (`php artisan migrate`), reseed the identity permissions (`php artisan db:seed --class=IdentitySeeder`) and grant the three new permissions to the roles that need them. Keep a queue worker running (`php artisan queue:work --tries=5`) and Laravel's scheduler (`php artisan schedule:run` every minute); without them the reads, exports and delivery mails stay queued. Confirm `QUEUE_CONNECTION`, `CACHE_STORE` (the token and chunk locks need a shared store in production, for example Redis) and writable private storage under `storage/app/private`. Set `MARKETING_ANALYTICS_AUTOMATION=false` to hide the page without reverting the deploy. Redis and Horizon are supported but not required.

## Connector insights (read-only)

**Connector Insights** (`/marketing/insights`) is a read-only board for the marketing platform connectors configured in Module 21. Google Analytics keeps its own page above because it stores a 28-day history; every other measurement connector stores its figures when someone runs **Check access** or refreshes from a dashboard, and these boards render the latest reading per connector group:

| Board | URL | Figures shown |
| --- | --- | --- |
| All groups | `/marketing/insights` | One row per platform with connection count, headline figures, failing checks and the last check |
| Analytics & Reporting | `/marketing/insights/analytics` | Visits, actions, bounce rate, event volumes and CDN requests and bandwidth for Clarity, Matomo, Hotjar, Plausible, Mixpanel, Amplitude, PostHog and Cloudflare |
| SEO & Web Performance | `/marketing/insights/seo_insights` | Verified sites, clicks and impressions, domain rank, traffic estimates, authority scores and Core Web Vitals |
| Advertising | `/marketing/insights/advertising` | Seven-day clicks, impressions, cost and conversions next to each ad account's status and currency |
| Social & Media Analytics | `/marketing/insights/social_analytics` | Followers, reach, engagement, watch time, message delivery and delivery-network bandwidth |

1. Open **Marketing & Digital Analytics → Connector Insights** and choose a group, or stay on **All groups** for the summary.
2. Read the tiles at the top: connected accounts, accounts reporting figures, distinct metrics tracked and failing checks, plus the newest check time.
3. In a group view, each platform section lists its accounts with the stored figures, a comparison bar for the headline figure across accounts, and combined totals where more than one account reports the same countable metric. The tiles count up once when the board opens, and pointing at a comparison bar highlights it so accounts are easier to compare.
4. Choose **Refresh … figures** to re-run the documented read-only access check for every enabled connection in that group that you are allowed to manage. The check stores a new snapshot and the page reloads with current numbers; a failing connection is recorded with its provider error and does not hide the accounts that still work.

The board never contacts a provider until someone presses **Refresh**, never writes to a provider, and never renders a credential. Money figures (cost and spend), status codes, currency names, scores and averages are shown per account but never totalled, because a total would mix currencies or add unrelated averages. A metric a provider retires is omitted rather than shown as zero, so an empty slot can also mean the provider no longer returns that figure for this account or plan.

Access needs `marketing.analytics.view` plus the connector group's view permission (`integrations.category.<group>.view`); the refresh action follows that group's manage permission and only refreshes connections the user may manage. A user without any connector group permission reaches the page but sees no group, and the sidebar link is hidden.

## Search Console and SEO (read-only)

**Search & SEO** (`/marketing/search`) reports the Google Search Console properties verified in Module 21 → Connector settings → Google Search Console. `/marketing/search-performance` opens the same screen, so an older bookmark still works.

The screen has seven menus: **Search overview**, **Queries**, **Pages**, **Devices**, **Countries**, **Sitemaps** and **URL inspection**. With more than one property the property tabs filter every menu; **All properties** sums the properties in scope.

| Area | What it shows |
| --- | --- |
| Headline tiles | Clicks, impressions, average CTR and average position for the window, each with the change against the previous window of the same length |
| Declining clicks | Pages and queries whose clicks fell by at least the configured percentage against the previous full window, listed only when the earlier window carried at least the configured impressions, so a quiet row with a big relative move is not treated as a decline |
| Daily clicks | An SVG line chart of the daily series with a rounded value axis, labelled first, middle and last dates, a peak marker, an average line, hover/focus read-outs, arrow-key stepping, and legend buttons that switch the line and average layers |
| Top search queries and landing pages | Ten rows each on the overview, with impressions, CTR, average position and a share bar |
| Queries, Pages, Devices, Countries | A paged table per grain with clicks, the change against the previous window, impressions, CTR and average position. CTR is clicks divided by impressions and average position is weighted by impressions, so a busy row is not averaged away by a quiet one |
| Sitemaps | Every submitted sitemap with its type, last submitted time, last read time, pending state, error and warning counts and the submitted URL counts the provider reports. Read-only: nothing is submitted, pinged or removed |
| URL inspection | One URL at a time for the selected property, storing the verdict, coverage state, robots.txt state, indexing state, canonical and last crawl time. The answer is a sample for that URL, never a site-wide indexing count |
| Connected properties | One row per verified property with its figures, reported window and last load time, plus the stored error when the last request failed |

1. Open **Marketing & Digital Analytics → Search & SEO**. Choose a property to scope a menu, or leave **All properties** selected to sum every enabled property.
2. Users with `seo.mapping.manage` (or the earlier `marketing.analytics.manage`) press **Load latest settled 28-day figures** to store a new window. Each load stores the provider's own aggregate totals, the daily series and one row per grain — date, query, page, device and country — for the reported window **and** the window before it, which is what makes a per-row change possible.
3. On **Sitemaps**, the same permission refreshes the list from Search Console. On **URL inspection**, a user with `seo.inspect` submits a URL that belongs to the selected property; the request is validated and the daily allowance is checked before anything is sent, and the verdict appears once a worker answers.
4. Read the change on each row and tile: a rising average position is shown as a decline because a lower number means a better rank.

The window ends three days ago because Search Console reporting lags by about two days. Google withholds low-volume searches, so the daily rows can add up to slightly less than the provider totals and a query or page table is never the complete picture; when the stored table reached its row cap the screen says so and the headline totals still come from the provider's own aggregate query. Average CTR and average position across several properties are weighted by impressions rather than averaged. **Clicks are organic search clicks from Search Console, not GA4 sessions** — the two figures measure different things and are not interchangeable.

Permissions and scope: reading needs `seo.view` (a role that already has `marketing.analytics.view` keeps access), loading figures and refreshing sitemaps need `seo.mapping.manage`, and inspecting a URL needs `seo.inspect`. Every action re-checks the active organization on the server, so a property that belongs to another organization is refused rather than ignored. The daily inspection allowance defaults to 200 per property and is configurable; once it is spent a request is stored as **deferred** with no verdict, and nothing is sent to Google.

The daily command `analytics:sync-search-console` (04:20) refreshes every enabled property with a connected Google account; `--site=`, `--organization=` and `--queue` narrow it or hand each property to the queue as its own job. The connector keeps the read-only `webmasters.readonly` scope: sitemaps are only listed and a URL is only inspected on request, so no write scope is requested and nothing at Google is changed. Phase 3 of this work is behind `MARKETING_SEARCH_CONSOLE_SEO` (default on); disabling it hides the row-level menus, sitemaps and URL inspection while the overview keeps reporting.

## Advertising performance (read-only)

**Advertising** (`/marketing/advertising`) reports the Google Ads and Meta Ads accounts that were added in Module 21 → Connector settings → Advertising and then mapped on this page. The mapping records the product the account belongs to and, for Meta, the attribution window; the credentials stay on the connector connection, so the same token is never entered twice.

| Area | What it shows |
| --- | --- |
| Overview | Spend, impressions, clicks, CTR, conversions, CPC, CPM, CPA and platform-reported ROAS for the reported window, each with the change against the window before it, plus a daily trend chart |
| Campaigns / Ad groups / ad sets / Ads | One paged table per grain with native spend, impressions, clicks, CTR, CPC, CPM, conversions and the provider's action type, plus the per-row click change |
| Spend | Native spend per day, and the converted amount where an approved exchange rate covers the account currency and day |
| ROAS | Conversion value divided by spend at the campaign grain, labelled with the provider's own action type and attribution window |
| Connected advertising accounts | Provider, product, account currency, timezone, attribution window, stored rows, last read and the stored provider error |

1. A role with `integrations.category.advertising.manage` adds the Google Ads or Meta Ads account with read-only credentials in Module 21. The Google Ads connection needs a developer token, an OAuth client with the `adwords` scope, a refresh token and optionally the manager (login) customer ID; Meta needs a system user token with `ads_read`, an optional app secret and a pinned Graph API version.
2. On **Advertising**, a user with `ads.mapping.manage` chooses **Add to reporting**, names the product and picks the attribution window. Meta offers 7-day click and 1-day view, 1-day click and 1-day view, 7-day click or 1-day view; Google Ads reports its own conversion actions, so its window is the provider default and is labelled as such.
3. **Load latest settled 28-day figures** reads two windows: the reported window and the window before it, both ending two days ago because both providers restate their most recent day. The command `analytics:sync-ads` (04:40) runs the same read for every mapped account.
4. Read a row at one grain only. A campaign total is the provider's own campaign figure; its ad groups and ads are stored as separate rows and are never added to it, because that would count the same money twice.

Costs are stored in the account's own currency and the provider's timezone is kept with each row. A consolidated figure is shown only when every amount in scope could be converted with a rate Finance approved for that currency on or before that day, and the rate, its date and its source are kept on each converted row. A currency with no approved rate leaves the consolidated amount **Unavailable** and keeps the native amount visible; the ERP never invents a fallback rate. A rate edited later does not rewrite figures that were already converted — load the window again to apply it. CTR, CPC, CPM, CPA and ROAS are computed from the two figures shown and read as **N/A** when a denominator is zero. Google Ads and Meta Ads conversions use different definitions and attribution windows, so they are never summed as if they were unique sales, and platform ROAS is not audited revenue.

Permissions and scope: reading needs `ads.view`; the spend, value and ROAS figures additionally need `ads.cost.view` and are not rendered without it; loading figures, mapping an account and saving an exchange rate need `ads.mapping.manage`. Every action re-checks the active organization on the server, so another organization's account or connection is refused before a provider is contacted. Phase 4 is behind `MARKETING_ADVERTISING` (default on); disabling it removes the page and its menu item and leaves stored figures untouched.

The screen is read-only towards every provider. Google Ads is read with GAQL through `googleAds:search`; Meta with the Marketing API Insights endpoint using an explicit level, `time_increment=1` and the saved attribution window, following the provider's own paging link. No mutate endpoint is built: the ERP cannot create a campaign, change a budget, pause an ad or publish anything, and no conversion is sent back to a provider. Reconcile a figure against the provider's own report for the same dates, level, currency and attribution settings before using it in a management pack.

## Attribution and revenue reconciliation

**Attribution** (`/marketing/attribution`) answers which arrival earned a deal and what Finance actually billed for it. Reading needs `marketing.attribution.view`; **Refresh from Finance** needs `marketing.attribution.manage` and queues the run instead of recomputing while the page loads.

| Tab | What it shows |
| --- | --- |
| Funnel | The lead cohort captured in the period and how many of those same leads were qualified, became opportunities and were won, with each step's rate. Sessions come from the stored GA4 daily totals. Advertising spend, won revenue, cost per lead, cost per won deal and return on investment follow. |
| Credit by model | One model and one revenue basis at a time, with the credited revenue per currency, the unknown bucket kept separately, and a row per deal naming the source, medium, campaign, content, term, position, capture time and consent status of the touch that earned it. |
| Finance reconciliation | Each model and basis compared with the Finance documents behind it, per currency, with the variance and whether the two agree. |

How a touch is captured: only the five standard UTM fields, a permitted click ID (`gclid`, `gbraid`, `wbraid`, `fbclid`, `msclkid`, `ttclid`, `li_fat_id`, `scclid`), the landing path without its query string and the referring host are stored. A campaign value that looks like an email address, an absolute URL or a run of seven or more digits is dropped, because a UTM value comes from a public link and a person's details must never be copied into a report. Consent is recorded as it was asserted at submission — **granted** only when a box was ticked, otherwise **unknown**. A landing-page visit stores the first and latest arrival on the visitor's session, and the form submission attaches them to the new CRM lead even when the form's own address carries no tracking parameters. Provider lead forms (Facebook Lead Ads, for example) store their own event key and Meta's lead timestamp, so a replayed webhook writes one touch and never a second one.

A lead typed straight into the CRM has no web arrival to read, so it stores no touch and its deal appears in the **unknown** group unless a provider lead form or a landing page captured the arrival that brought the person.

How a deal is credited: two versioned models are stored — `first_touch.v1` keeps the earliest permitted arrival, `last_non_direct.v1` keeps the latest arrival that still carried marketing evidence and skips a direct visit. Both read only touches from the 30 days (`ATTRIBUTION_LOOKBACK_DAYS`) before the lead was created, so a later visit cannot claim a lead that already existed. When neither finds evidence the deal is credited to the unknown bucket, which every report shows separately instead of folding it into a channel. Two models are never added together, because that would credit the same deal twice.

How money is priced: the **booked** basis is the issued invoice's net amount and the **collected** basis is a posted payment's amount less the tax share it carried; an issued credit note is stored as a negative refund. Tax is kept beside each fact and never attributed. Facts are keyed by Finance's own event identity, so re-reading the same invoice, payment or credit note never adds the amount twice. They are rebuilt when a Finance invoice is issued, when a payment is posted, when a credit note is approved, hourly by `marketing:reconcile-attribution`, and whenever **Refresh from Finance** is used. Money keeps its own currency; a consolidated figure is shown only when Finance approved a rate for every amount in scope, and a currency with no rate leaves the figure **Unavailable**.

To credit a deal, link its invoice in Finance: the invoice form accepts an optional **Deal ID**. Without that link Finance has nothing to price the deal from, and the reconciliation will show credited revenue with no Finance amount.

## Executive intelligence and AI

**Executive Dashboard** (`/marketing/intelligence`) is the organisation-level board for management. It reads the stored facts the other phases already maintain — GA4 daily totals, advertising campaign rows, CRM leads and opportunities, and Finance revenue facts — and contacts no provider while the page loads, so it still opens when a connector is down. Its tabs are **Executive overview**, **Targets**, **Alerts**, **AI insights** and **Briefings**, and each tab is a real URL.

| Tab | What it holds |
| --- | --- |
| Executive overview | Sessions, advertising spend, impressions, clicks, platform conversions, leads, qualified leads, opportunities, CRM won deals, open pipeline, Finance revenue, cost per lead, cost per won deal, ROI, platform ROAS and data age, each with its change against the previous complete period of the same length, its target progress, the explanation of how it is measured and a link to the report that owns the number. Below the tiles: platform conversions beside CRM wins, and a coverage table. |
| Targets | The agreed target per metric, product and period, with its direction, owner, current progress and the last revisions. |
| Alerts | Configurable percentage-change rules and the alerts they have fired, with the observed value, baseline, sample and responsible team. |
| AI insights | The aggregate snapshot the model may see, a **Generate insight** action, every run with its model, prompt version, snapshot hash, validation issues and a human **Approve** / **Reject** decision. |
| Briefings | Weekly and monthly schedules, their next run, recipients, last result and the delivery log, plus the reader's own opt-out. |

**Periods and scope.** The default period is the last 28 complete days and one report covers at most 366 days. The product scope only counts a CRM record when a stored touch named that product, which is the same rule Attribution uses; a record is never guessed into a product. A figure's change is only shown when the previous period carries the same metric; a zero baseline reads as "no comparable baseline" instead of inventing a percentage.

**What is deliberately kept apart.** Platform conversions are the advertising platform's own count on its own attribution window. They are shown beside CRM won deals and are never added to them, because an event and a closed deal measure different things. Advertising spend is read at the campaign grain only, because the ad group and ad grains hold the same money again. Money keeps its native currency; a consolidated figure appears only when Finance approved a rate for every amount in scope, and a currency without a rate leaves the figure unavailable rather than zero. **Open pipeline** is a planning figure in deal amounts and is not Finance revenue.

**Coverage and freshness.** The overview states, per source, whether it is current, stale, missing or not configured, how many rows and days the period holds and when the newest row was stored. This separates *zero* from *nothing stored*: a connector that was never loaded reads as missing, not as no traffic. Data older than `EXECUTIVE_STALE_HOURS` (26 by default) raises a freshness notice.

**Targets.** A target stores a metric, product, period, value, unit, direction and optional owner. The unit must be the unit the metric is measured in, so a target can never be compared with a figure in a different unit. Saving the same metric, product and period again replaces the current target, and every save is also written to the target history, so a revised number never erases what was agreed before. A **down** target such as cost per lead is reached when the figure falls.

**Alerts.** A rule compares the last complete days with the complete window of the same length before it; a partial day is never evaluated, because every morning would otherwise look like a decline. Each rule sets its metric, product, percentage threshold, direction (fall or rise), window length, minimum sample, cooldown, responsible team and recipients. Three controls keep the feed quiet: the rule's minimum sample must be met, the same rule cannot fire twice inside its cooldown, and the rule plus the complete window is unique, so evaluating the same window again writes one alert. Recipients are resolved again when the alert fires — a deactivated account, a removed membership or a withdrawn permission receives nothing. An alert is informative only; it never changes a campaign, budget or customer record. `marketing:evaluate-alerts` runs the check daily at 05:50 and `--queue` hands each organisation to the queue.

**AI insights.** The model receives only an aggregate snapshot: metric ids, values, units, the periods and the report each figure came from. It never receives a lead, contact, customer, employee or credential, and the prompt instructs it to treat the snapshot as data rather than instructions. The snapshot is stored with the run and hashed, together with the model name and prompt version, so a claim can be traced to the exact figures behind it. The answer must be structured JSON with observations, hypotheses, recommendations and uncertainty. A validator then checks every claim: an observation must name a metric the snapshot holds and repeat a value within one percent of the stored figure, and a hypothesis must be grounded in known metric ids. A valid answer waits as **pending** for a human with `insights.review`; an answer that cites an unsupported metric or value is stored as **flagged**, keeps its issues and can only be rejected or regenerated — never approved. Only an approved run may appear in a briefing. If the provider is disabled, unconfigured or unreachable, the run is recorded as **failed** with a safe message and the deterministic board continues to work; `EXECUTIVE_AI_*` is the only configuration involved.

**Briefings.** A weekly briefing covers the previous Monday to Sunday and a monthly briefing the previous calendar month, both complete in the schedule's own timezone; the run time is `EXECUTIVE_BRIEFING_HOUR` (06:00 local) on the chosen weekday or day of the month. The recipients are resolved again at delivery, an occurrence is stored once per recipient, and each mail carries a signed link that also re-checks the reader's `executive.view` permission, so forwarding the mail to a colleague without access opens nothing. The delivery log records sent, failed and the reason, and a reader can opt out of the mail from the board or from the briefing page without losing access. Only approved insights for the same product and period are included. `marketing:deliver-briefings` dispatches due schedules every fifteen minutes.

**Permissions and controls.** Reading the board needs `executive.view`; targets and briefing schedules need `executive.manage`; alert rules, pausing and acknowledgement need `alerts.manage`; requesting a narrative needs `insights.generate`; approving or rejecting one needs `insights.review`. The tabs and the sidebar links follow those permissions on the server, so a restricted product or tab is refused before any work is done. Nothing in this phase performs an autonomous advertising or customer action: recommendations are for human review, every AI run records its model, prompt version, snapshot hash and reviewer, and the module never sends a secret or a person's details to a provider. Phase 6 is behind `MARKETING_INTELLIGENCE` (default on) and is hidden with a 404 when disabled.

## Connector reporting (read-only)

**Connector Reporting** (`/marketing/connectors`) is the per-account reporting home for every measurement connector:

| Area | What it shows |
| --- | --- |
| Headline tiles | Connections in scope, connections with a stored reading, stored readings, and leads captured in the last 30 days |
| Connector groups | One card per account with its latest figures, the change against the previous reading, and a small trend line |
| Analytics & reporting connectors | Google Analytics 4 and Google Search Console counts with links to their dedicated screens |
| Lead capture & CRM import | Mapped accounts plus the leads each connector delivered into the CRM, last 30 days and all time |
| How the readings are built | The configure → read → store → report rule the whole module follows |

Each connection also has a report page at **Marketing & Digital Analytics → Connector Reporting → (account)**: the latest figures as tiles with the change against the previous reading and a trend line, the stored readings with the source of each reading (access check, insight refresh or report refresh), the stored check messages, and the provider details. Users with the connector group's manage permission can load a new reading from the report page; the button is hidden otherwise.

Every access check, insight refresh and report refresh stores its figures as a reading, so the trend is built from the connector's own history instead of an estimate. A reading identical to the previous one is not stored again, so a flat line means the figure genuinely did not move, and a metric the provider stops returning is omitted rather than shown as zero. Reporting needs `marketing.analytics.view` plus the connector group's view permission; loading a reading follows that group's manage permission; lead counts additionally need `leads.view` and are hidden for users who cannot read CRM leads. Nothing here writes to a provider or renders a credential.

## Plan and run a campaign

1. Create a campaign with its objective, primary channel, owner, dates, optional budget, and optional CRM audience filters.
2. Open its campaign record to add tasks and assign work.
3. Change the campaign to **Active** when it is ready. Record actual spend for reporting as it accrues.
4. Create a landing page for the campaign. The generated URL is shown after saving. A page must be published and its campaign active before the public form accepts leads.
5. Review attributed leads and conversions from the campaign page. The page uses existing CRM access rules.

Audience counts are estimates based on permitted records at the time displayed. A saved segment stores its filters, not a frozen recipient list.

## Landing-page leads and consent

The public form accepts contact details, company, industry, interests, and an optional affiliate referral code. It requires an email address or phone number. New submissions are attributed to the campaign and create CRM leads. The visit that brought the visitor is stored with the lead as its first and last touch — only the standard UTM values, a permitted click ID, the landing path without its query string, the referring host and the consent status asserted on the form, never a name, email or phone number — so **Attribution** can credit the campaign that earned the deal.

Email and SMS consent boxes are optional and unchecked. An explicit SMS opt-in is also copied to the Module 09 SMS consent register so its send checks can honor that preference. Users with `marketing.consent.manage` can record later opt-ins or withdrawals; an SMS withdrawal synchronizes to the SMS suppression register. Enter phone numbers in international format.

Review applicable privacy notices, evidence requirements, retention periods, and marketing laws with the organization before publishing a form or contacting leads. The application records the supplied preference and source; it does not determine whether the organization's notice or legal basis is sufficient.

## Affiliate attribution and scope

Register an affiliate with a unique organization-level referral code. Add the `ref` query parameter to a landing-page URL to prefill attribution, or submit a code in the form. The campaign record shows the affiliate tied to each attributed lead. The approved commission rate is reference data only: the module does not calculate earned commission, issue invoices, or pay affiliates.

Campaign conversion counts use converted CRM leads. Won revenue and return on investment are reported on **Attribution** from Finance's own invoices, payments and credit notes, never from a platform's conversion value; this dashboard's budget and actual spend remain planning values, not finance transactions. Email campaign sending and SMS campaign sending are not part of Module 10; use separately configured and authorized delivery workflows.

## Local deployment

After pulling the release, run the migration and identity permission seeder using the deployment procedure. Do not copy a development `.env` over production. Module 10 uses the existing database and application key. The GA4 automation adds two optional feature flags — `MARKETING_ANALYTICS_CORE` (Phase 1 menus) and `MARKETING_ANALYTICS_AUTOMATION` (Phase 2 reports, exports, schedules and sync health), both on by default — and relies on the existing queue, cache and private storage settings described under [Deploying the automation](#deploying-the-automation) above.

Search Console adds `MARKETING_SEARCH_CONSOLE_SEO` and Advertising adds `MARKETING_ADVERTISING`, both on by default. Attribution adds `MARKETING_ATTRIBUTION` (on by default) and reads `ATTRIBUTION_LOOKBACK_DAYS` (30), `ATTRIBUTION_BASE_CURRENCY` (the reporting currency, default `GHS`) and `ATTRIBUTION_STALE_HOURS` (48). The identity seeder registers `ads.view`, `ads.cost.view`, `ads.mapping.manage`, `marketing.attribution.view` and `marketing.attribution.manage`; grant `ads.view` to whoever reads advertising, `ads.cost.view` only to roles allowed to see spend and ROAS, and `ads.mapping.manage` to whoever may load figures and save exchange rates. Grant `marketing.attribution.view` to whoever reads the funnel and the credit table, and `marketing.attribution.manage` to whoever may queue a refresh. Advertising also reads `ADS_WINDOW_DAYS` (28), `ADS_LAG_DAYS` (2), `ADS_BASE_CURRENCY` (the reporting currency, default `GHS`), `ADS_GOOGLE_API_VERSION` and `ADS_META_API_VERSION`; the two API versions must be ones the connected accounts are permitted to call. The daily `analytics:sync-ads` command and the hourly `marketing:reconcile-attribution` command need the scheduler, and `--queue` needs a queue worker.

Executive intelligence adds `MARKETING_INTELLIGENCE` (on by default), `EXECUTIVE_TIMEZONE`, `EXECUTIVE_STALE_HOURS` (26), `EXECUTIVE_ALERT_WINDOW_DAYS` (7), `EXECUTIVE_BRIEFING_TIMEZONE`, `EXECUTIVE_BRIEFING_HOUR` (6) and the optional AI provider `EXECUTIVE_AI_ENABLED` (off), `EXECUTIVE_AI_BASE_URL`, `EXECUTIVE_AI_API_KEY`, `EXECUTIVE_AI_MODEL` and `EXECUTIVE_AI_TIMEOUT` (45). The identity seeder registers `executive.view`, `executive.manage`, `alerts.manage`, `insights.generate` and `insights.review`, and the built-in **Executive** role receives them with read access to attribution, leads and opportunities; grant them through Administration → Roles & Permissions to the people who need them. The AI provider stays off until an approved provider and data-processing policy are confirmed, and every generated narrative still needs a reviewer. The scheduler must run `marketing:evaluate-alerts` (daily 05:50) and `marketing:deliver-briefings` (every fifteen minutes), and `--queue` needs a queue worker. Run the additive migration and reseed the identity permissions after pulling the release; no existing table is rewritten.
