<?php

namespace App\Http\Controllers;

use App\Domain\Integrations\CalendarProviderFactory;
use App\Domain\Integrations\ExternalCalendarSync;
use App\Domain\Integrations\ProviderRequestException;
use App\Models\CalendarSyncAppSetting;
use App\Models\CalendarSyncConnection;
use App\Models\Organization;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class CalendarSyncController extends Controller
{
    public function connect(Request $request, string $provider, CalendarProviderFactory $providers): RedirectResponse
    {
        $organization = $this->organization($request);
        $settings = CalendarSyncAppSetting::query()->where('provider', $provider)->first();
        abort_unless($settings && filled($settings->client_id) && filled($settings->client_secret), 422, 'This calendar provider has not been configured by an administrator.');

        $state = Str::random(48);
        $verifier = Str::random(64);
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
        $request->session()->put('calendar_sync.oauth.'.$provider, [
            'state' => $state,
            'verifier' => $verifier,
            'user_id' => (int) $request->user()->id,
            'organization_id' => (int) $organization->id,
            'month' => $request->query('month'),
        ]);
        $redirectUri = route('workspace.calendar.callback', $provider);

        return redirect()->away($providers->make($provider)->authorizationUrl($settings, $state, $challenge, $redirectUri));
    }

    public function callback(Request $request, string $provider, CalendarProviderFactory $providers): RedirectResponse
    {
        $data = $request->validate([
            'state' => ['required', 'string', 'max:128'],
            'code' => ['nullable', 'string', 'max:2048'],
            'error' => ['nullable', 'string', 'max:100'],
        ]);
        $oauthState = $request->session()->pull('calendar_sync.oauth.'.$provider);
        abort_unless(
            is_array($oauthState)
                && is_string($oauthState['state'] ?? null)
                && hash_equals($oauthState['state'], $data['state'])
                && (int) ($oauthState['organization_id'] ?? 0) === (int) $request->user()->active_organization_id
                && (int) ($oauthState['user_id'] ?? 0) === (int) $request->user()->id
                && is_string($oauthState['verifier'] ?? null),
            403,
            'The calendar authorization state is invalid or expired.'
        );
        if (filled($data['error'] ?? null) || blank($data['code'] ?? null)) {
            return $this->calendarRedirect($oauthState)->with('warning', 'Calendar access was not granted.');
        }

        $settings = CalendarSyncAppSetting::query()->where('provider', $provider)->firstOrFail();
        $adapter = $providers->make($provider);
        $redirectUri = route('workspace.calendar.callback', $provider);
        try {
            $tokens = $adapter->exchangeAuthorizationCode($settings, $data['code'], $oauthState['verifier'], $redirectUri);
            $account = $adapter->identifyAccount($tokens['access_token']);
        } catch (ConnectionException|ProviderRequestException $exception) {
            return $this->providerFailure($request, $provider, 'authorization', $exception, $oauthState);
        }

        $connection = CalendarSyncConnection::query()
            ->where('organization_id', $oauthState['organization_id'])
            ->where('user_id', $request->user()->id)
            ->where('provider', $provider)
            ->first();
        if ($connection && $connection->provider_account_id !== $account['id']) {
            return $this->calendarRedirect($oauthState)->withErrors([
                'calendar_sync' => 'Disconnect the currently linked account before connecting a different account.',
            ]);
        }

        $refreshToken = $tokens['refresh_token'] ?? $connection?->refresh_token;
        if (! is_string($refreshToken) || $refreshToken === '') {
            return $this->calendarRedirect($oauthState)->withErrors([
                'calendar_sync' => 'The provider did not return an offline refresh token. Disconnect and reconnect, approving ongoing access.',
            ]);
        }

        $connection ??= new CalendarSyncConnection([
            'organization_id' => $oauthState['organization_id'],
            'user_id' => $request->user()->id,
            'provider' => $provider,
        ]);
        $connection->forceFill([
            'provider_account_id' => $account['id'],
            'account_email' => is_string($account['email'] ?? null) ? $account['email'] : null,
            'access_token' => $tokens['access_token'],
            'refresh_token' => $refreshToken,
            'token_expires_at' => now()->addSeconds(max(60, (int) ($tokens['expires_in'] ?? 3600))),
            'connected_at' => now(),
        ])->save();
        Log::channel('integrations')->notice('External calendar account connected.', [
            'provider' => $provider,
            'organization_id' => $connection->organization_id,
            'user_id' => $connection->user_id,
        ]);

        return $this->calendarRedirect($oauthState)->with('success', 'Calendar account connected. Use Sync now to start syncing events.');
    }

    public function sync(Request $request, int $connection, ExternalCalendarSync $sync): RedirectResponse
    {
        $organization = $this->organization($request);
        $connection = CalendarSyncConnection::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $request->user()->id)
            ->findOrFail($connection);

        try {
            $count = $sync->sync($connection);
        } catch (LockTimeoutException) {
            return back()->withErrors(['calendar_sync' => 'A sync is already running for this account. Wait a moment and try again.']);
        } catch (ConnectionException|ProviderRequestException $exception) {
            return $this->providerFailure($request, $connection->provider, 'sync', $exception);
        }

        return back()->with('success', 'Calendar sync completed. '.$count.' provider event change(s) checked.');
    }

    public function disconnect(Request $request, int $connection): RedirectResponse
    {
        $organization = $this->organization($request);
        $connection = CalendarSyncConnection::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $request->user()->id)
            ->findOrFail($connection);
        $provider = $connection->provider;
        $connection->delete();
        Log::channel('integrations')->notice('External calendar account disconnected.', [
            'provider' => $provider,
            'organization_id' => $organization->id,
            'user_id' => $request->user()->id,
        ]);

        return back()->with('success', 'Calendar disconnected. Existing ERP calendar entries were kept.');
    }

    private function organization(Request $request): Organization
    {
        $organization = $request->user()->activeOrganization;
        abort_unless($organization && $request->user()->canAccessOrganization((int) $organization->id), 403, 'Choose an active workspace first.');

        return $organization;
    }

    private function calendarRedirect(array $oauthState): RedirectResponse
    {
        $month = $oauthState['month'] ?? null;

        return to_route('workspace.calendar.index', is_string($month) ? ['month' => $month] : []);
    }

    private function providerFailure(
        Request $request,
        string $provider,
        string $operation,
        ConnectionException|ProviderRequestException $exception,
        ?array $oauthState = null
    ): RedirectResponse {
        $correlationId = (string) Str::uuid();
        Log::channel('integrations')->warning('External calendar request failed.', [
            'provider' => $provider,
            'operation' => $operation,
            'organization_id' => $request->user()->active_organization_id,
            'user_id' => $request->user()->id,
            'http_status' => $exception instanceof ProviderRequestException ? $exception->httpStatus : null,
            'correlation_id' => $correlationId,
            'exception' => $exception::class,
        ]);
        $response = $oauthState ? $this->calendarRedirect($oauthState) : back();

        return $response->withErrors([
            'calendar_sync' => 'The calendar provider could not complete the '.$operation.'. Check the provider app permissions and try again. Reference: '.$correlationId,
        ]);
    }
}
