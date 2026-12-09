<?php

namespace App\Domain\Integrations;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Str;

/**
 * Read-only marketing platform catalog for the Integration & API Management connector page.
 *
 * Every platform states which category (and therefore which permission) owns it, which figures the
 * connector can read, the documented provider API, the format of its account identifier and the
 * credential fields an administrator must supply. The connector never writes to a provider.
 */
final class MarketingPlatformCatalog
{
    public const CATEGORIES = [
        'seo_insights' => 'SEO & Web Performance',
        'advertising' => 'Advertising',
        'analytics' => 'Analytics & Reporting',
        'social_analytics' => 'Social & Media Analytics',
    ];

    public const PROVIDERS = [
        'bing_webmaster' => [
            'name' => 'Bing Webmaster Tools',
            'category' => 'seo_insights',
            'priority' => 'Medium',
            'retrieves' => 'Bing search clicks, impressions, ranking and indexing coverage',
            'docs' => 'https://learn.microsoft.com/en-us/bingwebmaster/getting-access',
            'identifier' => [
                'label' => 'Verified site URL',
                'format' => 'url',
                'placeholder' => 'https://www.example.com/',
                'help' => 'Use the site URL exactly as Bing Webmaster Tools lists it, including the protocol and trailing slash when shown.',
            ],
            'fields' => [
                'api_key' => ['label' => 'API key', 'required' => true, 'help' => 'Bing Webmaster Tools → Settings → API access.'],
            ],
        ],
        'semrush' => [
            'name' => 'Semrush',
            'category' => 'seo_insights',
            'priority' => 'Medium',
            'retrieves' => 'Domain rank, organic keywords, organic traffic and advertising keyword estimates',
            'docs' => 'https://developer.semrush.com/api/v3/analytics/domain-reports/',
            'identifier' => [
                'label' => 'Domain',
                'format' => 'domain',
                'placeholder' => 'example.com',
                'help' => 'Bare domain without a protocol or path, such as example.com.',
            ],
            'fields' => [
                'api_key' => ['label' => 'API key', 'required' => true, 'help' => 'Semrush → Subscription info → API access.'],
            ],
        ],
        'ahrefs' => [
            'name' => 'Ahrefs',
            'category' => 'seo_insights',
            'priority' => 'Medium',
            'retrieves' => 'Organic traffic estimates, organic keywords and backlink counts',
            'docs' => 'https://docs.ahrefs.com/docs/api/reference/site-explorer/overview',
            'identifier' => [
                'label' => 'Domain target',
                'format' => 'domain',
                'placeholder' => 'example.com',
                'help' => 'Domain or subdomain target, without a protocol or path.',
            ],
            'fields' => [
                'api_token' => ['label' => 'API token', 'required' => true, 'help' => 'Ahrefs → Account settings → API, with Site Explorer access.'],
            ],
        ],
        'moz' => [
            'name' => 'Moz Pro',
            'category' => 'seo_insights',
            'priority' => 'Low',
            'retrieves' => 'Domain authority, page authority and linking root domains',
            'docs' => 'https://moz.com/api-docs/links',
            'identifier' => [
                'label' => 'Domain',
                'format' => 'domain',
                'placeholder' => 'example.com',
                'help' => 'Bare domain, such as example.com.',
            ],
            'fields' => [
                'access_id' => ['label' => 'Access ID', 'required' => true, 'help' => 'Moz API credentials → Access ID.'],
                'secret_key' => ['label' => 'Secret key', 'required' => true, 'help' => 'Moz API credentials → Secret key.'],
            ],
        ],
        'google_pagespeed' => [
            'name' => 'Google PageSpeed Insights',
            'category' => 'seo_insights',
            'priority' => 'High',
            'retrieves' => 'Lighthouse performance score and optimisation opportunities for a page',
            'docs' => 'https://developers.google.com/speed/docs/insights/v5/get-started',
            'identifier' => [
                'label' => 'Page URL',
                'format' => 'url',
                'placeholder' => 'https://www.example.com/',
                'help' => 'Publicly reachable page. Google fetches the page from its own network; this app never requests it directly.',
            ],
            'fields' => [
                'api_key' => ['label' => 'Google API key', 'required' => true, 'help' => 'Google Cloud API key with the PageSpeed Insights API enabled. Restrict the key to that API.'],
            ],
        ],
        'crux' => [
            'name' => 'Chrome UX Report',
            'category' => 'seo_insights',
            'priority' => 'High',
            'retrieves' => 'Real-world Core Web Vitals (LCP, CLS, INP) collected from Chrome users',
            'docs' => 'https://developer.chrome.com/docs/crux/api',
            'identifier' => [
                'label' => 'Page or origin URL',
                'format' => 'url',
                'placeholder' => 'https://www.example.com/',
                'help' => 'CrUX only reports URLs or origins with enough real Chrome traffic; low-traffic pages return no data.',
            ],
            'fields' => [
                'api_key' => ['label' => 'Google API key', 'required' => true, 'help' => 'Google Cloud API key with the Chrome UX Report API enabled.'],
            ],
        ],
        'google_ads' => [
            'name' => 'Google Ads',
            'category' => 'advertising',
            'priority' => 'Very high',
            'retrieves' => 'Campaign impressions, clicks, cost, conversions and return on ad spend',
            'docs' => 'https://developers.google.com/google-ads/api/docs/start',
            'identifier' => [
                'label' => 'Customer ID',
                'format' => 'digits',
                'placeholder' => '1234567890',
                'help' => 'Ten-digit Google Ads customer ID without dashes.',
            ],
            'fields' => [
                'developer_token' => ['label' => 'Developer token', 'required' => true, 'help' => 'Google Ads API Center → developer token.'],
                'client_id' => ['label' => 'OAuth client ID', 'required' => true, 'help' => 'OAuth client from the Google Cloud project with the Google Ads API enabled.'],
                'client_secret' => ['label' => 'OAuth client secret', 'required' => true],
                'refresh_token' => ['label' => 'OAuth refresh token', 'required' => true, 'help' => 'Minted with the https://www.googleapis.com/auth/adwords scope for an account that can read the customer.'],
                'login_customer_id' => ['label' => 'Manager (login) customer ID', 'required' => false, 'help' => 'Only when the customer is reached through a manager account.'],
            ],
        ],
        'meta_ads' => [
            'name' => 'Meta Ads',
            'category' => 'advertising',
            'priority' => 'Very high',
            'retrieves' => 'Facebook and Instagram spend, impressions, clicks and lead counts',
            'docs' => 'https://developers.facebook.com/docs/marketing-apis/',
            'identifier' => [
                'label' => 'Ad account ID',
                'format' => 'meta_account',
                'placeholder' => 'act_1234567890',
                'help' => 'Ad account ID with or without the act_ prefix.',
            ],
            'fields' => [
                'access_token' => ['label' => 'System user access token', 'required' => true, 'help' => 'Long-lived token with ads_read on the ad account.'],
                'app_secret' => ['label' => 'App secret (optional)', 'required' => false, 'help' => 'When set, requests include an appsecret_proof so Meta can confirm the token belongs to the app.'],
                'api_version' => ['label' => 'Graph API version (optional)', 'required' => false, 'help' => 'Defaults to v21.0.'],
            ],
        ],
        'linkedin_ads' => [
            'name' => 'LinkedIn Ads',
            'category' => 'advertising',
            'priority' => 'High',
            'retrieves' => 'B2B campaign performance, lead counts and advertising spend',
            'docs' => 'https://learn.microsoft.com/en-us/linkedin/marketing/',
            'identifier' => [
                'label' => 'Ad account ID',
                'format' => 'digits',
                'placeholder' => '512345678',
                'help' => 'Numeric sponsored ad account ID.',
            ],
            'fields' => [
                'access_token' => ['label' => 'Access token', 'required' => true, 'help' => 'Token with r_ads and r_ads_reporting.'],
                'api_version' => ['label' => 'API version (optional)', 'required' => false, 'help' => 'LinkedIn-Version header value, such as 202411.'],
            ],
        ],
        'tiktok_ads' => [
            'name' => 'TikTok Ads',
            'category' => 'advertising',
            'priority' => 'Medium',
            'retrieves' => 'Video advertising reach, conversions and spend',
            'docs' => 'https://business-api.tiktok.com/portal/docs',
            'identifier' => [
                'label' => 'Advertiser ID',
                'format' => 'digits',
                'placeholder' => '7000000000000000000',
                'help' => 'TikTok Ads advertiser ID.',
            ],
            'fields' => [
                'access_token' => ['label' => 'Access token', 'required' => true, 'help' => 'TikTok for Business developer app token with reporting access.'],
            ],
        ],
        'microsoft_ads' => [
            'name' => 'Microsoft Advertising',
            'category' => 'advertising',
            'priority' => 'Medium',
            'retrieves' => 'Search advertising clicks, spend and conversions',
            'docs' => 'https://learn.microsoft.com/en-us/advertising/',
            'identifier' => [
                'label' => 'Account ID',
                'format' => 'digits',
                'placeholder' => '123456789',
                'help' => 'Numeric Microsoft Advertising account ID.',
            ],
            'fields' => [
                'developer_token' => ['label' => 'Developer token', 'required' => true, 'help' => 'Microsoft Advertising developer token from the account manager.'],
                'client_id' => ['label' => 'OAuth client ID', 'required' => true],
                'client_secret' => ['label' => 'OAuth client secret', 'required' => true],
                'refresh_token' => ['label' => 'OAuth refresh token', 'required' => true, 'help' => 'Minted with the https://ads.microsoft.com/msads.manage offline_access scopes.'],
            ],
        ],
        'x_ads' => [
            'name' => 'X Ads',
            'category' => 'advertising',
            'priority' => 'Low',
            'retrieves' => 'Advertising reach, engagement and conversions',
            'docs' => 'https://docs.x.com/x-ads-api',
            'identifier' => [
                'label' => 'Ad account ID',
                'format' => 'account',
                'placeholder' => '18ce54d4x5',
                'help' => 'X Ads account ID from the ads dashboard.',
            ],
            'fields' => [
                'consumer_key' => ['label' => 'API key', 'required' => true, 'help' => 'X app consumer key with Ads API access.'],
                'consumer_secret' => ['label' => 'API secret', 'required' => true],
                'access_token' => ['label' => 'Access token', 'required' => true, 'help' => 'User access token for the ads account owner.'],
                'access_token_secret' => ['label' => 'Access token secret', 'required' => true],
            ],
        ],
        'snapchat_ads' => [
            'name' => 'Snapchat Ads',
            'category' => 'advertising',
            'priority' => 'Low',
            'retrieves' => 'Ad impressions, video views, conversions and spend',
            'docs' => 'https://developers.snap.com/api/marketing-api/Ads-API/introduction',
            'identifier' => [
                'label' => 'Ad account ID',
                'format' => 'account',
                'placeholder' => '8f0a1b2c-3d4e-5f60-7a8b-9c0d1e2f3a4b',
                'help' => 'Snapchat Ads ad account ID.',
            ],
            'fields' => [
                'access_token' => ['label' => 'Access token', 'required' => true, 'help' => 'Snapchat Marketing API access token for the ad account.'],
            ],
        ],
        'microsoft_clarity' => [
            'name' => 'Microsoft Clarity',
            'category' => 'analytics',
            'priority' => 'High',
            'retrieves' => 'Heatmaps, session recordings and behaviour metrics such as rage clicks and dead clicks',
            'docs' => 'https://learn.microsoft.com/en-us/clarity/clarity-data-export-api',
            'identifier' => [
                'label' => 'Project ID',
                'format' => 'account',
                'placeholder' => 'abcd1234ef',
                'help' => 'Clarity project ID from Settings → Overview. A data export token belongs to one project, so this ID records which project the figures come from.',
            ],
            'fields' => [
                'api_token' => ['label' => 'Data export API token', 'required' => true, 'help' => 'Clarity → Settings → Data Export → Generate new API token. Only project admins can create tokens, and the export API allows 10 requests per project per day.'],
            ],
        ],
        'matomo' => [
            'name' => 'Matomo',
            'category' => 'analytics',
            'priority' => 'High',
            'retrieves' => 'Website visits, actions, bounce rate and visit engagement',
            'docs' => 'https://developer.matomo.org/api-reference/reporting-api',
            'identifier' => [
                'label' => 'Site ID (idSite)',
                'format' => 'account',
                'placeholder' => '1',
                'help' => 'Numeric idSite from Matomo → Administration → Websites → Manage.',
            ],
            'fields' => [
                'base_url' => ['label' => 'Matomo URL', 'required' => true, 'help' => 'HTTPS address of the Matomo installation without index.php, such as https://analytics.example.com.'],
                'token_auth' => ['label' => 'API token (token_auth)', 'required' => true, 'help' => 'Matomo → Personal → Security → Create new token. View access to the site is enough; the connector never writes.'],
            ],
        ],
        'hotjar' => [
            'name' => 'Hotjar',
            'category' => 'analytics',
            'priority' => 'Medium',
            'retrieves' => 'Heatmaps, user feedback and session recordings; the connector reads the site survey list',
            'docs' => 'https://help.hotjar.com/hc/en-us',
            'identifier' => [
                'label' => 'Site ID',
                'format' => 'digits',
                'placeholder' => '1234567',
                'help' => 'Numeric Hotjar site ID from Sites & installations.',
            ],
            'fields' => [
                'api_key' => ['label' => 'API key', 'required' => true, 'help' => 'Hotjar → Site settings → API keys. API access is a Hotjar Business feature.'],
            ],
        ],
        'plausible' => [
            'name' => 'Plausible',
            'category' => 'analytics',
            'priority' => 'Low',
            'retrieves' => 'Privacy-focused website visitors, page views, bounce rate and visit duration',
            'docs' => 'https://plausible.io/docs/stats-api',
            'identifier' => [
                'label' => 'Site ID',
                'format' => 'domain',
                'placeholder' => 'example.com',
                'help' => 'Site ID exactly as Plausible lists it, usually the bare domain such as example.com.',
            ],
            'fields' => [
                'api_key' => ['label' => 'Stats API key', 'required' => true, 'help' => 'Plausible → Site settings → API keys. The Stats API is read-only and available on the Business plan.'],
            ],
        ],
        'mixpanel' => [
            'name' => 'Mixpanel',
            'category' => 'analytics',
            'priority' => 'High',
            'retrieves' => 'Product engagement, funnels, retention, cohorts and user journeys',
            'docs' => 'https://docs.mixpanel.com/reference/query-top-events',
            'identifier' => [
                'label' => 'Project ID',
                'format' => 'digits',
                'placeholder' => '1234567',
                'help' => 'Numeric Mixpanel project ID from Project settings.',
            ],
            'fields' => [
                'service_account' => ['label' => 'Service account username', 'required' => true, 'help' => 'Mixpanel → Organization settings → Service accounts.'],
                'service_account_secret' => ['label' => 'Service account secret', 'required' => true],
                'region' => ['label' => 'Data region (optional)', 'required' => false, 'help' => 'us (default), eu or in. Selects the Mixpanel query host for the project.'],
            ],
        ],
        'amplitude' => [
            'name' => 'Amplitude',
            'category' => 'analytics',
            'priority' => 'Medium',
            'retrieves' => 'Product adoption, event volumes, funnels, retention and behavioural cohorts',
            'docs' => 'https://amplitude.com/docs/apis/analytics/dashboard-rest',
            'identifier' => [
                'label' => 'Project ID',
                'format' => 'digits',
                'placeholder' => '123456',
                'help' => 'Numeric Amplitude project ID from Settings → Projects.',
            ],
            'fields' => [
                'api_key' => ['label' => 'API key', 'required' => true, 'help' => 'Amplitude → Settings → Projects → API keys. Sent as the HTTP Basic username.'],
                'secret_key' => ['label' => 'Secret key', 'required' => true, 'help' => 'Secret key for the same Amplitude project.'],
                'region' => ['label' => 'Data region (optional)', 'required' => false, 'help' => 'us (default) or eu. EU projects are read from analytics.eu.amplitude.com.'],
            ],
        ],
        'posthog' => [
            'name' => 'PostHog',
            'category' => 'analytics',
            'priority' => 'High',
            'retrieves' => 'Product analytics, events, funnels, session recordings and feature adoption',
            'docs' => 'https://posthog.com/docs/api/queries',
            'identifier' => [
                'label' => 'Project ID',
                'format' => 'account',
                'placeholder' => '12345',
                'help' => 'Numeric project ID from PostHog → Project settings.',
            ],
            'fields' => [
                'personal_api_key' => ['label' => 'Personal API key', 'required' => true, 'help' => 'PostHog → Settings → Personal API keys, scoped to read this project.'],
                'region' => ['label' => 'Data region (optional)', 'required' => false, 'help' => 'us (default) or eu. Selects the PostHog host for the project.'],
            ],
        ],
        'cloudflare' => [
            'name' => 'Cloudflare',
            'category' => 'analytics',
            'priority' => 'High',
            'retrieves' => 'Website requests, page views, bandwidth and security threats reported for the zone',
            'docs' => 'https://developers.cloudflare.com/analytics/graphql-api/',
            'identifier' => [
                'label' => 'Zone ID',
                'format' => 'zone_id',
                'placeholder' => '023e105f4ecef8ad9ca31a8372d0c353',
                'help' => '32-character zone ID shown on the site overview in the Cloudflare dashboard.',
            ],
            'fields' => [
                'api_token' => ['label' => 'API token', 'required' => true, 'help' => 'Cloudflare → My Profile → API Tokens, with Zone → Analytics → Read on this zone.'],
            ],
        ],
        'facebook_page_insights' => [
            'name' => 'Facebook Page Insights',
            'category' => 'social_analytics',
            'priority' => 'Very high',
            'retrieves' => 'Page reach, engagement, followers and post performance',
            'docs' => 'https://developers.facebook.com/docs/graph-api/reference/page/insights/',
            'identifier' => [
                'label' => 'Page ID',
                'format' => 'digits',
                'placeholder' => '123456789012345',
                'help' => 'Numeric Page ID from the Page About section or Meta Business Suite.',
            ],
            'fields' => [
                'page_access_token' => ['label' => 'Page access token', 'required' => true, 'help' => 'Page access token whose user can perform the ANALYZE task on this Page, with read_insights and pages_read_engagement permissions.'],
            ],
        ],
        'instagram_insights' => [
            'name' => 'Instagram Insights',
            'category' => 'social_analytics',
            'priority' => 'Very high',
            'retrieves' => 'Reach, engagement, followers, reels and content performance',
            'docs' => 'https://developers.facebook.com/docs/instagram-platform/insights/',
            'identifier' => [
                'label' => 'Instagram account ID',
                'format' => 'digits',
                'placeholder' => '17841400000000000',
                'help' => 'Numeric Instagram professional account ID, not the @handle. The account must be linked to a Facebook Page and to the Meta app that issued the token.',
            ],
            'fields' => [
                'access_token' => ['label' => 'Instagram Graph access token', 'required' => true, 'help' => 'Token with instagram_basic and instagram_manage_insights for this professional account. Insights need a business or creator account.'],
            ],
        ],
        'linkedin_company_page' => [
            'name' => 'LinkedIn Company Page',
            'category' => 'social_analytics',
            'priority' => 'High',
            'retrieves' => 'Company page followers, impressions and engagement',
            'docs' => 'https://learn.microsoft.com/en-us/linkedin/marketing/community-management/community-management-overview',
            'identifier' => [
                'label' => 'Organization ID',
                'format' => 'digits',
                'placeholder' => '12345678',
                'help' => 'Numeric company page ID from the admin URL or the organization URN.',
            ],
            'fields' => [
                'access_token' => ['label' => 'Access token', 'required' => true, 'help' => 'Token approved for the Community Management API with organization social and admin read access, issued to an admin of this Page.'],
            ],
        ],
        'youtube_analytics' => [
            'name' => 'YouTube Analytics',
            'category' => 'social_analytics',
            'priority' => 'High',
            'retrieves' => 'Video views, watch time, subscribers and audience engagement',
            'docs' => 'https://developers.google.com/youtube/analytics',
            'identifier' => [
                'label' => 'Channel ID',
                'format' => 'youtube_channel',
                'placeholder' => 'UCxxxxxxxxxxxxxxxxxxxxxx',
                'help' => 'Channel ID starting with UC, from YouTube Studio → Settings → Channel → Advanced settings. Handles and custom URLs are not accepted.',
            ],
            'fields' => [
                'client_id' => ['label' => 'OAuth client ID', 'required' => true, 'help' => 'Google Cloud OAuth client used to mint a short-lived read-only analytics token.'],
                'client_secret' => ['label' => 'OAuth client secret', 'required' => true, 'help' => 'Secret for the same OAuth client. Stored encrypted and never displayed again.'],
                'refresh_token' => ['label' => 'Refresh token', 'required' => true, 'help' => 'Refresh token for the channel owner with the yt-analytics.readonly scope.'],
            ],
        ],
        'tiktok_display' => [
            'name' => 'TikTok Display API',
            'category' => 'social_analytics',
            'priority' => 'Medium',
            'retrieves' => 'Authorised account and video performance, subject to API access',
            'docs' => 'https://developers.tiktok.com/doc/tiktok-api-v2-get-user-info',
            'identifier' => [
                'label' => 'Open ID',
                'format' => 'open_id',
                'placeholder' => '723f24d7-e717-40f8-a2b6-cb8464cd23b4',
                'help' => 'The open_id returned by the TikTok authorisation flow. A token belongs to one open ID, so the check confirms they match.',
            ],
            'fields' => [
                'access_token' => ['label' => 'Access token', 'required' => true, 'help' => 'User access token from TikTok for Developers with user.info.basic and user.info.stats. Tokens expire after 24 hours, so replace them here when they lapse.'],
            ],
        ],
        'x_analytics' => [
            'name' => 'X (Twitter) Analytics',
            'category' => 'social_analytics',
            'priority' => 'Medium',
            'retrieves' => 'Post impressions, engagement and account metrics, subject to access tier',
            'docs' => 'https://docs.x.com/x-api/fundamentals/metrics',
            'identifier' => [
                'label' => 'X handle',
                'format' => 'handle',
                'placeholder' => 'gwosevo',
                'help' => 'Handle without the leading @. Handles are at most 15 characters even though this field accepts up to 30.',
            ],
            'fields' => [
                'bearer_token' => ['label' => 'Bearer token', 'required' => true, 'help' => 'App bearer token from the X developer portal for the project that owns the posts. Impression metrics need a paid access tier.'],
            ],
        ],
        'pinterest_analytics' => [
            'name' => 'Pinterest Analytics',
            'category' => 'social_analytics',
            'priority' => 'Low',
            'retrieves' => 'Pins, impressions, engagement and outbound clicks',
            'docs' => 'https://developers.pinterest.com/docs/api/v5/',
            'identifier' => [
                'label' => 'Pinterest username',
                'format' => 'handle',
                'placeholder' => 'gwosevo',
                'help' => 'Username shown on the Pinterest profile. It is compared with the account that owns the token.',
            ],
            'fields' => [
                'access_token' => ['label' => 'Access token', 'required' => true, 'help' => 'Pinterest API v5 token with user_accounts:read and the analytics scope. Account analytics stay subject to Pinterest approving the app.'],
            ],
        ],
        'whatsapp_business_analytics' => [
            'name' => 'WhatsApp Business Insights',
            'category' => 'social_analytics',
            'priority' => 'High',
            'retrieves' => 'Message delivery, read rates, failures and supported messaging insights',
            'docs' => 'https://developers.facebook.com/docs/whatsapp/business-management-api/analytics',
            'identifier' => [
                'label' => 'WhatsApp Business Account ID',
                'format' => 'digits',
                'placeholder' => '109259195336416',
                'help' => 'Numeric WhatsApp Business Account (WABA) ID, not the phone number ID used by the Lead Capture connector.',
            ],
            'fields' => [
                'access_token' => ['label' => 'Access token', 'required' => true, 'help' => 'System user token with whatsapp_business_management on this WABA. Messaging analytics cover Cloud API numbers only.'],
            ],
        ],
        'telegram_bot' => [
            'name' => 'Telegram Bot API',
            'category' => 'social_analytics',
            'priority' => 'Medium',
            'retrieves' => 'Bot interaction metrics collected by your application',
            'docs' => 'https://core.telegram.org/bots/api#getme',
            'identifier' => [
                'label' => 'Bot ID',
                'format' => 'digits',
                'placeholder' => '123456789',
                'help' => 'Numeric bot ID from the part of the bot token before the colon. The connector confirms that the token belongs to this bot.',
            ],
            'fields' => [
                'bot_token' => ['label' => 'Bot token', 'required' => true, 'help' => 'Token from @BotFather. Telegram places it in the request path, so use a dedicated bot rather than one shared with other systems.'],
            ],
        ],
        'bunny_net' => [
            'name' => 'Bunny.net',
            'category' => 'social_analytics',
            'priority' => 'Very high',
            'retrieves' => 'Streaming statistics, bandwidth, traffic and CDN performance',
            'docs' => 'https://docs.bunny.net/',
            'identifier' => [
                'label' => 'Pull zone ID',
                'format' => 'digits',
                'placeholder' => '1234567',
                'help' => 'Numeric pull zone ID from Bunny → Pull zones → the zone → General. Stream libraries report through the pull zone that serves them.',
            ],
            'fields' => [
                'api_key' => ['label' => 'Account API key', 'required' => true, 'help' => 'Bunny → Account settings → API key. Sent in the AccessKey header and only used to read statistics.'],
            ],
        ],
    ];

