<?php

namespace App\Domain\Integrations;

use App\Models\MarketingPlatformConnection;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Read-only access checks for the marketing platform connectors.
 *
 * Each check confirms the stored credentials against the provider's documented read endpoint and
 * returns a small snapshot of figures. Nothing is written to a provider, no provider response body
 * is persisted (it could echo a credential), and the summary only ever contains account level
 * totals that the connector page already displays to users holding the category permission.
 */
class MarketingPlatformReporter
{
    private const TIMEOUT = 25;

    /** @return array{summary: string, figures: array<string, string|int|float>} */
    public function check(MarketingPlatformConnection $connection): array
    {
        $definition = MarketingPlatformCatalog::definition((string) $connection->provider);
        if ($definition === null) {
            throw new ProviderRequestException('Marketing platform', 'access check');
        }

        $credentials = is_array($connection->credentials) ? $connection->credentials : [];
        $identifier = (string) $connection->account_identifier;

        return match ($connection->provider) {
            'bing_webmaster' => $this->bingWebmaster($credentials, $identifier),
            'semrush' => $this->semrush($credentials, $identifier),
            'ahrefs' => $this->ahrefs($credentials, $identifier),
            'moz' => $this->moz($credentials, $identifier),
            'google_pagespeed' => $this->pagespeed($credentials, $identifier),
            'crux' => $this->crux($credentials, $identifier),
            'google_ads' => $this->googleAds($credentials, $identifier),
            'meta_ads' => $this->metaAds($credentials, $identifier),
            'linkedin_ads' => $this->linkedinAds($credentials, $identifier),
            'tiktok_ads' => $this->tiktokAds($credentials, $identifier),
            'microsoft_ads' => $this->microsoftAds($credentials, $identifier),
            'x_ads' => $this->xAds($credentials, $identifier),
            'snapchat_ads' => $this->snapchatAds($credentials, $identifier),
            'microsoft_clarity' => $this->clarity($credentials),
            'matomo' => $this->matomo($credentials, $identifier),
            'hotjar' => $this->hotjar($credentials, $identifier),
            'plausible' => $this->plausible($credentials, $identifier),
            'mixpanel' => $this->mixpanel($credentials, $identifier),
            'amplitude' => $this->amplitude($credentials, $identifier),
            'posthog' => $this->posthog($credentials, $identifier),
            'cloudflare' => $this->cloudflare($credentials, $identifier),
            'facebook_page_insights' => $this->facebookPageInsights($credentials, $identifier),
            'instagram_insights' => $this->instagramInsights($credentials, $identifier),
            'linkedin_company_page' => $this->linkedinCompanyPage($credentials, $identifier),
            'youtube_analytics' => $this->youtubeAnalytics($credentials, $identifier),
            'tiktok_display' => $this->tiktokDisplay($credentials, $identifier),
            'x_analytics' => $this->xAnalytics($credentials, $identifier),
            'pinterest_analytics' => $this->pinterestAnalytics($credentials, $identifier),
            'whatsapp_business_analytics' => $this->whatsappBusinessAnalytics($credentials, $identifier),
            'telegram_bot' => $this->telegramBot($credentials, $identifier),
            'bunny_net' => $this->bunnyNet($credentials, $identifier),
            default => throw new ProviderRequestException('Marketing platform', 'access check'),
        };
    }

    private function client(): PendingRequest
    {
        return Http::acceptJson()
            ->connectTimeout(5)
            ->timeout(self::TIMEOUT)
            ->withOptions(['allow_redirects' => false]);
    }

    /** @param array<string, mixed> $credentials */
    private function credential(array $credentials, string $field, string $provider): string
    {
        $value = $credentials[$field] ?? null;
        if (! is_string($value) || trim($value) === '') {
            throw new ProviderRequestException($provider, 'credential check');
        }

        return trim($value);
    }

    private function unwrap(Response $response, string $provider, string $operation): void
    {
        if (! $response->successful()) {
            throw new ProviderRequestException($provider, $operation, $response->status());
        }
    }

    /** @param array<string, string|int|float|null> $figures */
    private function result(string $summary, array $figures = []): array
    {
        return [
            'summary' => $summary,
            'figures' => array_filter($figures, fn ($value) => $value !== null && $value !== ''),
        ];
    }

    /** @param array<string, mixed> $credentials */
    private function bingWebmaster(array $credentials, string $site): array
    {
        $provider = 'Bing Webmaster Tools';
        $apiKey = $this->credential($credentials, 'api_key', $provider);

        $sitesResponse = $this->client()->get('https://ssl.bing.com/webmaster/api.svc/json/GetUserSites', ['apikey' => $apiKey]);
        $this->unwrap($sitesResponse, $provider, 'site listing read');

        $sites = collect($sitesResponse->json('d') ?? [])
            ->filter(fn ($row) => is_array($row) && is_string($row['Url'] ?? null))
            ->map(fn (array $row) => rtrim((string) $row['Url'], '/'));

        $match = $sites->first(fn (string $url) => $url === rtrim($site, '/'));
        if ($match === null) {
            throw new ProviderRequestException($provider, 'site access verification');
        }

        $figures = ['Verified sites on this key' => $sites->count()];

        $traffic = $this->client()->get('https://ssl.bing.com/webmaster/api.svc/json/GetRankAndTrafficStats', ['apikey' => $apiKey, 'siteUrl' => $match]);
        if ($traffic->successful()) {
            $days = collect($traffic->json('d') ?? [])->filter(fn ($row) => is_array($row))->take(-7);
            if ($days->isNotEmpty()) {
                $figures['Clicks · last 7 reported days'] = number_format((int) $days->sum(fn (array $row) => (int) ($row['Clicks'] ?? 0)));
                $figures['Impressions · last 7 reported days'] = number_format((int) $days->sum(fn (array $row) => (int) ($row['Impressions'] ?? 0)));
            }
        }

        return $this->result('Bing accepted the API key and lists this site for the account.', $figures);
    }

    /** @param array<string, mixed> $credentials */
    private function semrush(array $credentials, string $domain): array
    {
        $provider = 'Semrush';
        $response = $this->client()->get('https://api.semrush.com/', [
            'type' => 'domain_ranks',
            'key' => $this->credential($credentials, 'api_key', $provider),
            'domain' => $domain,
            'export_columns' => 'Dn,Or,Ot,Oc',
        ]);
        $this->unwrap($response, $provider, 'domain report read');

        $lines = preg_split('/\r\n|\n|\r/', trim($response->body())) ?: [];
        if (str_starts_with((string) ($lines[0] ?? ''), 'ERROR')) {
            $code = preg_match('/^ERROR\s+(\d+)/', (string) $lines[0], $matches) === 1 ? $matches[1] : null;
            throw new ProviderRequestException($provider, 'domain report read'.($code ? ' (provider code '.$code.')' : ''));
        }

        $headers = explode(';', (string) ($lines[0] ?? ''));
        $values = array_slice(explode(';', (string) ($lines[1] ?? '')), 0, count($headers));
        $row = count($headers) > 1 ? array_combine($headers, array_pad($values, count($headers), '')) : [];
        if (! is_array($row) || $row === []) {
            throw new ProviderRequestException($provider, 'domain report read');
        }

        return $this->result('Semrush returned the domain report for this domain.', [
            'Domain rank' => $this->numeric($row['Rank'] ?? null),
            'Organic keywords' => $this->numeric($row['Organic Keywords'] ?? null),
            'Organic traffic (monthly estimate)' => $this->numeric($row['Organic Traffic'] ?? null),
            'Organic cost (monthly estimate)' => $this->numeric($row['Organic Cost'] ?? null),
        ]);
    }

