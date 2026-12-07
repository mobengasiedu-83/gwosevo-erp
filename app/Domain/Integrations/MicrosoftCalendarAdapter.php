<?php

namespace App\Domain\Integrations;

use App\Models\CalendarSyncAppSetting;
use App\Models\CalendarSyncConnection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class MicrosoftCalendarAdapter implements CalendarProviderAdapter
{
    private const API = 'https://graph.microsoft.com/v1.0';

    public function authorizationUrl(CalendarSyncAppSetting $settings, string $state, string $challenge, string $redirectUri): string
    {
        return 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize?'.http_build_query([
            'client_id' => $settings->client_id,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'response_mode' => 'query',
            'scope' => 'openid profile email offline_access User.Read Calendars.ReadWrite',
            'prompt' => 'select_account',
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function exchangeAuthorizationCode(CalendarSyncAppSetting $settings, string $code, string $verifier, string $redirectUri): array
    {
        $response = Http::asForm()->connectTimeout(5)->timeout(15)->withOptions(['allow_redirects' => false])
            ->post('https://login.microsoftonline.com/common/oauth2/v2.0/token', [
                'client_id' => $settings->client_id,
                'client_secret' => $settings->client_secret,
                'code' => $code,
                'code_verifier' => $verifier,
                'grant_type' => 'authorization_code',
                'redirect_uri' => $redirectUri,
                'scope' => 'openid profile email offline_access User.Read Calendars.ReadWrite',
            ]);

        return $this->tokenResponse($response->status(), $response->json(), 'authorization');
    }

    public function identifyAccount(string $accessToken): array
    {
        $response = Http::acceptJson()->withToken($accessToken)->connectTimeout(5)->timeout(10)
            ->withOptions(['allow_redirects' => false])->get(self::API.'/me', ['$select' => 'id,displayName,mail,userPrincipalName']);
        if (! $response->successful() || ! is_string($response->json('id')) || $response->json('id') === '') {
            throw new ProviderRequestException('Microsoft Calendar', 'account lookup', $response->status());
        }

        return [
            'id' => $response->json('id'),
            'email' => $response->json('mail') ?: $response->json('userPrincipalName'),
        ];
    }

    public function refreshAccessToken(CalendarSyncAppSetting $settings, CalendarSyncConnection $connection): array
    {
        $response = Http::asForm()->connectTimeout(5)->timeout(15)->withOptions(['allow_redirects' => false])
            ->post('https://login.microsoftonline.com/common/oauth2/v2.0/token', [
                'client_id' => $settings->client_id,
                'client_secret' => $settings->client_secret,
                'refresh_token' => $connection->refresh_token,
                'grant_type' => 'refresh_token',
                'scope' => 'openid profile email offline_access User.Read Calendars.ReadWrite',
            ]);

        return $this->tokenResponse($response->status(), $response->json(), 'token refresh');
    }

    public function pullChanges(CalendarSyncConnection $connection, string $accessToken): array
    {
        $url = $connection->sync_cursor ?: self::API.'/me/calendarView/delta?'.http_build_query([
            'startDateTime' => $connection->sync_window_start->copy()->utc()->toIso8601String(),
            'endDateTime' => $connection->sync_window_end->copy()->utc()->toIso8601String(),
        ], '', '&', PHP_QUERY_RFC3986);
        $events = [];
        $deltaLink = null;
        $pages = 0;

        do {
            $this->assertDeltaUrl($url);
            $response = Http::acceptJson()->withToken($accessToken)->withHeaders(['Prefer' => 'outlook.timezone="UTC", IdType="ImmutableId"'])
                ->connectTimeout(5)->timeout(20)->withOptions(['allow_redirects' => false])->get($url);
            if (! $response->successful()) {
                throw new ProviderRequestException('Microsoft Calendar', 'read calendar changes', $response->status());
            }
            $data = $response->json();
            if (! is_array($data) || ! is_array($data['value'] ?? null)) {
                throw new ProviderRequestException('Microsoft Calendar', 'read calendar changes');
            }
            foreach ($data['value'] as $event) {
                if (is_array($event)) {
                    $events[] = $this->normalizeEvent($event);
                }
            }
            $url = is_string($data['@odata.nextLink'] ?? null) ? $data['@odata.nextLink'] : null;
            $deltaLink = is_string($data['@odata.deltaLink'] ?? null) ? $data['@odata.deltaLink'] : $deltaLink;
            if (++$pages > 100) {
                throw new ProviderRequestException('Microsoft Calendar', 'read calendar changes');
            }
        } while ($url);

        if (! $deltaLink) {
            throw new ProviderRequestException('Microsoft Calendar', 'read calendar sync cursor');
        }

        return ['events' => $events, 'cursor' => $deltaLink];
    }

    public function createEvent(string $accessToken, array $event): array
    {
        $response = Http::acceptJson()->withToken($accessToken)->withHeaders(['Prefer' => 'outlook.timezone="UTC", IdType="ImmutableId"'])
            ->connectTimeout(5)->timeout(15)->withOptions(['allow_redirects' => false])
            ->post(self::API.'/me/events', $this->eventPayload($event));

        return $this->eventResponse($response->status(), $response->json(), 'create calendar event');
    }

    public function updateEvent(string $accessToken, string $eventId, array $event): array
    {
        $response = Http::acceptJson()->withToken($accessToken)->withHeaders(['Prefer' => 'outlook.timezone="UTC", IdType="ImmutableId"'])
            ->connectTimeout(5)->timeout(15)->withOptions(['allow_redirects' => false])
            ->patch(self::API.'/me/events/'.rawurlencode($eventId), $this->eventPayload($event));
        if ($response->status() === 204) {
            return [...$event, 'id' => $eventId, 'updated_at' => now()->utc()->toDateTimeString(), 'deleted' => false];
        }

        return $this->eventResponse($response->status(), $response->json(), 'update calendar event');
    }

    public function deleteEvent(string $accessToken, string $eventId): void
    {
        $response = Http::withToken($accessToken)->withHeaders(['Prefer' => 'IdType="ImmutableId"'])
            ->connectTimeout(5)->timeout(15)->withOptions(['allow_redirects' => false])
            ->delete(self::API.'/me/events/'.rawurlencode($eventId));
        if (! $response->successful() && $response->status() !== 404) {
            throw new ProviderRequestException('Microsoft Calendar', 'delete calendar event', $response->status());
        }
    }

    private function tokenResponse(int $status, mixed $data, string $operation): array
    {
        if ($status < 200 || $status >= 300 || ! is_array($data) || ! is_string($data['access_token'] ?? null) || $data['access_token'] === '') {
            throw new ProviderRequestException('Microsoft Calendar', $operation, $status);
        }

        return $data;
    }

    private function eventResponse(int $status, mixed $data, string $operation): array
    {
        if ($status < 200 || $status >= 300 || ! is_array($data) || ! is_string($data['id'] ?? null) || $data['id'] === '') {
            throw new ProviderRequestException('Microsoft Calendar', $operation, $status);
        }

        return $this->normalizeEvent($data);
    }

    private function eventPayload(array $event): array
    {
        $start = Carbon::parse($event['starts_at'])->utc();
        $end = Carbon::parse($event['ends_at'])->utc();
        $reminderMinutes = ! empty($event['reminder_at'])
            ? max(0, min(40320, (int) $start->diffInMinutes(Carbon::parse($event['reminder_at']))))
            : null;

        return [
            'subject' => $event['title'],
            'body' => ['contentType' => 'text', 'content' => $event['description'] ?? ''],
            'start' => ['dateTime' => $start->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC'],
            'end' => ['dateTime' => $end->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC'],
            'isAllDay' => (bool) $event['all_day'],
            'isReminderOn' => $reminderMinutes !== null,
            'reminderMinutesBeforeStart' => $reminderMinutes ?? 0,
        ];
    }

    private function normalizeEvent(array $event): array
    {
        $id = $event['id'] ?? null;
        if (! is_string($id) || $id === '') {
            throw new ProviderRequestException('Microsoft Calendar', 'normalize calendar event');
        }
        if (isset($event['@removed']) || ($event['isCancelled'] ?? false)) {
            return ['id' => $id, 'deleted' => true];
        }
        $startValue = data_get($event, 'start.dateTime');
        $endValue = data_get($event, 'end.dateTime');
        if (! is_string($startValue) || ! is_string($endValue)) {
            throw new ProviderRequestException('Microsoft Calendar', 'normalize calendar event');
        }
        $start = Carbon::parse($startValue, 'UTC')->utc();
        $end = Carbon::parse($endValue, 'UTC')->utc();
        $reminder = $event['isReminderOn'] ?? false
            ? (int) ($event['reminderMinutesBeforeStart'] ?? 0)
            : null;

        return [
            'id' => $id,
            'title' => mb_substr((string) ($event['subject'] ?? '(No title)'), 0, 180),
            'description' => mb_substr((string) data_get($event, 'body.content', ''), 0, 4000),
            'starts_at' => $start->toDateTimeString(),
            'ends_at' => $end->toDateTimeString(),
            'all_day' => (bool) ($event['isAllDay'] ?? false),
            'reminder_at' => is_int($reminder) ? $start->copy()->subMinutes($reminder)->toDateTimeString() : null,
            'updated_at' => isset($event['lastModifiedDateTime']) ? Carbon::parse($event['lastModifiedDateTime'])->utc()->toDateTimeString() : null,
            'deleted' => false,
        ];
    }

    private function assertDeltaUrl(string $url): void
    {
        $parts = parse_url($url);
        if (
            is_array($parts)
                && ($parts['scheme'] ?? null) === 'https'
                && ($parts['host'] ?? null) === 'graph.microsoft.com'
                && str_starts_with($parts['path'] ?? '', '/v1.0/me/calendarView/delta')
        ) {
            return;
        }

        throw new ProviderRequestException('Microsoft Calendar', 'validate calendar continuation URL', 502);
    }
}
