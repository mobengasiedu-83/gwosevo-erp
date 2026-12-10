<?php

return [
    'modules' => [
        'administration' => ['name' => '01 · System Administration & Configuration', 'available' => true, 'required' => true],
        'identity' => ['name' => '02 · Identity, Users, Roles & Permissions', 'available' => true, 'required' => true],
        'organization' => ['name' => '03 · Organization, Departments & Branches', 'available' => true, 'required' => true],
        'crm' => ['name' => '04 · CRM & Lead Management', 'available' => true, 'required' => false],
        'sales' => ['name' => '05 · Sales Pipeline & Opportunities', 'available' => true, 'required' => false],
        'contracts' => ['name' => '06 · Quotations, Contracts & Client Onboarding', 'available' => true, 'required' => false],
        'contact_centre' => ['name' => '07 · Contact Centre & VitalPBX', 'available' => true],
        'support' => ['name' => '08 · Customer Support & Ticketing', 'available' => true],
        'sms' => ['name' => '09 · SMS & Communication Management', 'available' => true],
        'marketing' => ['name' => '10 · Marketing, Campaigns & Lead Generation', 'available' => true],
        'social_media' => ['name' => '03 · Social Media Management', 'available' => true],
        'commercial' => ['name' => '04 · Commercial & Sales', 'available' => true],
        'hr' => ['name' => '11 · Human Resources & Employee Records', 'available' => true],
        'recruitment' => ['name' => '12 · Recruitment & Assessments', 'available' => true],
        'performance' => ['name' => '13 · Performance Management & Appraisals', 'available' => true],
        'attendance' => ['name' => '14 · Attendance, Leave & Employee Self-Service', 'available' => true],
        'projects' => ['name' => '15 · Projects, Tasks & Team Productivity', 'available' => true],
        'finance' => ['name' => '16 · Finance, Invoicing & Revenue Management', 'available' => true],
        'procurement' => ['name' => '17 · Procurement, Assets & Inventory', 'available' => true],
        'knowledge' => ['name' => '18 · Knowledge Bank & AI Search', 'available' => true],
        'reports' => ['name' => '19 · Reports, Dashboards & Business Intelligence', 'available' => true],
        'automation' => ['name' => '20 · Notifications, Approvals & Automation', 'available' => true],
        'integrations' => ['name' => '21 · Integration & API Management', 'available' => true],
        'security' => ['name' => '22 · Security, Audit, Backup & Monitoring', 'available' => true],
    ],

    /*
    |--------------------------------------------------------------------------
    | Feature flags
    |--------------------------------------------------------------------------
    |
    | Rollout flags for phased work. A flag defaults to on so an existing
    | installation keeps the behaviour it had before the flag existed; set the
    | environment value to false to hide a phase without reverting a deploy.
    |
    */
    'features' => [
        // Phase 1 of the GA4 core work: property mapping, product/date filters,
        // exact-period reporting, realtime and product comparison.
        'marketing_analytics_core' => (bool) env('MARKETING_ANALYTICS_CORE', true),
        // Phase 2 of the GA4 work: queued sync, daily history, saved reports,
        // exports, delivery schedules and sync health.
        'marketing_analytics_automation' => (bool) env('MARKETING_ANALYTICS_AUTOMATION', true),
        // Phase 3 of the marketing work: Search Console row level facts, search
        // type and device/country grains, sitemap monitoring, sampled URL
        // inspection and SEO decline alerts.
        'marketing_search_console_seo' => (bool) env('MARKETING_SEARCH_CONSOLE_SEO', true),
        // Phase 4 of the marketing work: read-only Google Ads and Meta Ads daily
        // facts at campaign, ad group/ad set and ad grains, with finance-approved
        // currency conversion and an advertising dashboard.
        'marketing_advertising' => (bool) env('MARKETING_ADVERTISING', true),
        // Phase 5 of the marketing work: UTM and click-ID touch capture, versioned
        // first-touch and last-non-direct attribution, a lead-cohort funnel and a
        // revenue reconciliation against Finance.
        'marketing_attribution' => (bool) env('MARKETING_ATTRIBUTION', true),
        // Phase 6 of the marketing work: the executive KPI board with targets,
        // complete-window alerts, human-reviewed AI insights and scheduled briefings.
        'marketing_intelligence' => (bool) env('MARKETING_INTELLIGENCE', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Google Search Console and SEO monitoring
    |--------------------------------------------------------------------------
    |
    | Search performance is read for a settled window ending a few days ago
    | because Search Console lags. The row caps bound how much a single sync
    | stores per dimension; the inspection quota mirrors the provider's daily
    | allowance and is enforced before a request is made. A declining figure is
    | only flagged once its previous window carried enough impressions to be
    | meaningful.
    |
    */
    'search_console' => [
        'lag_days' => (int) env('SEARCH_CONSOLE_LAG_DAYS', 3),
        'facts_days' => (int) env('SEARCH_CONSOLE_FACTS_DAYS', 28),
        'query_row_limit' => (int) env('SEARCH_CONSOLE_QUERY_ROWS', 500),
        'country_row_limit' => (int) env('SEARCH_CONSOLE_COUNTRY_ROWS', 200),
        'inspection_daily_quota' => (int) env('SEARCH_CONSOLE_INSPECTION_QUOTA', 200),
        'alert_min_impressions' => (int) env('SEARCH_CONSOLE_ALERT_MIN_IMPRESSIONS', 100),
        'alert_click_drop_percent' => (float) env('SEARCH_CONSOLE_ALERT_CLICK_DROP', 20),
    ],

    /*
    |--------------------------------------------------------------------------
    | Advertising reporting
    |--------------------------------------------------------------------------
    |
    | Google Ads and Meta Ads are read for a settled window because both
    | restate the last day or two. The window length is the reported period; two
    | of those windows are read, so a row can show its own change against the
    | window before it. Costs are kept in the account's own currency and only
    | converted with a rate that Finance approved for that currency and day.
    | Nothing here creates a campaign, changes a budget or publishes an ad.
    |
    */
    'advertising' => [
        'window_days' => (int) env('ADS_WINDOW_DAYS', 28),
        'lag_days' => (int) env('ADS_LAG_DAYS', 2),
        'base_currency' => strtoupper((string) env('ADS_BASE_CURRENCY', 'GHS')),
        'google_api_version' => (string) env('ADS_GOOGLE_API_VERSION', 'v18'),
        'meta_api_version' => (string) env('ADS_META_API_VERSION', 'v21.0'),
        'meta_attribution' => ['7d_click', '1d_view'],
    ],

    /*
    |--------------------------------------------------------------------------
    | CRM and revenue attribution
    |--------------------------------------------------------------------------
    |
    | Each model version is named, so a stored result always says which rule produced it and a new
    | version never silently rewrites history. Both models read only touches that happened in the
    | lookback window before the lead was created: a later visit cannot claim a lead that already
    | existed. First touch keeps the earliest permitted arrival, last non-direct keeps the latest
    | arrival that still carried marketing evidence and skips a direct visit. When neither finds
    | evidence the deal is credited to the unknown bucket, which every report shows separately.
    |
    | A refund or a revised lookback is applied by re-running the affected deals, not by editing a
    | result: the row for that deal, model and basis is replaced, never added to. Revenue is always
    | Finance's own net amount; a conversion value reported by an advertising platform is never used
    | as revenue.
    |
    */
    'attribution' => [
        'lookback_days' => (int) env('ATTRIBUTION_LOOKBACK_DAYS', 30),
        'base_currency' => strtoupper((string) env('ATTRIBUTION_BASE_CURRENCY', env('ADS_BASE_CURRENCY', 'GHS'))),
        'stale_after_hours' => (int) env('ATTRIBUTION_STALE_HOURS', 48),
        'models' => [
            'first_touch.v1' => ['label' => 'First touch', 'direct' => true],
            'last_non_direct.v1' => ['label' => 'Last non-direct touch', 'direct' => false],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Executive intelligence and AI
    |--------------------------------------------------------------------------
    |
    | The executive board reads stored facts only, so a provider outage never empties it. A generated
    | insight is built from an aggregate snapshot with metric ids and source references, contains no
    | person or credential, and waits for a human reviewer before it can appear in a briefing. The AI
    | provider is switched off until an administrator enables it and supplies a key through the
    | environment; the model never receives a record, only totals.
    |
    | "stale_after_hours" is the freshness the board expects of a stored source. "alert_window_days"
    | is the default complete window an alert rule compares when the rule does not set its own, and
    | "briefing.hour" is the local hour a weekly or monthly briefing is due in its own timezone.
    |
    */
    'executive' => [
        'timezone' => (string) env('EXECUTIVE_TIMEZONE', 'UTC'),
        'stale_after_hours' => (int) env('EXECUTIVE_STALE_HOURS', 26),
        'alert_window_days' => (int) env('EXECUTIVE_ALERT_WINDOW_DAYS', 7),
        'ai' => [
            'enabled' => (bool) env('EXECUTIVE_AI_ENABLED', false),
            'base_url' => (string) env('EXECUTIVE_AI_BASE_URL', 'https://api.openai.com/v1'),
            'api_key' => env('EXECUTIVE_AI_API_KEY'),
            'model' => (string) env('EXECUTIVE_AI_MODEL', 'gpt-4o-mini'),
            'timeout' => (int) env('EXECUTIVE_AI_TIMEOUT', 45),
        ],
        'briefing' => [
            'timezone' => (string) env('EXECUTIVE_BRIEFING_TIMEZONE', env('EXECUTIVE_TIMEZONE', 'UTC')),
            'hour' => (int) env('EXECUTIVE_BRIEFING_HOUR', 6),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Brand identity for outbound mail
    |--------------------------------------------------------------------------
    |
    | Mail prints the company name from Administration → System configuration →
    | Branding, and it renders that screen's uploaded logo when the upload is a
    | PNG or JPEG. WebP uploads fall back to the packaged GWO SEVO mark because
    | Outlook cannot display WebP. Set the environment value only when the
    | logo must be fetched from somewhere other than this installation, such as
    | a CDN, since a mail client cannot read a private storage path.
    |
    */
    'brand' => [
        'name' => env('ERP_BRAND_NAME', 'GWO SEVO'),
        'email_logo' => env('MAIL_BRAND_LOGO'),
    ],
];