    /** @param array<string, mixed> $credentials */
    private function ahrefs(array $credentials, string $target): array
    {
        $provider = 'Ahrefs';
        $response = $this->client()
            ->withToken($this->credential($credentials, 'api_token', $provider))
            ->get('https://api.ahrefs.com/v3/site-explorer/overview', [
                'target' => $target,
                'date' => now()->subDays(2)->toDateString(),
                'protocol' => 'both',
                'mode' => 'domain',
            ]);
        $this->unwrap($response, $provider, 'site overview read');

        $metrics = $response->json('metrics');
        if (! is_array($metrics)) {
            throw new ProviderRequestException($provider, 'site overview read');
        }

        return $this->result('Ahrefs returned the Site Explorer overview for this target.', [
            'Organic traffic estimate' => $this->numeric($metrics['org_traffic'] ?? null),
            'Organic keywords' => $this->numeric($metrics['org_keywords'] ?? null),
            'Backlinks' => $this->numeric($metrics['backlinks'] ?? null),
            'Referring domains' => $this->numeric($metrics['refdomains'] ?? null),
        ]);
    }

    /** @param array<string, mixed> $credentials */
    private function moz(array $credentials, string $domain): array
    {
        $provider = 'Moz Pro';
        $response = $this->client()
            ->withBasicAuth(
                $this->credential($credentials, 'access_id', $provider),
                $this->credential($credentials, 'secret_key', $provider)
            )
            ->asJson()
            ->post('https://lsapi.seomoz.com/v2/url_metrics', ['targets' => [$domain]]);
        $this->unwrap($response, $provider, 'URL metrics read');

        $row = $response->json('results.0');
        if (! is_array($row)) {
            throw new ProviderRequestException($provider, 'URL metrics read');
        }

        return $this->result('Moz returned URL metrics for this domain.', [
            'Domain authority' => $this->numeric($row['domain_authority'] ?? null),
            'Page authority' => $this->numeric($row['page_authority'] ?? null),
            'Linking root domains' => $this->numeric($row['root_domains_to_root_domain'] ?? $row['root_domains_to_page'] ?? null),
        ]);
    }

    /** @param array<string, mixed> $credentials */
    private function pagespeed(array $credentials, string $url): array
    {
        $provider = 'Google PageSpeed Insights';
        $response = $this->client()->get('https://www.googleapis.com/pagespeedonline/v5/runPagespeed', [
            'url' => $url,
            'strategy' => 'mobile',
            'category' => 'performance',
            'key' => $this->credential($credentials, 'api_key', $provider),
        ]);
        $this->unwrap($response, $provider, 'Lighthouse run');

        $score = $response->json('lighthouseResult.categories.performance.score');
        if (! is_numeric($score)) {
            $this->rejectGoogleError($response, $provider, 'Lighthouse run');
            throw new ProviderRequestException($provider, 'Lighthouse run');
        }

        return $this->result('Google ran a mobile Lighthouse audit for this page.', [
            'Mobile performance score' => (int) round(((float) $score) * 100),
            'Largest Contentful Paint' => $response->json('lighthouseResult.audits.largest-contentful-paint.displayValue'),
            'Cumulative Layout Shift' => $response->json('lighthouseResult.audits.cumulative-layout-shift.displayValue'),
            'Total Blocking Time' => $response->json('lighthouseResult.audits.total-blocking-time.displayValue'),
        ]);
    }

    /** @param array<string, mixed> $credentials */
    private function crux(array $credentials, string $url): array
    {
        $provider = 'Chrome UX Report';
        $apiKey = $this->credential($credentials, 'api_key', $provider);
        $response = $this->client()
            ->asJson()
            ->post('https://chromeuxreport.googleapis.com/v1/records:queryRecord?key='.rawurlencode($apiKey), ['url' => $url]);

        if ($response->status() === 404) {
            return $this->result('The API key was accepted, but Chrome UX Report has no field data for this URL yet. Try a higher-traffic page or the site origin.');
        }
        $this->unwrap($response, $provider, 'record query');

        $lcp = $response->json('record.metrics.largest_contentful_paint.percentiles.p75');
        $cls = $response->json('record.metrics.cumulative_layout_shift.percentiles.p75');
        $inp = $response->json('record.metrics.interaction_to_next_paint.percentiles.p75');

        return $this->result('Chrome UX Report returned real-user Core Web Vitals for this URL.', [
            'LCP p75' => is_numeric($lcp) ? round(((float) $lcp) / 1000, 2).' s' : null,
            'CLS p75' => is_numeric($cls) ? round((float) $cls, 3) : null,
            'INP p75' => is_numeric($inp) ? (int) round((float) $inp).' ms' : null,
        ]);
    }

    private function rejectGoogleError(Response $response, string $provider, string $operation): void
    {
        $status = $response->json('error.code');
        if (is_numeric($status)) {
            throw new ProviderRequestException($provider, $operation, (int) $status);
        }
    }

    private function numeric(mixed $value): ?string
    {
        if (! is_numeric($value)) {
            return null;
        }

        return (string) round((float) $value, 2);
    }

    /** @param array<string, mixed> $credentials */
    private function googleAds(array $credentials, string $customerId): array
    {
        $provider = 'Google Ads';
        $accessToken = $this->googleAccessToken(
            $this->credential($credentials, 'client_id', $provider),
            $this->credential($credentials, 'client_secret', $provider),
            $this->credential($credentials, 'refresh_token', $provider),
            $provider
        );

        $headers = ['developer-token' => $this->credential($credentials, 'developer_token', $provider)];
        $loginCustomerId = preg_replace('/\D/', '', (string) ($credentials['login_customer_id'] ?? ''));
        if (is_string($loginCustomerId) && $loginCustomerId !== '') {
            $headers['login-customer-id'] = $loginCustomerId;
        }

        $accounts = $this->client()->withToken($accessToken)->withHeaders($headers)
            ->get('https://googleads.googleapis.com/v18/customers:listAccessibleCustomers');
        $this->unwrap($accounts, $provider, 'accessible customer read');

        $accessible = collect($accounts->json('resourceNames') ?? [])
            ->map(fn ($name) => str_replace('customers/', '', (string) $name));
        if (! $accessible->contains($customerId)) {
            throw new ProviderRequestException($provider, 'customer access verification');
        }

        $query = 'SELECT customer.id, metrics.clicks, metrics.impressions, metrics.cost_micros, metrics.conversions FROM customer WHERE segments.date DURING LAST_7_DAYS';
        $performance = $this->client()->withToken($accessToken)->withHeaders($headers)->asJson()
            ->post('https://googleads.googleapis.com/v18/customers/'.$customerId.'/googleAds:searchStream', ['query' => $query]);
        $this->unwrap($performance, $provider, 'account performance read');

        $rows = collect(is_array($performance->json()) ? $performance->json() : [])
            ->flatMap(fn ($chunk) => is_array($chunk) && is_array($chunk['results'] ?? null) ? $chunk['results'] : []);

        return $this->result('Google Ads accepted the developer token and refresh token for this customer.', [
            'Clicks · last 7 days' => number_format((int) $rows->sum(fn ($row) => (int) ($row['metrics']['clicks'] ?? 0))),
            'Impressions · last 7 days' => number_format((int) $rows->sum(fn ($row) => (int) ($row['metrics']['impressions'] ?? 0))),
            'Cost · last 7 days (account currency)' => number_format($rows->sum(fn ($row) => (float) ($row['metrics']['costMicros'] ?? $row['metrics']['cost_micros'] ?? 0)) / 1000000, 2),
            'Conversions · last 7 days' => number_format($rows->sum(fn ($row) => (float) ($row['metrics']['conversions'] ?? 0)), 1),
        ]);
    }