    /** @return array<string, mixed>|null */
    public static function definition(string $provider): ?array
    {
        return self::PROVIDERS[$provider] ?? null;
    }

    /** @return list<string> */
    public static function providersFor(string $category): array
    {
        return array_keys(array_filter(
            self::PROVIDERS,
            fn (array $definition) => $definition['category'] === $category
        ));
    }

    /**
     * Short, secret-free failure text reused by the connector page and the insight dashboards so a
     * failed check is described the same way everywhere.
     */
    public static function failureSummary(string $provider, ConnectionException|ProviderRequestException $exception): string
    {
        $summary = $exception instanceof ProviderRequestException
            ? $provider.' '.$exception->operation.' failed'.($exception->httpStatus ? ' (HTTP '.$exception->httpStatus.')' : '').'.'
            : $provider.' could not be reached.';

        return Str::limit($summary, 250);
    }

    /**
     * Validate the account identifier without contacting the provider.
     *
     * The identifier is only ever placed in an encoded query string or a signed request to the fixed
     * provider host, so these formats catch operator mistakes rather than escape untrusted input.
     */
    public static function identifierMatches(string $format, string $value): bool
    {
        return match ($format) {
            'url' => preg_match('#^https?://#i', $value) === 1 && filter_var($value, FILTER_VALIDATE_URL) !== false,
            'domain' => preg_match('/^(?=.{4,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i', $value) === 1,
            'digits' => preg_match('/^\d{5,20}$/', $value) === 1,
            'meta_account' => preg_match('/^(?:act_)?\d{5,20}$/i', $value) === 1,
            'zone_id' => preg_match('/^[a-f0-9]{32}$/i', $value) === 1,
            'youtube_channel' => preg_match('/^UC[A-Za-z0-9_-]{22}$/', $value) === 1,
            'open_id' => preg_match('#^[A-Za-z0-9_.+/=-]{8,128}$#', $value) === 1,
            'handle' => preg_match('/^@?[A-Za-z0-9_]{1,30}$/', $value) === 1,
            default => preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $value) === 1,
        };
    }

    public static function normalizeIdentifier(string $format, string $value): string
    {
        $value = trim($value);

        return match ($format) {
            'domain' => strtolower(rtrim($value, '.')),
            // Handles are stored without the @ prefix that providers and users usually type.
            'handle' => strtolower(ltrim($value, '@')),
            default => $value,
        };
    }
}
