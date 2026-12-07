<?php

namespace App\Domain\Integrations;

use App\Models\CalendarSyncAppSetting;
use App\Models\CalendarSyncConnection;

interface CalendarProviderAdapter
{
    public function authorizationUrl(CalendarSyncAppSetting $settings, string $state, string $challenge, string $redirectUri): string;

    public function exchangeAuthorizationCode(CalendarSyncAppSetting $settings, string $code, string $verifier, string $redirectUri): array;

    public function identifyAccount(string $accessToken): array;

    public function refreshAccessToken(CalendarSyncAppSetting $settings, CalendarSyncConnection $connection): array;

    public function pullChanges(CalendarSyncConnection $connection, string $accessToken): array;

    public function createEvent(string $accessToken, array $event): array;

    public function updateEvent(string $accessToken, string $eventId, array $event): array;

    public function deleteEvent(string $accessToken, string $eventId): void;
}