    private function googleAccessToken(string $clientId, string $clientSecret, string $refreshToken, string $provider): string
    {
        $response = Http::asForm()->connectTimeout(5)->timeout(self::TIMEOUT)->withOptions(['allow_redirects' => false])
            ->post('https://oauth2.googleapis.com/token', [
                'client_id' => $clientId,
                'client_secret' => $clientSecret,
                'refresh_token' => $refreshToken,
                'grant_type' => 'refresh_token',
            ]);
        $this->unwrap($response, $provider, 'OAuth token refresh');

        $token = $response->json('access_token');
        if (! is_string($token) || $token === '') {
            throw new ProviderRequestException($provider, 'OAuth token refresh');
        }

        return $token;
    }

    /** @param array<string, mixed> $credentials */
    private function metaAds(array $credentials, string $accountId): array
    {
        $provider = 'Meta Ads';
        $token = $this->credential($credentials, 'access_token', $provider);
        $version = (string) ($credentials['api_version'] ?? '');
        $version = preg_match('/^v?\d{1,2}\.\d$/', $version) === 1 ? 'v'.ltrim($version, 'vV') : 'v21.0';

        $params = ['fields' => 'name,account_status,currency', 'access_token' => $token];
        $appSecret = (string) ($credentials['app_secret'] ?? '');
        if ($appSecret !== '') {
            $params['appsecret_proof'] = hash_hmac('sha256', $token, $appSecret);
        }

        $base = 'https://graph.facebook.com/'.$version.'/'.$accountId;
        $account = $this->client()->get($base, $params);
        $this->unwrap($account, $provider, 'ad account read');

        $figures = [
            'Ad account' => $account->json('name'),
            'Account status' => $account->json('account_status'),
            'Currency' => $account->json('currency'),
        ];

        $insights = $this->client()->get($base.'/insights', array_merge($params, [
            'fields' => 'spend,impressions,clicks,actions',
            'date_preset' => 'last_7d',
            'level' => 'account',
        ]));
        if ($insights->successful()) {
            $row = $insights->json('data.0');
            if (is_array($row)) {
                $leads = collect($row['actions'] ?? [])
                    ->filter(fn ($action) => is_array($action) && in_array($action['action_type'] ?? '', ['lead', 'onsite_conversion.lead_grouped', 'offsite_conversion.fb_pixel_lead'], true))
                    ->sum(fn (array $action) => (int) ($action['value'] ?? 0));
                $figures['Spend · last 7 days'] = $this->numeric($row['spend'] ?? null);
                $figures['Impressions · last 7 days'] = $this->numeric($row['impressions'] ?? null);
                $figures['Clicks · last 7 days'] = $this->numeric($row['clicks'] ?? null);
                $figures['Leads · last 7 days'] = $leads > 0 ? $leads : null;
            }
        }

        return $this->result('Meta accepted the access token for this ad account.', $figures);
    }

    /** @param array<string, mixed> $credentials */
    private function linkedinAds(array $credentials, string $accountId): array
    {
        $provider = 'LinkedIn Ads';
        $version = (string) ($credentials['api_version'] ?? '');
        $version = preg_match('/^\d{6}$/', $version) === 1 ? $version : '202411';

        $response = $this->client()
            ->withToken($this->credential($credentials, 'access_token', $provider))
            ->withHeaders(['LinkedIn-Version' => $version, 'X-Restli-Protocol-Version' => '2.0.0'])
            ->get('https://api.linkedin.com/rest/adAccounts/'.$accountId);
        $this->unwrap($response, $provider, 'ad account read');

        return $this->result('LinkedIn accepted the access token for this ad account.', [
            'Ad account' => $response->json('name'),
            'Status' => $response->json('status'),
            'Currency' => $response->json('currency'),
        ]);
    }

    /** @param array<string, mixed> $credentials */
    private function tiktokAds(array $credentials, string $advertiserId): array
    {
        $provider = 'TikTok Ads';
        $response = $this->client()
            ->withHeaders(['Access-Token' => $this->credential($credentials, 'access_token', $provider)])
            ->get('https://business-api.tiktok.com/open_api/v1.3/advertiser/info/', [
                'advertiser_ids' => json_encode([$advertiserId]),
            ]);
        $this->unwrap($response, $provider, 'advertiser read');

        if ((int) $response->json('code') !== 0) {
            throw new ProviderRequestException($provider, 'advertiser read');
        }

        $row = $response->json('data.0');
        if (! is_array($row)) {
            throw new ProviderRequestException($provider, 'advertiser access verification');
        }

        return $this->result('TikTok for Business returned the advertiser for this token.', [
            'Advertiser' => $row['advertiser_name'] ?? null,
            'Currency' => $row['currency'] ?? null,
            'Status' => $row['status'] ?? null,
        ]);
    }

    /** @param array<string, mixed> $credentials */
    private function microsoftAds(array $credentials, string $accountId): array
    {
        $provider = 'Microsoft Advertising';
        $response = Http::asForm()->acceptJson()->connectTimeout(5)->timeout(self::TIMEOUT)
            ->withOptions(['allow_redirects' => false])
            ->post('https://login.microsoftonline.com/common/oauth2/v2.0/token', [
                'client_id' => $this->credential($credentials, 'client_id', $provider),
                'client_secret' => $this->credential($credentials, 'client_secret', $provider),
                'refresh_token' => $this->credential($credentials, 'refresh_token', $provider),
                'grant_type' => 'refresh_token',
                'scope' => 'https://ads.microsoft.com/msads.manage offline_access',
            ]);
        $this->unwrap($response, $provider, 'OAuth token refresh');

        if (! is_string($response->json('access_token')) || $response->json('access_token') === '') {
            throw new ProviderRequestException($provider, 'OAuth token refresh');
        }

        return $this->result('Microsoft accepted the OAuth application and refresh token. Account permissions and the developer token are exercised only when reports are requested from the Microsoft Advertising API.', [
            'Account ID' => $accountId,
        ]);
    }

