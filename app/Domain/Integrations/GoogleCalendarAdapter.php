<?php

namespace App\Domain\Integrations;

use App\Models\CalendarSyncAppSetting;
use App\Models\CalendarSyncConnection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

class GoogleCalendarAdapter implements CalendarProviderAdapter
{
    private const API = 'https://www.googleapis.com/calendar/v3';

    public function authorizationUrl(CalendarSyncAppSetting $settings, string $state, string $challenge, string $redirectUri): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => $settings->client_id,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile https://www.googleapis.com/auth/calendar.events',
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function exchangeAuthorizationCode(CalendarSyncAppSetting $settings, string $code, string $verifier, string $redirectUri): array
    {
        $response = Http::asForm()->connectTimeout(5)->timeout(15)->withOptions(['allow_redirects' => false])
            ->post('https://oauth2.googleapis.com/token', [
                'client_id' => $settings->client_id,
                'client_secret' => $settings->client_secret,
                'code' => $code,
                'code_verifier' => $verifier,
                'grant_type' => 'authorization_code',
                'redirect_uri' => $redirectUri,
            ]);

        return $this->tokenResponse($response->status(), $response->json(), 'authorization');
    }

    public function identifyAccount(string $accessToken): array
    {
        $response = Http::acceptJson()->withToken($accessToken)->connectTimeout(5)->timeout(10)
            ->withOptions(['allow_redirects' => false])->get('https://openidconnect.googleapis.com/v1/userinfo');
        if (! $response->successful() || ! is_string($response->json('sub')) || $response->json('sub') === '') {
            throw new ProviderRequestException('Google Calendar', 'account lookup', $response->status());
        }

        return ['id' => $response->json('sub'), 'email' => $response->json('email')];
    }

    public function refreshAccessToken(CalendarSyncAppSetting $settings, CalendarSyncConnection $connection): array
    {
        $response = Http::asForm()->connectTimeout(5)->timeout(15)->withOptions(['allow_redirects' => false])
            ->post('https://oauth2.googleapis.com/token', [
                'client_id' => $settings->client_id,
                'client_secret' => $settings->client_secret,
                'refresh_token' => $connection->refresh_token,
                'grant_type' => 'refresh_token',
            ]);

        return $this->tokenResponse($response->status(), $response->json(), 'token refresh');
    }

    public function pullChanges(CalendarSyncConnection $connection, string $accessToken): array
    {
        $events = [];
        $pageToken = null;
        $nextSyncToken = null;
        $pages = 0;
        do {
            $query = ['maxResults' => 2500, 'showDeleted' => 'true', 'singleEvents' => 'false'];
            if ($connection->sync_cursor) {
                $query['syncToken'] = $connection->sync_cursor;
            }
            if ($pageToken) {
                $query['pageToken'] = $pageToken;
            }
            $response = Http::acceptJson()->withToken($accessToken)->connectTimeout(5)->timeout(20)
                ->withOptions(['allow_redirects' => false])
                ->get(self::API.'/calendars/primary/events', $query);
            if (! $response->successful()) {
                throw new ProviderRequestException('Google Calendar', 'read calendar changes', $response->status());
            }
            $data = $response->json();
            if (! is_array($data) || ! is_array($data['items'] ?? null)) {
                throw new ProviderRequestException('Google Calendar', 'read calendar changes');
            }
            foreach ($data['items'] as $event) {
                if (is_array($event)) {
                    $events[] = $this->normalizeEvent($event);
                }
            }
            $pageToken = is_string($data['nextPageToken'] ?? null) ? $data['nextPageToken'] : null;
            $nextSyncToken = is_string($data['nextSyncToken'] ?? null) ? $data['nextSyncToken'] : $nextSyncToken;
            if (++$pages > 100) {
                throw new ProviderRequestException('Google Calendar', 'read calendar changes');
            }
        } while ($pageToken);

        if (! $nextSyncToken) {
            throw new ProviderRequestException('Google Calendar', 'read calendar sync cursor');
        }

        return ['events' => $events, 'cursor' => $nextSyncToken];
    }

    public function createEvent(string $accessToken, array $event): array
    {
        $response = Http::acceptJson()->withToken($accessToken)->connectTimeout(5)->timeout(15)
            ->withOptions(['allow_redirects' => false])
            ->post(self::API.'/calendars/primary/events', $this->eventPayload($event));

        return $this->eventResponse($response->status(), $response->json(), 'create calendar event');
    }

