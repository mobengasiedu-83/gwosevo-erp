# Module 10 — Marketing campaigns and lead generation

**Status:** Installed locally. The migration creates campaign, task, affiliate, landing-page, consent, and lead-attribution storage. It does not send campaign messages or create commission payments.

## Access

The module appears in the sidebar as **Marketing & Digital Analytics**, with **Marketing Dashboard** and its child sections — **Campaigns**, **Landing pages**, **Affiliates & referrals** and **Contact preferences** — followed by **Website & App Analytics**, **Search Performance**, **Connector Insights** and **Connector Reporting**. Each child section opens the same dashboard at `/marketing?section=<name>` and shows only its own panel, so a colleague can bookmark the section they use. Connector configuration is not part of this menu: every connector and API integration setting stays in **Integration & API Management** (see Module 21). The dashboard is the same campaign workspace previously reached from Commercial → **Marketing campaigns**. The active Administrator role is the application superadmin and receives all registered permissions, including the Module 10 permissions. Other roles need `marketing.view` and the relevant management permissions:

- `marketing.manage` — create campaigns and update status, owner, and actual spend.
- `marketing.tasks.manage` — add, complete, or reopen campaign tasks.
- `marketing.landing_pages.manage` — create draft or published landing pages.
- `marketing.affiliates.manage` — register referral partners and approved commission rates.
- `marketing.consent.manage` — record or withdraw contact preferences and view destination details.
- `marketing.analytics.view` — see the read-only Google Analytics 4 report menus.
- `marketing.analytics.manage` — load a report menu for the chosen period and manage property mapping, sync frequency and property checks.
- `marketing.analytics.mapping` — the mapping, sync-frequency and “check this property with Google” actions without the load action.
- `marketing.analytics.realtime` — read the live Realtime tab.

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

Every user with `marketing.analytics.view` sees the same organization-level figures. A link that names a property mapped to another organization is refused with 403 instead of being ignored, so a hand-edited address cannot widen the screen. Totals add the properties in scope, so a person who used two products is counted in both; Google Analytics processing delays can still change the newest days; and advertising cost, revenue attribution and return on investment need integrations that this module does not include. The connector remains one-way: revoking access in the Google Account ends reporting for that property.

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

## Search performance (read-only)

**Search Performance** (`/marketing/search-performance`) reports the Google Search Console properties verified in Module 21 → Connector settings → Google Search Console. It reads the provider's Search Analytics API for one settled window and shows:

| Area | What it shows |
| --- | --- |
| Headline tiles | Clicks, impressions, average CTR and average position for the window, each with the change against the previous window of the same length |
| Daily clicks | An SVG line chart of the daily series with a rounded value axis, labelled first, middle and last dates, a peak marker, an average line, hover/focus read-outs, arrow-key stepping, and legend buttons that switch the line and average layers |
| Top search queries | Ten queries ordered by clicks, each with impressions, CTR, average position and a share bar |
| Top landing pages | Ten pages ordered by clicks with the same columns and a click-share bar |
| Connected properties | One row per verified property with its figures, reported window and last load time, plus the stored error when the last request failed |

1. Open **Marketing & Digital Analytics → Search Performance**. With more than one property the tabs filter by property; **All properties** sums the properties in scope.
2. Users with `marketing.analytics.manage` press **Load latest settled 28-day figures** to request a new window for the selected property or for every enabled property. A daily scheduled command (`analytics:sync-search-console`) also refreshes the window in the background.
3. Read the change on each tile: a rising average position is shown as a decline because a lower number means a better rank.

The window ends three days ago because Search Console reporting lags by about two days, and the previous window of the same length supplies the comparison. Google withholds low-volume searches, so the daily rows can add up to slightly less than the provider totals and the query list is never the complete picture. Average CTR and average position across several properties are weighted by impressions rather than averaged. The screen never publishes a sitemap, requests indexing, inspects URLs or uses the URL Inspection API, so the connector keeps its read-only `webmasters.readonly` scope.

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

The public form accepts contact details, company, industry, interests, and an optional affiliate referral code. It requires an email address or phone number. New submissions are attributed to the campaign and create CRM leads.

Email and SMS consent boxes are optional and unchecked. An explicit SMS opt-in is also copied to the Module 09 SMS consent register so its send checks can honor that preference. Users with `marketing.consent.manage` can record later opt-ins or withdrawals; an SMS withdrawal synchronizes to the SMS suppression register. Enter phone numbers in international format.

Review applicable privacy notices, evidence requirements, retention periods, and marketing laws with the organization before publishing a form or contacting leads. The application records the supplied preference and source; it does not determine whether the organization's notice or legal basis is sufficient.

## Affiliate attribution and scope

Register an affiliate with a unique organization-level referral code. Add the `ref` query parameter to a landing-page URL to prefill attribution, or submit a code in the form. The campaign record shows the affiliate tied to each attributed lead. The approved commission rate is reference data only: the module does not calculate earned commission, issue invoices, or pay affiliates.

Campaign conversion counts use converted CRM leads; opportunity value, won revenue attribution, and ROI calculations are not included. Campaign budget and actual spend are planning/reporting values, not finance transactions. There are no module-specific `.env` values. Email campaign sending and SMS campaign sending are not part of Module 10; use separately configured and authorized delivery workflows.

## Local deployment

After pulling the release, run the migration and identity permission seeder using the deployment procedure. Do not copy a development `.env` over production. Module 10 uses the existing database and application key; it does not require a new environment variable.
