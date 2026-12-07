<?php

namespace App\Domain\Integrations;

use App\Models\CalendarEventSyncMapping;
use App\Models\CalendarSyncAppSetting;
use App\Models\CalendarSyncConnection;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ExternalCalendarSync
{
    public function __construct(private readonly CalendarProviderFactory $providers) {}

    public function sync(CalendarSyncConnection $connection): int
    {
        return Cache::lock('calendar-sync:connection:'.$connection->getKey(), 3600)
            ->block(2, function () use ($connection): int {
                $connection->refresh();

                return $this->syncConnection($connection);
            });
    }

    private function syncConnection(CalendarSyncConnection $connection): int
    {
        $settings = CalendarSyncAppSetting::query()->where('provider', $connection->provider)->firstOrFail();
        $provider = $this->providers->make($connection->provider);
        $accessToken = $this->accessToken($connection, $settings, $provider);
        $this->prepareSyncWindow($connection);

        try {
            $changes = $provider->pullChanges($connection, $accessToken);
        } catch (ProviderRequestException $exception) {
            if ($exception->httpStatus !== 410) {
                throw $exception;
            }
            $connection->sync_cursor = null;
            $this->prepareSyncWindow($connection, true);
            $connection->save();
            $changes = $provider->pullChanges($connection, $accessToken);
        } catch (ConnectionException $exception) {
            throw new ProviderRequestException($this->providerName($connection->provider), 'read calendar changes');
        }

        foreach ($changes['events'] as $event) {
            $this->applyRemoteChange($connection, $provider, $accessToken, $event);
        }
        $connection->sync_cursor = $changes['cursor'];
        $connection->save();

        $this->syncPersonalEvents($connection, $provider, $accessToken);
        $this->syncGeneratedEvents($connection, $provider, $accessToken);
        $connection->forceFill(['last_synced_at' => now()])->save();

        return count($changes['events']);
    }

    private function accessToken(
        CalendarSyncConnection $connection,
        CalendarSyncAppSetting $settings,
        CalendarProviderAdapter $provider
    ): string {
        if (filled($connection->access_token) && $connection->token_expires_at?->gt(now()->addMinutes(2))) {
            return $connection->access_token;
        }

        try {
            $tokens = $provider->refreshAccessToken($settings, $connection);
        } catch (ConnectionException $exception) {
            throw new ProviderRequestException($this->providerName($connection->provider), 'token refresh');
        }
        $connection->access_token = $tokens['access_token'];
        if (is_string($tokens['refresh_token'] ?? null) && $tokens['refresh_token'] !== '') {
            $connection->refresh_token = $tokens['refresh_token'];
        }
        $connection->token_expires_at = now()->addSeconds(max(60, (int) ($tokens['expires_in'] ?? 3600)));
        $connection->save();

        return $connection->access_token;
    }

    private function prepareSyncWindow(CalendarSyncConnection $connection, bool $reset = false): void
    {
        if ($connection->provider !== 'microsoft') {
            return;
        }
        if ($reset || ! $connection->sync_window_start || ! $connection->sync_window_end
            || $connection->sync_window_end->lt(now()->addDays(60))
            || $connection->sync_window_start->gt(now()->subDays(30))) {
            $connection->sync_window_start = now()->subDays(30);
            $connection->sync_window_end = now()->addYear();
            $connection->sync_cursor = null;
        }
    }

    private function applyRemoteChange(
        CalendarSyncConnection $connection,
        CalendarProviderAdapter $provider,
        string $accessToken,
        array $event
    ): void {
        if (! is_string($event['id'] ?? null) || $event['id'] === '') {
            throw new ProviderRequestException($this->providerName($connection->provider), 'process calendar changes');
        }
        $remoteKey = hash('sha256', $event['id']);
        $mapping = CalendarEventSyncMapping::query()
            ->where('connection_id', $connection->id)
            ->where('remote_event_key', $remoteKey)
            ->first();

        if (($event['deleted'] ?? false) === true) {
            if (! $mapping) {
                return;
            }
            if ($mapping->source_type !== 'personal') {
                $mapping->forceFill(['remote_event_id' => null, 'remote_event_key' => null, 'remote_hash' => null])->save();
                return;
            }
            $localEvent = $mapping->local_event_id
                ? DB::table('workspace_calendar_events')->where('id', $mapping->local_event_id)->first()
                : null;
            if ($localEvent && $this->eventHash($this->providerEvent($this->localEvent($localEvent))) !== $mapping->local_hash) {
                $mapping->forceFill(['remote_event_id' => null, 'remote_event_key' => null, 'remote_hash' => null])->save();
                return;
            }
            if ($localEvent) {
                DB::table('workspace_calendar_events')->where('id', $localEvent->id)->delete();
            }
            $mapping->delete();

            return;
        }

        $remote = $this->canonicalEvent($event);
        if ($mapping && $mapping->source_type !== 'personal') {
            $mapping->forceFill([
                'remote_hash' => $this->eventHash($remote),
                'remote_updated_at' => $event['updated_at'] ?? null,
            ])->save();

            return;
        }

        if (! $mapping) {
            $localId = DB::table('workspace_calendar_events')->insertGetId([
                ...$remote,
                'organization_id' => $connection->organization_id,
                'user_id' => $connection->user_id,
                'reminder_sent_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $local = $this->localEvent(DB::table('workspace_calendar_events')->where('id', $localId)->first());
            CalendarEventSyncMapping::query()->create([
                'connection_id' => $connection->id,
                'local_event_id' => $localId,
                'source_type' => 'personal',
                'source_id' => (string) $localId,
                'remote_event_id' => $event['id'],
                'remote_event_key' => $remoteKey,
                'local_hash' => $this->eventHash($this->providerEvent($local)),
                'remote_hash' => $this->eventHash($remote),
                'remote_updated_at' => $event['updated_at'] ?? null,
                'last_synced_at' => now(),
            ]);

            return;
        }

        $localEvent = $mapping->local_event_id
            ? DB::table('workspace_calendar_events')->where('id', $mapping->local_event_id)->first()
            : null;
        if (! $localEvent) {
            try {
                $provider->deleteEvent($accessToken, $event['id']);
            } catch (ConnectionException $exception) {
                throw new ProviderRequestException($this->providerName($connection->provider), 'delete calendar event');
            }
            $mapping->delete();

            return;
        }

        $local = $this->localEvent($localEvent);
        $localHash = $this->eventHash($this->providerEvent($local));
        $remoteHash = $this->eventHash($remote);
        $localChanged = $localHash !== $mapping->local_hash;
        $remoteChanged = $remoteHash !== $mapping->remote_hash;
        if (! $remoteChanged) {
            return;
        }

        $remoteUpdated = isset($event['updated_at']) ? Carbon::parse($event['updated_at']) : null;
        $localUpdated = $localEvent->updated_at ? Carbon::parse($localEvent->updated_at) : null;
        $remoteWins = ! $localChanged || ! $localUpdated || ($remoteUpdated && $remoteUpdated->gte($localUpdated));
        if ($remoteWins) {
            DB::table('workspace_calendar_events')->where('id', $localEvent->id)->update([
                ...$remote,
                'reminder_sent_at' => $remote['reminder_at'] !== $local['reminder_at'] ? null : $localEvent->reminder_sent_at,
                'updated_at' => now(),
            ]);
            $updatedLocal = $this->localEvent(DB::table('workspace_calendar_events')->where('id', $localEvent->id)->first());
            $mapping->forceFill([
                'remote_event_id' => $event['id'],
                'remote_event_key' => $remoteKey,
                'local_hash' => $this->eventHash($this->providerEvent($updatedLocal)),
                'remote_hash' => $remoteHash,
                'remote_updated_at' => $event['updated_at'] ?? null,
                'last_synced_at' => now(),
            ])->save();
        } else {
            $mapping->forceFill([
                'remote_event_id' => $event['id'],
                'remote_event_key' => $remoteKey,
                'remote_hash' => $remoteHash,
                'remote_updated_at' => $event['updated_at'] ?? null,
            ])->save();
        }
    }

    private function syncPersonalEvents(
        CalendarSyncConnection $connection,
        CalendarProviderAdapter $provider,
        string $accessToken
    ): void {
        $mappings = CalendarEventSyncMapping::query()->where('connection_id', $connection->id)
            ->where('source_type', 'personal')->get()->keyBy('source_id');
        foreach ($mappings->whereNull('local_event_id') as $mapping) {
            if ($mapping->remote_event_id) {
                try {
                    $provider->deleteEvent($accessToken, $mapping->remote_event_id);
                } catch (ConnectionException $exception) {
                    throw new ProviderRequestException($this->providerName($connection->provider), 'delete calendar event');
                }
            }
            $mapping->delete();
        }

        $events = DB::table('workspace_calendar_events')->where('organization_id', $connection->organization_id)
            ->where('user_id', $connection->user_id)->orderBy('id')->get();
        foreach ($events as $row) {
            $event = $this->localEvent($row);
            $outbound = $this->providerEvent($event);
            $hash = $this->eventHash($outbound);
            $mapping = $mappings->get((string) $row->id);
            if (! $mapping) {
                $remote = $this->createRemoteEvent($connection, $provider, $accessToken, $outbound);
                $this->saveMapping($connection, $mapping, 'personal', (string) $row->id, $row->id, $remote, $hash);
                continue;
            }
            if (! $mapping->remote_event_id) {
                $remote = $this->createRemoteEvent($connection, $provider, $accessToken, $outbound);
                $this->saveMapping($connection, $mapping, 'personal', (string) $row->id, $row->id, $remote, $hash);
                continue;
            }
            if ($hash !== $mapping->local_hash) {
                $remote = $this->updateRemoteEvent($connection, $provider, $accessToken, $mapping->remote_event_id, $outbound);
                $this->saveMapping($connection, $mapping, 'personal', (string) $row->id, $row->id, $remote, $hash);
            }
        }
    }

    private function syncGeneratedEvents(
        CalendarSyncConnection $connection,
        CalendarProviderAdapter $provider,
        string $accessToken
    ): void {
        $desired = [];
        $tasks = DB::table('workspace_tasks')->where('organization_id', $connection->organization_id)
            ->where('assigned_to', $connection->user_id)->where('status', '!=', 'done')->whereNotNull('due_at')->get();
        foreach ($tasks as $task) {
            $desired['task:'.$task->id] = [
                'type' => 'task',
                'id' => (string) $task->id,
                'event' => $this->canonicalEvent([
                    'title' => 'Task due: '.$task->title,
                    'description' => $task->description ?? '',
                    'starts_at' => $task->due_at,
                    'ends_at' => null,
                    'all_day' => false,
                    'reminder_at' => null,
                ]),
            ];
        }
        $approvals = DB::table('automation_approval_steps as s')
            ->join('automation_approval_requests as r', 'r.id', '=', 's.request_id')
            ->where('r.organization_id', $connection->organization_id)
            ->where('s.approver_id', $connection->user_id)
            ->whereColumn('s.stage', 'r.current_stage')
            ->where('s.status', 'pending')->where('r.status', 'pending')
            ->whereNotNull('r.due_at')->get(['s.id as step_id', 'r.title', 'r.details', 'r.due_at']);
        foreach ($approvals as $approval) {
            $desired['approval:'.$approval->step_id] = [
                'type' => 'approval',
                'id' => (string) $approval->step_id,
                'event' => $this->canonicalEvent([
                    'title' => 'Approval due: '.$approval->title,
                    'description' => $approval->details ?? '',
                    'starts_at' => $approval->due_at,
                    'ends_at' => null,
                    'all_day' => false,
                    'reminder_at' => null,
                ]),
            ];
        }

        $mappings = CalendarEventSyncMapping::query()->where('connection_id', $connection->id)
            ->whereIn('source_type', ['task', 'approval'])->get()->keyBy(fn ($mapping) => $mapping->source_type.':'.$mapping->source_id);
        foreach ($mappings as $key => $mapping) {
            if (isset($desired[$key])) {
                continue;
            }
            if ($mapping->remote_event_id) {
                try {
                    $provider->deleteEvent($accessToken, $mapping->remote_event_id);
                } catch (ConnectionException $exception) {
                    throw new ProviderRequestException($this->providerName($connection->provider), 'delete calendar event');
                }
            }
            $mapping->delete();
        }

        foreach ($desired as $key => $source) {
            $event = $this->providerEvent($source['event']);
            $hash = $this->eventHash($event);
            $mapping = $mappings->get($key);
            if (! $mapping) {
                $remote = $this->createRemoteEvent($connection, $provider, $accessToken, $event);
                $this->saveMapping($connection, null, $source['type'], $source['id'], null, $remote, $hash);
                continue;
            }
            if (! $mapping->remote_event_id) {
                $remote = $this->createRemoteEvent($connection, $provider, $accessToken, $event);
                $this->saveMapping($connection, $mapping, $source['type'], $source['id'], null, $remote, $hash);
                continue;
            }
            if ($hash !== $mapping->local_hash || $hash !== $mapping->remote_hash) {
                $remote = $this->updateRemoteEvent($connection, $provider, $accessToken, $mapping->remote_event_id, $event);
                $this->saveMapping($connection, $mapping, $source['type'], $source['id'], null, $remote, $hash);
            }
        }
    }

    private function createRemoteEvent(
        CalendarSyncConnection $connection,
        CalendarProviderAdapter $provider,
        string $accessToken,
        array $event
    ): array
    {
        try {
            return $provider->createEvent($accessToken, $event);
        } catch (ConnectionException $exception) {
            throw new ProviderRequestException($this->providerName($connection->provider), 'create calendar event');
        }
    }

    private function updateRemoteEvent(
        CalendarSyncConnection $connection,
        CalendarProviderAdapter $provider,
        string $accessToken,
        string $eventId,
        array $event
    ): array
    {
        try {
            return $provider->updateEvent($accessToken, $eventId, $event);
        } catch (ConnectionException $exception) {
            throw new ProviderRequestException($this->providerName($connection->provider), 'update calendar event');
        }
    }

    private function saveMapping(
        CalendarSyncConnection $connection,
        ?CalendarEventSyncMapping $mapping,
        string $sourceType,
        string $sourceId,
        ?int $localEventId,
        array $remote,
        string $localHash
    ): void {
        $attributes = [
            'connection_id' => $connection->id,
            'local_event_id' => $localEventId,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'remote_event_id' => $remote['id'],
            'remote_event_key' => hash('sha256', $remote['id']),
            'local_hash' => $localHash,
            'remote_hash' => $this->eventHash($this->canonicalEvent($remote)),
            'remote_updated_at' => $remote['updated_at'] ?? null,
            'last_synced_at' => now(),
        ];
        if ($mapping) {
            $mapping->forceFill($attributes)->save();
        } else {
            CalendarEventSyncMapping::query()->create($attributes);
        }
    }

    private function localEvent(object $event): array
    {
        return $this->canonicalEvent([
            'title' => $event->title,
            'description' => $event->description,
            'starts_at' => $event->starts_at,
            'ends_at' => $event->ends_at,
            'all_day' => (bool) $event->all_day,
            'reminder_at' => $event->reminder_at,
        ]);
    }

    private function canonicalEvent(array $event): array
    {
        $start = Carbon::parse($event['starts_at'])->utc();
        $end = filled($event['ends_at'] ?? null)
            ? Carbon::parse($event['ends_at'])->utc()
            : $start->copy()->addHour();
        $reminder = filled($event['reminder_at'] ?? null)
            ? Carbon::parse($event['reminder_at'])->utc()->toDateTimeString()
            : null;

        return [
            'title' => mb_substr((string) ($event['title'] ?? '(No title)'), 0, 180),
            'description' => mb_substr((string) ($event['description'] ?? ''), 0, 4000),
            'starts_at' => $start->toDateTimeString(),
            'ends_at' => $end->toDateTimeString(),
            'all_day' => (bool) ($event['all_day'] ?? false),
            'reminder_at' => $reminder,
        ];
    }

    private function providerEvent(array $event): array
    {
        $canonical = $this->canonicalEvent($event);
        if ($canonical['all_day']) {
            $canonical['starts_at'] = Carbon::parse($canonical['starts_at'])->startOfDay()->toDateTimeString();
            $canonical['ends_at'] = Carbon::parse($canonical['ends_at'])->startOfDay()->toDateTimeString();
        }

        return $canonical;
    }

    private function eventHash(array $event): string
    {
        return hash('sha256', json_encode($this->canonicalEvent($event), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    private function providerName(string $provider): string
    {
        return $provider === 'google' ? 'Google Calendar' : 'Microsoft Calendar';
    }
}