    /** @param array<string, mixed> $credentials */
    private function xAds(array $credentials, string $accountId): array
    {
        $provider = 'X Ads';
        $url = 'https://ads-api.x.com/12/accounts';
        $query = ['count' => '1000'];

        $authorization = $this->oauth1Header('GET', $url, $query, [
            'consumer_key' => $this->credential($credentials, 'consumer_key', $provider),
            'consumer_secret' => $this->credential($credentials, 'consumer_secret', $provider),
            'access_token' => $this->credential($credentials, 'access_token', $provider),
            'access_token_secret' => $this->credential($credentials, 'access_token_secret', $provider),
        ]);

        $response = $this->client()->withHeaders(['Authorization' => $authorization])->get($url, $query);
        $this->unwrap($response, $provider, 'ad account listing');

        $accounts = collect($response->json('data') ?? [])->filter(fn ($row) => is_array($row));
        $match = $accounts->first(fn (array $row) => (string) ($row['id'] ?? '') === $accountId);
        if ($match === null) {
            throw new ProviderRequestException($provider, 'account access verification');
        }

        return $this->result('X accepted the signed request and lists this ad account.', [
            'Ad account' => $match['name'] ?? null,
            'Ad accounts on this user' => $accounts->count(),
        ]);
    }

    /**
     * Build an OAuth 1.0a HMAC-SHA1 Authorization header for the X Ads API.
     *
     * @param  array<string, string>  $query
     * @param  array<string, string>  $credentials
     */
    private function oauth1Header(string $method, string $url, array $query, array $credentials): string
    {
        $oauth = [
            'oauth_consumer_key' => $credentials['consumer_key'],
            'oauth_nonce' => bin2hex(random_bytes(16)),
            'oauth_signature_method' => 'HMAC-SHA1',
            'oauth_timestamp' => (string) now()->getTimestamp(),
            'oauth_token' => $credentials['access_token'],
            'oauth_version' => '1.0',
        ];

        $parameters = array_merge($query, $oauth);
        ksort($parameters);
        $pairs = [];
        foreach ($parameters as $key => $value) {
            $pairs[] = rawurlencode((string) $key).'='.rawurlencode((string) $value);
        }

        $baseString = strtoupper($method).'&'.rawurlencode($url).'&'.rawurlencode(implode('&', $pairs));
        $signingKey = rawurlencode($credentials['consumer_secret']).'&'.rawurlencode($credentials['access_token_secret']);
        $oauth['oauth_signature'] = base64_encode(hash_hmac('sha1', $baseString, $signingKey, true));

        $header = [];
        foreach ($oauth as $key => $value) {
            $header[] = rawurlencode($key).'="'.rawurlencode((string) $value).'"';
        }

        return 'OAuth '.implode(', ', $header);
    }

    /** @param array<string, mixed> $credentials */
    private function snapchatAds(array $credentials, string $accountId): array
    {
        $provider = 'Snapchat Ads';
        $response = $this->client()
            ->withToken($this->credential($credentials, 'access_token', $provider))
            ->get('https://adsapi.snapchat.com/v1/adaccounts/'.rawurlencode($accountId));
        $this->unwrap($response, $provider, 'ad account read');

        $account = $response->json('adaccounts.0.adaccount');
        if (! is_array($account)) {
            throw new ProviderRequestException($provider, 'ad account access verification');
        }

        return $this->result('Snapchat accepted the access token for this ad account.', [
            'Ad account' => $account['name'] ?? null,
            'Status' => $account['status'] ?? null,
            'Currency' => $account['currency'] ?? null,
        ]);
    }

    /**
     * Clarity export tokens are scoped to a single project, so the project ID is recorded by the
     * connector but never sent: the token itself decides which project is read.
     *
     * @param  array<string, mixed>  $credentials
     */
    private function clarity(array $credentials): array
    {
        $provider = 'Microsoft Clarity';
        $response = $this->client()
            ->withToken($this->credential($credentials, 'api_token', $provider))
            ->get('https://www.clarity.ms/export-data/api/v1/project-live-insights', ['numOfDays' => 1]);
        $this->unwrap($response, $provider, 'live insights read');

        $payload = $response->json();
        if (! is_array($payload)) {
            throw new ProviderRequestException($provider, 'live insights read');
        }

        $traffic = collect($payload)
            ->first(fn ($row) => is_array($row) && ($row['metricName'] ?? null) === 'Traffic');
        $rows = is_array($traffic) && is_array($traffic['information'] ?? null) ? $traffic['information'] : [];

        $sessions = 0;
        $botSessions = 0;
        $users = 0;
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $sessions += (int) ($row['totalSessionCount'] ?? 0);
            $botSessions += (int) ($row['totalBotSessionCount'] ?? 0);
            $users += (int) ($row['distantUserCount'] ?? 0);
        }

        if ($rows === []) {
            return $this->result('Clarity accepted the export token, but returned no live insights for the last 24 hours. Clarity keeps only the previous three days of exported data.');
        }

