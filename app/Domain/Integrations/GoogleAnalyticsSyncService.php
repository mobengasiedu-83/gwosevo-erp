<?php

namespace App\Domain\Integrations;

use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleAnalyticsConnection;
use App\Models\GoogleAnalyticsSnapshot;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class GoogleAnalyticsSyncService
{
    public function __construct(private GoogleAnalyticsReporter $reporter)
    {
    }

    /**
     * Store read-only Google Analytics 4 snapshots for an organization's property connections.
     *
     * @return array{synced:int,skipped:int,failed:array<int,array{property_id:string,message:string}>}
     */
    public function syncOrganization(int $organizationId, ?int $connectionId = null): array
    {
        $settings = GoogleAnalyticsAppSettings::query()->find(1);
        if (! $settings || blank($settings->client_id) || blank($settings->client_secret)) {
            throw new RuntimeException('The shared Google OAuth application is not configured in Integration & API Management.');
        }

        $connections = GoogleAnalyticsConnection::query()
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->when($connectionId, fn ($query) => $query->whereKey($connectionId))
            ->orderBy('property_id')
            ->get();

        $result = ['synced' => 0, 'skipped' => 0, 'failed' => []];
        foreach ($connections as $connection) {
            if (blank($connection->refresh_token)) {
                $result['skipped']++;
                continue;
            }

            try {
                $this->syncConnection($settings, $connection);
                $result['synced']++;
            } catch (Throwable $exception) {
                $result['failed'][] = [
                    'property_id' => (string) $connection->property_id,
                    'message' => $exception->getMessage() ?: 'The provider did not return a usable report.',
                ];
            }
        }

        return $result;
    }

    public function syncConnection(GoogleAnalyticsAppSettings $settings, GoogleAnalyticsConnection $connection): GoogleAnalyticsSnapshot
    {
        if (! $connection->is_active) {
            throw new RuntimeException('This Google Analytics property connection is disabled in Integration & API Management.');
        }

        try {
            $report = $this->reporter->report($settings, $connection);
        } catch (Throwable $exception) {
            $connection->forceFill([
                'last_error' => mb_substr($exception->getMessage() ?: 'Report request failed.', 0, 255),
            ])->save();
            Log::channel('integrations')->warning('Google Analytics snapshot failed.', [
                'organization_id' => $connection->organization_id,
                'property_id' => (string) $connection->property_id,
                'error' => $exception->getMessage(),
            ]);

            throw $exception;
        }

        $snapshot = GoogleAnalyticsSnapshot::query()->updateOrCreate(
            [
                'google_analytics_connection_id' => $connection->id,
                'period_end' => $report['period_end'],
            ],
            [
                'organization_id' => $connection->organization_id,
                'period_start' => $report['period_start'],
                'captured_at' => now(),
                'totals' => $report['totals'],
                'previous_totals' => $report['previous_totals'],
                'channels' => $report['rows'],
                'trend' => $report['trend'],
            ]
        );

        $connection->forceFill(['last_synced_at' => now(), 'last_error' => null])->save();
        Log::channel('integrations')->info('Google Analytics read-only snapshot stored.', [
            'organization_id' => $connection->organization_id,
            'property_id' => (string) $connection->property_id,
            'period_end' => $report['period_end'],
        ]);

        return $snapshot;
    }

    /** Whether the connection is due for its configured automated snapshot. */
    public function isDue(GoogleAnalyticsConnection $connection, ?CarbonInterface $now = null): bool
    {
        $now ??= now();
        $lastSyncedAt = $connection->last_synced_at;

        return match ($connection->sync_frequency) {
            'hourly' => $lastSyncedAt === null || $lastSyncedAt->lessThanOrEqualTo($now->copy()->subMinutes(55)),
            'daily' => $lastSyncedAt === null || $lastSyncedAt->lessThanOrEqualTo($now->copy()->subHours(23)),
            default => false,
        };
    }
}
