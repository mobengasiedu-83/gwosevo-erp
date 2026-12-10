<?php

namespace App\Domain\Integrations;

use App\Models\GoogleAnalyticsAppSettings;
use App\Models\GoogleAnalyticsConnection;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One Google access token per mapped property, refreshed under a lock.
 *
 * Google's refresh token does not expire, but its access token does, so every read needs a current
 * one. Refreshing per request would spend a token request for every block of every report; refreshing
 * without a lock would let two workers race and invalidate each other's answer. The token is therefore
 * cached (encrypted) until shortly before Google says it expires, and only one process refreshes at a
 * time. A refresh response that omits the refresh token keeps the stored one, and an `invalid_grant`
 * answer pauses the property and asks for a reconnect instead of retrying forever.
 */
class RefreshTokenService
{
    private const TOKEN_ENDPOINT = 'https://oauth2.googleapis.com/token';

    private const CACHE_PREFIX = 'ga4:access-token:';

    private const LOCK_PREFIX = 'ga4:token-refresh:';

    private const LOCK_SECONDS = 20;

    /** Google defaults an access token to one hour; keep a minute of margin. */
    private const DEFAULT_LIFETIME = 3600;

    public function accessToken(GoogleAnalyticsAppSettings $settings, GoogleAnalyticsConnection $connection): string
    {
        if (blank($connection->refresh_token)) {
            throw new ProviderRequestException('Google Analytics', 'token refresh (no Google account is connected)');
        }

        $cached = $this->cached($connection);
        if ($cached !== null) {
            return $cached;
        }

        $lock = Cache::lock(self::LOCK_PREFIX.(int) $connection->id, self::LOCK_SECONDS);

        try {
            $lock->block(15);
        } catch (LockTimeoutException) {
            // Another worker is refreshing right now; its answer is about to be cached.
            return $this->cached($connection)
                ?? throw new ProviderRequestException('Google Analytics', 'token refresh (another refresh is still running)');
        }

        try {
            $cached = $this->cached($connection);
            if ($cached !== null) {
                return $cached;
            }

            return $this->refresh($settings, $connection);
        } finally {
            $lock->release();
        }
    }

    /** Drop a cached token, so the next read refreshes instead of reusing a revoked one. */
    public function forget(int $connectionId): void
    {
        Cache::forget(self::CACHE_PREFIX.$connectionId);
    }

    private function cached(GoogleAnalyticsConnection $connection): ?string
    {
        $stored = Cache::get(self::CACHE_PREFIX.(int) $connection->id);
        if (! is_string($stored) || $stored === '') {
            return null;
        }

        try {
            $token = Crypt::decryptString($stored);
        } catch (Throwable) {
            Cache::forget(self::CACHE_PREFIX.(int) $connection->id);

            return null;
        }

        return $token === '' ? null : $token;
    }

    private function refresh(GoogleAnalyticsAppSettings $settings, GoogleAnalyticsConnection $connection): string
    {
        try {
            $response = Http::asForm()
                ->connectTimeout(5)
                ->timeout(15)
                ->withOptions(['allow_redirects' => false])
                ->post(self::TOKEN_ENDPOINT, [
                    'client_id' => $settings->client_id,
                    'client_secret' => $settings->client_secret,
                    'refresh_token' => $connection->refresh_token,
                    'grant_type' => 'refresh_token',
                ]);
        } catch (ConnectionException) {
            throw new ProviderRequestException('Google Analytics', 'token refresh');
        }

        $body = $response->json();
        $body = is_array($body) ? $body : [];
        $errorCode = filled($body['error'] ?? null) ? mb_substr((string) $body['error'], 0, 40) : null;

        if ($response->failed()) {
            if ($errorCode === 'invalid_grant') {
                $this->requireReconnect($connection, 'Google rejected the stored authorisation (invalid_grant). Reconnect the Google account for this property.');
            }

            throw new ProviderRequestException(
                'Google Analytics',
                'token refresh'.($errorCode === null ? '' : ' ('.$errorCode.')'),
                $response->status(),
                $this->retryAfter($response->header('Retry-After')),
                $errorCode
            );
        }

        $token = $body['access_token'] ?? null;
        if (! is_string($token) || $token === '') {
            throw new ProviderRequestException('Google Analytics', 'token refresh');
        }

        $lifetime = max(120, min(3600, (int) ($body['expires_in'] ?? self::DEFAULT_LIFETIME)));
        Cache::put(self::CACHE_PREFIX.(int) $connection->id, Crypt::encryptString($token), $lifetime - 60);

        $updates = ['token_state' => 'ok', 'token_checked_at' => now(), 'sync_paused_at' => null];
        // Google may rotate the refresh token; when the answer omits it the stored one stays valid.
        if (filled($body['refresh_token'] ?? null)) {
            $updates['refresh_token'] = (string) $body['refresh_token'];
        }
        $connection->forceFill($updates)->save();

        return $token;
    }

    /**
     * Pause this property until somebody reconnects the Google account.
     *
     * The previous figures stay where they are: pausing stops new reads, it never deletes stored data.
     */
    private function requireReconnect(GoogleAnalyticsConnection $connection, string $message): void
    {
        $connection->forceFill([
            'token_state' => 'reconnect_required',
            'token_checked_at' => now(),
            'sync_paused_at' => now(),
            'validation_status' => 'reconnect',
            'validation_message' => mb_substr($message, 0, 255),
            'last_error' => mb_substr($message, 0, 255),
        ])->save();

        $this->forget((int) $connection->id);

        Log::channel('integrations')->alert('Google Analytics authorisation must be reconnected.', [
            'organization_id' => (int) $connection->organization_id,
            'property_id' => (string) $connection->property_id,
            'error_code' => 'invalid_grant',
        ]);
    }

    /** A numeric or HTTP-date Retry-After header, in whole seconds. */
    private function retryAfter(?string $header): ?int
    {
        $header = trim((string) $header);
        if ($header === '') {
            return null;
        }

        if (ctype_digit($header)) {
            return (int) $header;
        }

        $timestamp = strtotime($header);

        return $timestamp === false ? null : max(0, $timestamp - time());
    }
}