    public function updateEvent(string $accessToken, string $eventId, array $event): array
    {
        $response = Http::acceptJson()->withToken($accessToken)->connectTimeout(5)->timeout(15)
            ->withOptions(['allow_redirects' => false])
            ->patch(self::API.'/calendars/primary/events/'.rawurlencode($eventId), $this->eventPayload($event));

        return $this->eventResponse($response->status(), $response->json(), 'update calendar event');
    }

    public function deleteEvent(string $accessToken, string $eventId): void
    {
        $response = Http::withToken($accessToken)->connectTimeout(5)->timeout(15)
            ->withOptions(['allow_redirects' => false])
            ->delete(self::API.'/calendars/primary/events/'.rawurlencode($eventId));
        if (! $response->successful() && $response->status() !== 404) {
            throw new ProviderRequestException('Google Calendar', 'delete calendar event', $response->status());
        }
    }

    private function tokenResponse(int $status, mixed $data, string $operation): array
    {
        if ($status < 200 || $status >= 300 || ! is_array($data) || ! is_string($data['access_token'] ?? null) || $data['access_token'] === '') {
            throw new ProviderRequestException('Google Calendar', $operation, $status);
        }

        return $data;
    }

    private function eventResponse(int $status, mixed $data, string $operation): array
    {
        if ($status < 200 || $status >= 300 || ! is_array($data) || ! is_string($data['id'] ?? null) || $data['id'] === '') {
            throw new ProviderRequestException('Google Calendar', $operation, $status);
        }

        return $this->normalizeEvent($data);
    }

    private function eventPayload(array $event): array
    {
        $start = Carbon::parse($event['starts_at'])->utc();
        $end = Carbon::parse($event['ends_at'])->utc();
        $payload = [
            'summary' => $event['title'],
            'description' => $event['description'] ?? '',
            'start' => $event['all_day']
                ? ['date' => $start->toDateString()]
                : ['dateTime' => $start->toIso8601String(), 'timeZone' => 'UTC'],
            'end' => $event['all_day']
                ? ['date' => $end->toDateString()]
                : ['dateTime' => $end->toIso8601String(), 'timeZone' => 'UTC'],
            'reminders' => ['useDefault' => false, 'overrides' => []],
        ];
        if (! empty($event['reminder_at'])) {
            $minutes = max(0, min(40320, (int) Carbon::parse($event['starts_at'])->diffInMinutes(Carbon::parse($event['reminder_at']))));
            $payload['reminders']['overrides'][] = ['method' => 'popup', 'minutes' => $minutes];
        }

        return $payload;
    }

    private function normalizeEvent(array $event): array
    {
        $id = $event['id'] ?? null;
        if (! is_string($id) || $id === '') {
            throw new ProviderRequestException('Google Calendar', 'normalize calendar event');
        }
        if (($event['status'] ?? null) === 'cancelled') {
            return ['id' => $id, 'deleted' => true];
        }
        $allDay = is_string(data_get($event, 'start.date'));
        $startValue = data_get($event, $allDay ? 'start.date' : 'start.dateTime');
        $endValue = data_get($event, $allDay ? 'end.date' : 'end.dateTime');
        if (! is_string($startValue) || ! is_string($endValue)) {
            throw new ProviderRequestException('Google Calendar', 'normalize calendar event');
        }
        $start = $allDay ? Carbon::parse($startValue, 'UTC')->startOfDay() : Carbon::parse($startValue)->utc();
        $end = $allDay ? Carbon::parse($endValue, 'UTC')->startOfDay() : Carbon::parse($endValue)->utc();
        $reminder = data_get($event, 'reminders.overrides.0.minutes');

        return [
            'id' => $id,
            'title' => mb_substr((string) ($event['summary'] ?? '(No title)'), 0, 180),
            'description' => mb_substr((string) ($event['description'] ?? ''), 0, 4000),
            'starts_at' => $start->toDateTimeString(),
            'ends_at' => $end->toDateTimeString(),
            'all_day' => $allDay,
            'reminder_at' => is_numeric($reminder) ? $start->copy()->subMinutes((int) $reminder)->toDateTimeString() : null,
            'updated_at' => isset($event['updated']) ? Carbon::parse($event['updated'])->utc()->toDateTimeString() : null,
            'deleted' => false,
        ];
    }
}
