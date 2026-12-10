<?php

namespace App\Domain\Integrations;

use App\Jobs\InspectSearchConsoleUrl;
use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleSearchConsoleInspection;
use App\Models\GoogleSearchConsoleSite;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Sampled URL inspection for a verified Search Console property.
 *
 * The provider answers for one URL at a time and meters the requests, so this service checks three
 * things before anything is sent: the URL must be an absolute http(s) address, it must belong to the
 * selected property, and the property's daily inspection allowance must still have room. A request
 * that cannot be served is stored as `deferred` with no verdict, because reporting an unasked-for
 * verdict would be a lie.
 */
class SearchConsoleInspectionService
{
    public function __construct(private GoogleSearchConsoleReporter $reporter) {}

    /**
     * Today's allowance for one property.
     *
     * @return array{used: int, limit: int, remaining: int, exhausted: bool}
     */
    public function quota(GoogleSearchConsoleSite $site): array
    {
        $limit = max(1, (int) config('erp.search_console.inspection_daily_quota', 200));
        // Deferred rows never reached Google, so they do not count against the allowance.
        $used = GoogleSearchConsoleInspection::query()
            ->where('google_search_console_site_id', (int) $site->id)
            ->where('status', '!=', 'deferred')
            ->whereDate('created_at', now()->toDateString())
            ->count();

        return [
            'used' => $used,
            'limit' => $limit,
            'remaining' => max(0, $limit - $used),
            'exhausted' => $used >= $limit,
        ];
    }

    /**
     * Accept one inspection request, queueing it when the allowance allows and deferring it when not.
     */
    public function queue(GoogleSearchConsoleSite $site, string $url, ?int $userId = null): GoogleSearchConsoleInspection
    {
        if (! $site->is_active) {
            throw new RuntimeException('This Google Search Console property connection is disabled in Integration & API Management.');
        }
        if (blank($site->refresh_token)) {
            throw new RuntimeException('Connect a Google account before inspecting a URL.');
        }
        if (! $site->coversUrl($url)) {
            throw new RuntimeException('That URL does not belong to '.$site->site_url.'. Choose the property that owns it, or add it in Integration & API Management.');
        }

        $quota = $this->quota($site);
        $inspection = GoogleSearchConsoleInspection::query()->updateOrCreate(
            [
                'google_search_console_site_id' => (int) $site->id,
                'url_hash' => sha1(mb_strtolower(trim($url))),
            ],
            [
                'organization_id' => (int) $site->organization_id,
                'url' => mb_substr(trim($url), 0, 500),
                'requested_by' => $userId,
                'status' => $quota['exhausted'] ? 'deferred' : 'queued',
                'verdict' => null,
                'coverage_state' => null,
                'indexing_state' => null,
                'robots_txt_state' => null,
                'page_fetch_state' => null,
                'canonical_url' => null,
                'crawled_at' => null,
                'inspected_at' => null,
                'error' => $quota['exhausted']
                    ? 'The daily URL inspection allowance for this property is used up ('.$quota['used'].' of '.$quota['limit'].'). Nothing was sent to Google; ask again after the allowance resets.'
                    : null,
            ]
        );

        if (! $quota['exhausted']) {
            InspectSearchConsoleUrl::dispatch((int) $inspection->id);
        }

        Log::channel('integrations')->info('Google Search Console URL inspection requested.', [
            'organization_id' => (int) $site->organization_id,
            'site_url' => (string) $site->site_url,
            'url' => (string) $inspection->url,
            'status' => (string) $inspection->status,
            'actor_id' => $userId,
        ]);

        return $inspection;
    }

    /**
     * Ask Google about one queued inspection and store the answer.
     *
     * A provider failure is recorded on the row and re-thrown, so the queue can decide whether the
     * answer is worth retrying. The row is never left claiming a verdict it did not receive.
     */
    public function run(GoogleSearchConsoleInspection $inspection): GoogleSearchConsoleInspection
    {
        $site = GoogleSearchConsoleSite::query()->find($inspection->google_search_console_site_id);
        if (! $site) {
            throw new RuntimeException('The Search Console property for this inspection no longer exists.');
        }
        $settings = GoogleAnalyticsAppSettings::query()->find(1);
        if (! $settings || blank($settings->client_id) || blank($settings->client_secret)) {
            throw new RuntimeException('The shared Google OAuth application is not configured in Integration & API Management.');
        }

        $inspection->forceFill(['status' => 'running', 'error' => null])->save();

        try {
            $result = $this->reporter->inspect($settings, $site, (string) $inspection->url);
        } catch (ProviderRequestException $exception) {
            $inspection->forceFill([
                'status' => 'failed',
                'error' => mb_substr($exception->getMessage(), 0, 255),
                'inspected_at' => now(),
            ])->save();
            Log::channel('integrations')->warning('Google Search Console URL inspection failed.', [
                'organization_id' => (int) $site->organization_id,
                'site_url' => (string) $site->site_url,
                'url' => (string) $inspection->url,
                'http_status' => $exception->httpStatus,
            ]);

            throw $exception;
        }

        $inspection->forceFill([
            'status' => 'completed',
            'verdict' => $result['verdict'],
            'coverage_state' => $result['coverage_state'],
            'indexing_state' => $result['indexing_state'],
            'robots_txt_state' => $result['robots_txt_state'],
            'page_fetch_state' => $result['page_fetch_state'],
            'canonical_url' => $result['canonical_url'],
            'crawled_at' => $this->time($result['crawled_at']),
            'inspected_at' => now(),
            'error' => null,
        ])->save();

        Log::channel('integrations')->info('Google Search Console URL inspected.', [
            'organization_id' => (int) $site->organization_id,
            'site_url' => (string) $site->site_url,
            'url' => (string) $inspection->url,
            'verdict' => (string) $inspection->verdict,
        ]);

        return $inspection;
    }

    /** A provider timestamp as a Carbon instance, or null when it cannot be read. */
    private function time(?string $value): ?CarbonInterface
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
