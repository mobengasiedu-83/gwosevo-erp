<?php

namespace App\Jobs;

use App\Domain\Integrations\GoogleSearchConsoleSyncService;
use App\Domain\Integrations\ProviderRequestException;
use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleSearchConsoleSite;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * One Search Console property and one settled window, read on the queue (task 3.02).
 *
 * The chunk is one property and one search type, which is the same grain the sync service replaces in
 * a single transaction, so a replay is idempotent. The job is unique per property for a quarter of an
 * hour, so two dispatches collapse into one and a lost job cannot block the next day.
 */
class SyncSearchConsoleSiteJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 180;

    public int $uniqueFor = 900;

    public function __construct(public int $siteId) {}

    public function uniqueId(): string
    {
        return (string) $this->siteId;
    }

    public function handle(GoogleSearchConsoleSyncService $sync): void
    {
        $site = GoogleSearchConsoleSite::query()->find($this->siteId);
        if (! $site || ! $site->is_active || blank($site->refresh_token)) {
            return;
        }
        $settings = GoogleAnalyticsAppSettings::query()->find(1);
        if (! $settings || blank($settings->client_id) || blank($settings->client_secret)) {
            return;
        }

        try {
            $sync->syncSite($settings, $site);
        } catch (ProviderRequestException $exception) {
            if ($exception->retryable() && $this->attempts() < $this->tries) {
                $this->release(min(600, $exception->retryAfter ?? 60));
            }
        }
    }
}