        return $this->result('Clarity exported the last 24 hours of live insights for this project. Heatmaps and recordings stay in the Clarity UI.', [
            'Sessions · last 24 hours' => number_format($sessions),
            'Bot sessions · last 24 hours' => $botSessions > 0 ? number_format($botSessions) : null,
            'Distinct users · last 24 hours' => $users > 0 ? number_format($users) : null,
        ]);
    }

    /** @param array<string, mixed> $credentials */
    private function matomo(array $credentials, string $siteId): array
    {
        $provider = 'Matomo';
        $response = $this->client()->get($this->httpsBaseUrl($credentials, 'base_url', $provider).'/index.php', [
            'module' => 'API',
            'method' => 'VisitsSummary.get',
            'idSite' => $siteId,
            'period' => 'day',
            'date' => 'previous7',
            'format' => 'json',
            'token_auth' => $this->credential($credentials, 'token_auth', $provider),
        ]);
        $this->unwrap($response, $provider, 'visits summary read');

        $payload = $response->json();
        if (! is_array($payload) || ($payload['result'] ?? null) === 'error') {
            throw new ProviderRequestException($provider, 'visits summary read');
        }

        $days = collect($payload)->filter(fn ($row) => is_array($row) && $row !== []);
        $visits = (int) $days->sum(fn (array $row) => (int) ($row['nb_visits'] ?? 0));
        $actions = (int) $days->sum(fn (array $row) => (int) ($row['nb_actions'] ?? 0));
        $bounces = (int) $days->sum(fn (array $row) => (int) ($row['bounce_count'] ?? 0));

        if ($visits === 0) {
            return $this->result('Matomo accepted the token for this site, but the site recorded no visits in the last seven complete days.');
        }

        return $this->result('Matomo returned the visits summary for this site from the last seven complete days.', [
            'Visits · last 7 complete days' => number_format($visits),
            'Actions · last 7 complete days' => number_format($actions),
            'Average actions per visit' => round($actions / $visits, 2),
            'Bounce rate · last 7 complete days' => round($bounces / $visits * 100, 1).' %',
        ]);
    }

    /** @param array<string, mixed> $credentials */
    private function hotjar(array $credentials, string $siteId): array
    {
        $provider = 'Hotjar';
        $response = $this->client()
            ->withHeaders(['Authorization' => 'Hotjar '.$this->credential($credentials, 'api_key', $provider)])
            ->get('https://api.hotjar.io/v1/sites/'.rawurlencode($siteId).'/surveys');
        $this->unwrap($response, $provider, 'survey listing read');

        $payload = $response->json();
        $surveys = is_array($payload) && is_array($payload['surveys'] ?? null)
            ? $payload['surveys']
            : (is_array($payload) && array_is_list($payload) ? $payload : []);
        $count = count(array_filter($surveys, fn ($row) => is_array($row)));

        return $this->result('Hotjar accepted the API key for this site. Hotjar publishes only survey data over its API, so heatmaps and recordings stay in the Hotjar UI.', [
            'Surveys on this site' => $count,
        ]);
    }

    /** @param array<string, mixed> $credentials */
    private function plausible(array $credentials, string $siteId): array
    {
        $provider = 'Plausible';
        $response = $this->client()
            ->withToken($this->credential($credentials, 'api_key', $provider))
            ->asJson()
            ->post('https://plausible.io/api/v2/query', [
                'site_id' => $siteId,
                'metrics' => ['visitors', 'pageviews', 'bounce_rate', 'visit_duration'],
                'date_range' => [now()->subDays(7)->toDateString(), now()->subDay()->toDateString()],
            ]);
        $this->unwrap($response, $provider, 'stats query');

        $metrics = $response->json('results.0.metrics');
        if (! is_array($metrics)) {
            throw new ProviderRequestException($provider, 'stats response read');
        }

        $metric = fn (int $index) => $metrics[$index] ?? null;

        return $this->result('Plausible returned site stats for the last seven complete days.', [
            'Visitors · last 7 complete days' => is_numeric($metric(0)) ? number_format((int) $metric(0)) : null,
            'Page views · last 7 complete days' => is_numeric($metric(1)) ? number_format((int) $metric(1)) : null,
            'Bounce rate · last 7 complete days' => is_numeric($metric(2)) ? round((float) $metric(2), 1).' %' : null,
            'Average visit duration' => is_numeric($metric(3)) ? $this->duration((int) $metric(3)) : null,
        ]);
    }

    /** @param array<string, mixed> $credentials */
    private function mixpanel(array $credentials, string $projectId): array
    {
        $provider = 'Mixpanel';
        $region = strtolower(trim((string) ($credentials['region'] ?? '')));
        $domain = match ($region) {
            'eu', 'eu.mixpanel' => 'eu.mixpanel',
            'in', 'in.mixpanel' => 'in.mixpanel',
            default => 'mixpanel',
        };

        $response = $this->client()
            ->withBasicAuth(
                $this->credential($credentials, 'service_account', $provider),
                $this->credential($credentials, 'service_account_secret', $provider)
            )
            ->get('https://'.$domain.'.com/api/query/events/top', ['project_id' => $projectId, 'limit' => 100]);
        $this->unwrap($response, $provider, 'top events read');

        $events = collect($response->json('events') ?? [])->filter(fn ($row) => is_array($row));
        if ($events->isEmpty()) {
            return $this->result('Mixpanel accepted the service account for this project but has not recorded any events today yet.');
        }

        $top = $events->sortByDesc(fn (array $row) => (int) ($row['amount'] ?? 0))->first();

        return $this->result('Mixpanel returned the top events recorded so far today for this project.', [
            'Events with activity today' => $events->count(),
            'Top event today' => is_array($top) ? ($top['event'] ?? null) : null,
            'Top event count today' => is_array($top) ? number_format((int) ($top['amount'] ?? 0)) : null,
        ]);
    }

    /** @param array<string, mixed> $credentials */
    private function amplitude(array $credentials, string $projectId): array
    {
        $provider = 'Amplitude';
        $region = strtolower(trim((string) ($credentials['region'] ?? '')));
        $base = $region === 'eu' ? 'https://analytics.eu.amplitude.com' : 'https://amplitude.com';

        $response = $this->client()
            ->withBasicAuth(
                $this->credential($credentials, 'api_key', $provider),
                $this->credential($credentials, 'secret_key', $provider)
            )
            ->get($base.'/api/2/events/list');
        $this->unwrap($response, $provider, 'event list read');

        $events = collect($response->json('data') ?? [])
            ->filter(fn ($row) => is_array($row) && ($row['deleted'] ?? false) !== true);
        if ($events->isEmpty()) {
            return $this->result('Amplitude accepted the API key for this project but lists no visible events yet.');
        }

        $top = $events->sortByDesc(fn (array $row) => (int) ($row['totals'] ?? 0))->first();

        return $this->result('Amplitude returned the event taxonomy with weekly totals for this project.', [
            'Tracked events' => $events->count(),
            'Top event this week' => is_array($top) ? ($top['display'] ?? $top['value'] ?? null) : null,
            'Top event volume this week' => is_array($top) ? number_format((int) ($top['totals'] ?? 0)) : null,
        ]);
    }

    /** @param array<string, mixed> $credentials */
    private function posthog(array $credentials, string $projectId): array
    {
        $provider = 'PostHog';
        $region = strtolower(trim((string) ($credentials['region'] ?? '')));
        $host = $region === 'eu' ? 'https://eu.posthog.com' : 'https://us.posthog.com';
        $token = $this->credential($credentials, 'personal_api_key', $provider);

        $project = $this->client()->withToken($token)
            ->get($host.'/api/projects/'.rawurlencode($projectId).'/');
        $this->unwrap($project, $provider, 'project read');

        $figures = ['Project name' => is_string($project->json('name')) ? $project->json('name') : null];

        $events = $this->client()->withToken($token)->asJson()
            ->post($host.'/api/projects/'.rawurlencode($projectId).'/query/', [
                'query' => [
                    'kind' => 'HogQLQuery',
                    'query' => 'SELECT count() FROM events WHERE timestamp >= now() - INTERVAL 7 DAY',
                ],
            ]);
        $count = $events->json('results.0.0');
        if ($events->successful() && is_numeric($count)) {
            $figures['Events · last 7 days'] = number_format((int) $count);
        }

        return $this->result('PostHog accepted the personal API key and resolved this project.', $figures);
    }

    /** @param array<string, mixed> $credentials */
    private function cloudflare(array $credentials, string $zoneId): array
    {
        $provider = 'Cloudflare';
        $response = $this->client()
            ->withToken($this->credential($credentials, 'api_token', $provider))
            ->asJson()
            ->post('https://api.cloudflare.com/client/v4/graphql', [
                'query' => 'query ZoneTraffic($zoneTag: String!, $since: Date!, $until: Date!) {'
                    .' viewer { zones(filter: {zoneTag: $zoneTag}) {'
                    .' httpRequests1dGroups(limit: 7, filter: {date_geq: $since, date_leq: $until}, orderBy: [date_ASC]) {'
                    .' dimensions { date } sum { requests pageViews threats bytes } } } } }',
                'variables' => [
                    'zoneTag' => $zoneId,
                    'since' => now()->subDays(7)->toDateString(),
                    'until' => now()->subDay()->toDateString(),
                ],
            ]);

        $errors = $response->json('errors');
        if (is_array($errors) && $errors !== []) {
            throw new ProviderRequestException($provider, 'zone analytics read');
        }
        $this->unwrap($response, $provider, 'zone analytics read');

        $groups = collect($response->json('data.viewer.zones.0.httpRequests1dGroups') ?? [])
            ->filter(fn ($row) => is_array($row) && is_array($row['sum'] ?? null));
        if ($groups->isEmpty()) {
            return $this->result('Cloudflare accepted the token but returned no daily analytics for this zone in the last seven complete days. Confirm the token has Zone → Analytics → Read on this zone.');
        }

        $total = fn (string $field) => $groups->sum(fn (array $row) => (float) ($row['sum'][$field] ?? 0));

        return $this->result('Cloudflare returned daily analytics totals for this zone from the last seven complete days.', [
            'Requests · last 7 complete days' => number_format((int) $total('requests')),
            'Page views · last 7 complete days' => number_format((int) $total('pageViews')),
            'Threats · last 7 complete days' => number_format((int) $total('threats')),
            'Bandwidth · last 7 complete days' => $this->bytes($total('bytes')),
        ]);
    }

    /**
     * Page Insights needs a Page access token, and Meta retires Page metrics regularly, so the
     * engagement read is optional: a retired metric must not hide the follower snapshot that
     * already proved the token works.
     *
     * @param  array<string, mixed>  $credentials
     */
    private function facebookPageInsights(array $credentials, string $pageId): array
    {
        $provider = 'Facebook Page Insights';
        $token = $this->credential($credentials, 'page_access_token', $provider);

        $page = $this->client()->get('https://graph.facebook.com/v21.0/'.rawurlencode($pageId), [
            'fields' => 'name,followers_count,fan_count',
            'access_token' => $token,
        ]);
        $this->unwrap($page, $provider, 'Page read');
        if (is_array($page->json('error'))) {
            throw new ProviderRequestException($provider, 'Page read');
        }

        $figures = [
            'Page' => is_string($page->json('name')) ? $page->json('name') : null,
            'Followers' => is_numeric($page->json('followers_count')) ? number_format((int) $page->json('followers_count')) : null,
            'Page likes' => is_numeric($page->json('fan_count')) ? number_format((int) $page->json('fan_count')) : null,
        ];

        $insights = $this->client()->get('https://graph.facebook.com/v21.0/'.rawurlencode($pageId).'/insights', [
            'metric' => 'page_post_engagements',
            'period' => 'day',
            'since' => now()->subDays(7)->toDateString(),
            'until' => now()->subDay()->toDateString(),
            'access_token' => $token,
        ]);
        if ($insights->successful() && ! is_array($insights->json('error'))) {
            $engagement = collect($insights->json('data.0.values') ?? [])
                ->filter(fn ($row) => is_array($row))
                ->sum(fn (array $row) => (int) ($row['value'] ?? 0));
            $figures['Engagement · last 7 complete days'] = number_format((int) $engagement);
        }

        return $this->result('Facebook accepted the Page token and returned this Page\'s account figures.', $figures);
    }

    /** @param array<string, mixed> $credentials */
    private function instagramInsights(array $credentials, string $accountId): array
    {
        $provider = 'Instagram Insights';
        $token = $this->credential($credentials, 'access_token', $provider);

        $account = $this->client()->get('https://graph.facebook.com/v21.0/'.rawurlencode($accountId), [
            'fields' => 'username,followers_count,media_count',
            'access_token' => $token,
        ]);
        $this->unwrap($account, $provider, 'account read');
        if (is_array($account->json('error'))) {
            throw new ProviderRequestException($provider, 'account read');
        }

        $figures = [
            'Account' => is_string($account->json('username')) ? '@'.$account->json('username') : null,
            'Followers' => is_numeric($account->json('followers_count')) ? number_format((int) $account->json('followers_count')) : null,
            'Published posts' => is_numeric($account->json('media_count')) ? number_format((int) $account->json('media_count')) : null,
        ];

        $reach = $this->client()->get('https://graph.facebook.com/v21.0/'.rawurlencode($accountId).'/insights', [
            'metric' => 'reach',
            'period' => 'day',
            'metric_type' => 'total_value',
            'since' => now()->subDays(7)->toDateString(),
            'until' => now()->subDay()->toDateString(),
            'access_token' => $token,
        ]);
        $total = $reach->json('data.0.total_value.value');
        if ($reach->successful() && is_numeric($total)) {
            $figures['Reach · last 7 complete days'] = number_format((int) $total);
        }

        return $this->result('Instagram accepted the token and returned this professional account\'s figures.', $figures);
    }

    /**
     * Share statistics are page lifetime totals rather than a rolling window, so each figure is
     * labelled with what LinkedIn actually returns.
     *
     * @param  array<string, mixed>  $credentials
     */
    private function linkedinCompanyPage(array $credentials, string $organizationId): array
    {
        $provider = 'LinkedIn Company Page';
        $token = $this->credential($credentials, 'access_token', $provider);
        $urn = 'urn:li:organization:'.$organizationId;

        $shares = $this->client()
            ->withToken($token)
            ->withHeaders(['X-Restli-Protocol-Version' => '2.0.0'])
            ->get('https://api.linkedin.com/v2/organizationalEntityShareStatistics', [
                'q' => 'organizationalEntity',
                'organizationalEntity' => $urn,
            ]);
        $this->unwrap($shares, $provider, 'page share statistics read');

        $stats = $shares->json('elements.0.totalShareStatistics');
        if (! is_array($stats)) {
            throw new ProviderRequestException($provider, 'page share statistics read');
        }

        $figure = fn (string $field) => is_numeric($stats[$field] ?? null) ? number_format((int) $stats[$field]) : null;
        $figures = [
            'Page impressions' => $figure('impressionCount'),
            'Members reached' => $figure('uniqueImpressionsCount'),
            'Engagement actions' => $figure('engagement'),
            'Clicks' => $figure('clickCount'),
        ];

        $followers = $this->client()
            ->withToken($token)
            ->withHeaders(['X-Restli-Protocol-Version' => '2.0.0'])
            ->get('https://api.linkedin.com/v2/organizationalEntityFollowerStatistics', [
                'q' => 'organizationalEntity',
                'organizationalEntity' => $urn,
            ]);
        $counts = $followers->json('elements.0.followerCounts');
        if ($followers->successful() && is_array($counts)) {
            $figures['Page followers'] = number_format(
                (int) ($counts['organicFollowerCount'] ?? 0) + (int) ($counts['paidFollowerCount'] ?? 0)
            );
        }

        return $this->result('LinkedIn accepted the token and returned this company page\'s statistics.', $figures);
    }

    /**
     * YouTube needs a refreshed OAuth token per check, so the connector stores the OAuth client and
     * a read-only refresh token instead of a short-lived access token.
     *
     * @param  array<string, mixed>  $credentials
     */
    private function youtubeAnalytics(array $credentials, string $channelId): array
    {
        $provider = 'YouTube Analytics';

        $tokenResponse = $this->client()->asForm()->post('https://oauth2.googleapis.com/token', [
            'client_id' => $this->credential($credentials, 'client_id', $provider),
            'client_secret' => $this->credential($credentials, 'client_secret', $provider),
            'refresh_token' => $this->credential($credentials, 'refresh_token', $provider),
            'grant_type' => 'refresh_token',
        ]);
        $this->unwrap($tokenResponse, $provider, 'OAuth token exchange');

        $accessToken = $tokenResponse->json('access_token');
        if (! is_string($accessToken) || $accessToken === '') {
            throw new ProviderRequestException($provider, 'OAuth token exchange');
        }

        $report = $this->client()->withToken($accessToken)->get('https://youtubeanalytics.googleapis.com/v2/reports', [
            'ids' => 'channel=='.$channelId,
            'startDate' => now()->subDays(7)->toDateString(),
            'endDate' => now()->subDay()->toDateString(),
            'metrics' => 'views,estimatedMinutesWatched,averageViewDuration,subscribersGained',
        ]);
        $this->unwrap($report, $provider, 'analytics report read');

        $figures = [];
        $columns = $report->json('columnHeaders');
        $row = $report->json('rows.0');
        if (is_array($columns) && is_array($row)) {
            foreach ($columns as $index => $column) {
                $name = is_array($column) ? (string) ($column['name'] ?? '') : '';
                $value = $row[$index] ?? null;
                if ($name === '' || ! is_numeric($value)) {
                    continue;
                }
                $figures[match ($name) {
                    'views' => 'Views · last 7 complete days',
                    'estimatedMinutesWatched' => 'Watch time · last 7 complete days',
                    'averageViewDuration' => 'Average view duration',
                    'subscribersGained' => 'Subscribers gained · last 7 complete days',
                    default => $name,
                }] = match ($name) {
                    'estimatedMinutesWatched' => $this->duration((int) round(((float) $value) * 60)),
                    'averageViewDuration' => $this->duration((int) $value),
                    default => number_format((int) $value),
                };
            }
        }

        $channel = $this->client()->withToken($accessToken)->get('https://www.googleapis.com/youtube/v3/channels', [
            'part' => 'statistics',
            'id' => $channelId,
        ]);
        $subscribers = $channel->json('items.0.statistics.subscriberCount');
        if ($channel->successful() && is_numeric($subscribers)) {
            $figures['Subscribers'] = number_format((int) $subscribers);
        }

        return $this->result('YouTube accepted the refresh token and returned channel analytics for the last seven complete days.', $figures);
    }

    /**
     * A TikTok token is bound to one open ID, so the returned open ID must match the stored
     * identifier before any figures are trusted.
     *
     * @param  array<string, mixed>  $credentials
     */
    private function tiktokDisplay(array $credentials, string $openId): array
    {
        $provider = 'TikTok Display API';
        $response = $this->client()
            ->withToken($this->credential($credentials, 'access_token', $provider))
            ->get('https://open.tiktokapis.com/v2/user/info/', [
                'fields' => 'open_id,display_name,username,follower_count,likes_count,video_count',
            ]);
        $this->unwrap($response, $provider, 'user info read');

        $error = $response->json('error.code');
        if (is_string($error) && $error !== '' && $error !== 'ok') {
            throw new ProviderRequestException($provider, 'user info read');
        }

        $user = $response->json('data.user');
        if (! is_array($user)) {
            throw new ProviderRequestException($provider, 'user info read');
        }
        if (is_string($user['open_id'] ?? null) && $user['open_id'] !== $openId) {
            throw new ProviderRequestException($provider, 'account verification');
        }

        return $this->result('TikTok accepted the token for this open ID and returned the account figures it exposes.', [
            'Account' => is_string($user['display_name'] ?? null) ? $user['display_name'] : null,
            'Followers' => is_numeric($user['follower_count'] ?? null) ? number_format((int) $user['follower_count']) : null,
            'Total likes' => is_numeric($user['likes_count'] ?? null) ? number_format((int) $user['likes_count']) : null,
            'Published videos' => is_numeric($user['video_count'] ?? null) ? number_format((int) $user['video_count']) : null,
        ]);
    }

    /**
     * X only returns public post metrics on a paid access tier, so the account lookup proves the
     * token while the post read is optional and never blocks the account snapshot.
     *
     * @param  array<string, mixed>  $credentials
     */
    private function xAnalytics(array $credentials, string $handle): array
    {
        $provider = 'X (Twitter) Analytics';
        $token = $this->credential($credentials, 'bearer_token', $provider);

        $user = $this->client()->withToken($token)->get(
            'https://api.x.com/2/users/by/username/'.rawurlencode($handle),
            ['user.fields' => 'public_metrics']
        );
        $this->unwrap($user, $provider, 'account read');

        $data = $user->json('data');
        if (! is_array($data)) {
            throw new ProviderRequestException($provider, 'account read');
        }

        $metrics = is_array($data['public_metrics'] ?? null) ? $data['public_metrics'] : [];
        $figure = fn (string $field) => is_numeric($metrics[$field] ?? null) ? number_format((int) $metrics[$field]) : null;
        $figures = [
            'Account' => is_string($data['username'] ?? null) ? '@'.$data['username'] : null,
            'Followers' => $figure('followers_count'),
            'Following' => $figure('following_count'),
            'Posts' => $figure('tweet_count'),
        ];

        $posts = $this->client()->withToken($token)->get(
            'https://api.x.com/2/users/'.rawurlencode((string) ($data['id'] ?? '')).'/tweets',
            ['max_results' => 50, 'exclude' => 'retweets,replies', 'tweet.fields' => 'public_metrics']
        );
        $recent = collect($posts->json('data') ?? [])->filter(fn ($row) => is_array($row));
        if ($posts->successful() && $recent->isNotEmpty()) {
            $sum = fn (string $field) => (int) $recent->sum(fn (array $row) => (int) ($row['public_metrics'][$field] ?? 0));
            $figures['Impressions · 50 most recent posts'] = number_format($sum('impression_count'));
            $figures['Likes · 50 most recent posts'] = number_format($sum('like_count'));
            $figures['Reposts · 50 most recent posts'] = number_format($sum('retweet_count'));
            $figures['Replies · 50 most recent posts'] = number_format($sum('reply_count'));
        }

        return $this->result('X accepted the bearer token and returned this account\'s public metrics.', $figures);
    }

    /**
     * The token must belong to the stored username, otherwise the figures would describe a
     * different profile than the connection claims.
     *
     * @param  array<string, mixed>  $credentials
     */
    private function pinterestAnalytics(array $credentials, string $username): array
    {
        $provider = 'Pinterest Analytics';
        $token = $this->credential($credentials, 'access_token', $provider);

        $account = $this->client()->withToken($token)->get('https://api.pinterest.com/v5/user_account');
        $this->unwrap($account, $provider, 'account read');

        $owner = $account->json('username');
        if (! is_string($owner) || strtolower($owner) !== strtolower($username)) {
            throw new ProviderRequestException($provider, 'account verification');
        }

        $figures = [
            'Account' => '@'.$owner,
            'Followers' => is_numeric($account->json('follower_count')) ? number_format((int) $account->json('follower_count')) : null,
            'Following' => is_numeric($account->json('following_count')) ? number_format((int) $account->json('following_count')) : null,
        ];

        $analytics = $this->client()->withToken($token)->get('https://api.pinterest.com/v5/user_account/analytics', [
            'start_date' => now()->subDays(7)->toDateString(),
            'end_date' => now()->subDay()->toDateString(),
            'metric_types' => 'IMPRESSION,ENGAGEMENT,OUTBOUND_CLICK',
        ]);
        $summary = $analytics->json('all.summary_metrics');
        if (! is_array($summary)) {
            $summary = $analytics->json('summary_metrics');
        }
        if ($analytics->successful() && is_array($summary)) {
            foreach ([
                'IMPRESSION' => 'Impressions · last 7 complete days',
                'ENGAGEMENT' => 'Engagement · last 7 complete days',
                'OUTBOUND_CLICK' => 'Outbound clicks · last 7 complete days',
            ] as $field => $label) {
                if (is_numeric($summary[$field] ?? null)) {
                    $figures[$label] = number_format((int) $summary[$field]);
                }
            }
        }

        return $this->result('Pinterest accepted the token and returned this account\'s analytics.', $figures);
    }

    /**
     * Messaging analytics live on the WhatsApp Business Account node with dotted field filters, so
     * the filters are appended raw instead of being percent-encoded by the query builder.
     *
     * @param  array<string, mixed>  $credentials
     */
    private function whatsappBusinessAnalytics(array $credentials, string $wabaId): array
    {
        $provider = 'WhatsApp Business Insights';
        $token = $this->credential($credentials, 'access_token', $provider);
        $url = 'https://graph.facebook.com/v21.0/'.rawurlencode($wabaId)
            .'?fields=name,currency,analytics.start('.now()->subDays(7)->startOfDay()->timestamp.')'
            .'.end('.now()->subDay()->endOfDay()->timestamp.').granularity(DAY)';

        $response = $this->client()->withToken($token)->get($url);
        $this->unwrap($response, $provider, 'messaging analytics read');
        if (is_array($response->json('error'))) {
            throw new ProviderRequestException($provider, 'messaging analytics read');
        }

        $points = collect($response->json('analytics.data') ?? [])
            ->flatMap(fn ($set) => is_array($set) && is_array($set['data_points'] ?? null) ? $set['data_points'] : [])
            ->filter(fn ($row) => is_array($row));

        $figures = [
            'Messaging account' => is_string($response->json('name')) ? $response->json('name') : null,
            'Currency' => is_string($response->json('currency')) ? $response->json('currency') : null,
        ];
        if ($points->isNotEmpty()) {
            $sent = (int) $points->sum(fn (array $row) => (int) ($row['sent'] ?? 0));
            $delivered = (int) $points->sum(fn (array $row) => (int) ($row['delivered'] ?? 0));
            $read = (int) $points->sum(fn (array $row) => (int) ($row['read'] ?? 0));
            $figures['Messages sent · last 7 complete days'] = number_format($sent);
            $figures['Messages delivered · last 7 complete days'] = number_format($delivered);
            $figures['Messages read · last 7 complete days'] = number_format($read);
            if ($delivered > 0) {
                $figures['Read rate · last 7 complete days'] = round($read / $delivered * 100, 1).' %';
            }
        }

        return $this->result('Meta accepted the token and returned messaging analytics for this WhatsApp Business Account.', $figures);
    }

    /**
     * The Bot API has no analytics endpoint, so the check confirms the bot identity and webhook
     * health; interaction counts stay in the application that receives the updates.
     *
     * @param  array<string, mixed>  $credentials
     */
    private function telegramBot(array $credentials, string $botId): array
    {
        $provider = 'Telegram Bot API';
        $base = 'https://api.telegram.org/bot'.$this->credential($credentials, 'bot_token', $provider).'/';

        $me = $this->client()->get($base.'getMe');
        $this->unwrap($me, $provider, 'bot identity read');

        $bot = $me->json('result');
        if ($me->json('ok') !== true || ! is_array($bot)) {
            throw new ProviderRequestException($provider, 'bot identity read');
        }
        if (is_numeric($bot['id'] ?? null) && (string) $bot['id'] !== $botId) {
            throw new ProviderRequestException($provider, 'bot verification');
        }

        $figures = [
            'Bot' => is_string($bot['username'] ?? null) ? '@'.$bot['username'] : null,
            'Bot name' => is_string($bot['first_name'] ?? null) ? $bot['first_name'] : null,
        ];

        $webhook = $this->client()->get($base.'getWebhookInfo');
        $info = $webhook->json('result');
        if ($webhook->successful() && is_array($info)) {
            $figures['Webhook configured'] = filled($info['url'] ?? null) ? 'Yes' : 'No';
            if (is_numeric($info['pending_update_count'] ?? null)) {
                $figures['Pending updates'] = number_format((int) $info['pending_update_count']);
            }
        }

        return $this->result('Telegram accepted the bot token. Interaction counts stay in the application that receives the updates.', $figures);
    }

    /**
     * Bunny reports one row per day and zone for a MM-DD-YYYY date range, so the rows are summed
     * before the bandwidth is converted into a readable unit.
     *
     * @param  array<string, mixed>  $credentials
     */
    private function bunnyNet(array $credentials, string $pullZoneId): array
    {
        $provider = 'Bunny.net';
        $response = $this->client()
            ->withHeaders(['AccessKey' => $this->credential($credentials, 'api_key', $provider)])
            ->get('https://api.bunny.net/statistics', [
                'dateFrom' => now()->subDays(7)->format('m-d-Y'),
                'dateTo' => now()->subDay()->format('m-d-Y'),
                'hourly' => 'false',
                'pullZone' => $pullZoneId,
            ]);
        $this->unwrap($response, $provider, 'statistics read');

        $rows = collect($response->json() ?? [])->filter(fn ($row) => is_array($row));
        if ($rows->isEmpty()) {
            return $this->result('Bunny.net accepted the API key but returned no statistics for this pull zone in the last seven complete days.', [
                'Pull zone ID' => $pullZoneId,
            ]);
        }

        $requests = $rows->sum(fn (array $row) => (float) ($row['requestsServed'] ?? 0));
        $bandwidth = $rows->sum(fn (array $row) => (float) ($row['bandwidthUsed'] ?? 0));
        $cached = $rows->sum(fn (array $row) => (float) ($row['bandwidthCached'] ?? 0));

        $figures = ['Pull zone ID' => $pullZoneId];
        if ($requests > 0) {
            $figures['Requests · last 7 complete days'] = number_format((int) $requests);
        }
        if ($bandwidth > 0) {
            $figures['Bandwidth · last 7 complete days'] = $this->bytes($bandwidth);
            $figures['Served from cache · last 7 complete days'] = $this->bytes($cached);
            $figures['Cache hit rate · last 7 complete days'] = round($cached / $bandwidth * 100, 1).' %';
        }

        return $this->result('Bunny.net returned traffic statistics for this pull zone from the last seven complete days.', $figures);
    }

    /**
     * Matomo is mostly self-hosted, so the installation URL comes from the operator. Only HTTPS is
     * accepted: the token travels in the query string of every reporting request.
     *
     * @param  array<string, mixed>  $credentials
     */
    private function httpsBaseUrl(array $credentials, string $field, string $provider): string
    {
        $value = rtrim($this->credential($credentials, $field, $provider), '/');
        $host = parse_url($value, PHP_URL_HOST);
        if (strtolower((string) parse_url($value, PHP_URL_SCHEME)) !== 'https' || ! is_string($host) || $host === '') {
            throw new ProviderRequestException($provider, 'installation URL check');
        }

        return $value;
    }

    private function duration(int $seconds): string
    {
        $minutes = intdiv($seconds, 60);

        return $minutes > 0 ? $minutes.'m '.($seconds % 60).'s' : $seconds.'s';
    }

    private function bytes(float $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $index = 0;
        while ($bytes >= 1024 && $index < count($units) - 1) {
            $bytes /= 1024;
            $index++;
        }

        return round($bytes, 1).' '.$units[$index];
    }
}
