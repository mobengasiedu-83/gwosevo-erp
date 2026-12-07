<?php

namespace App\Domain\Integrations;

use App\Domain\CRM\LeadService;
use App\Domain\Social\ProviderLeadCapture;
use App\Models\HubSpotAppSettings;
use App\Models\HubSpotConnection;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class HubSpotContactImporter
{
    private const PAGE_SIZE = 100;

    private const MAX_PAGES_PER_IMPORT = 5;

    public function import(
        HubSpotAppSettings $appSettings,
        HubSpotConnection $connection,
        User $actor,
        LeadService $leadService,
        ProviderLeadCapture $capture,
        bool $restart = false
    ): array {
        if (! preg_match('/^\d{1,32}$/D', (string) $connection->portal_id)) {
            throw new ProviderRequestException('HubSpot', 'account identity');
        }

        $tokenResponse = Http::asForm()
            ->connectTimeout(5)
            ->timeout(15)
            ->withOptions(['allow_redirects' => false])
            ->post('https://api.hubapi.com/oauth/v3/token', [
                'client_id' => $appSettings->client_id,
                'client_secret' => $appSettings->client_secret,
                'grant_type' => 'refresh_token',
                'refresh_token' => $connection->refresh_token,
            ]);

        if (! $tokenResponse->successful()) {
            throw new ProviderRequestException('HubSpot', 'token refresh', $tokenResponse->status());
        }
        if (! is_string($tokenResponse->json('access_token')) || $tokenResponse->json('access_token') === '') {
            throw new ProviderRequestException('HubSpot', 'token refresh');
        }

        $accessToken = $tokenResponse->json('access_token');
        $cursor = $restart ? null : $connection->next_after;
        $imported = 0;
        $skipped = 0;
        $pagesProcessed = 0;
        $moreAvailable = false;

        for ($page = 0; $page < self::MAX_PAGES_PER_IMPORT; $page++) {
            $parameters = [
                'limit' => self::PAGE_SIZE,
                'properties' => 'email,firstname,lastname,phone,company',
            ];
            if ($cursor !== null) {
                $parameters['after'] = $cursor;
            }

            $response = Http::acceptJson()
                ->withToken($accessToken)
                ->connectTimeout(5)
                ->timeout(15)
                ->withOptions(['allow_redirects' => false])
                ->get('https://api.hubapi.com/crm/v3/objects/contacts', $parameters);

            if (! $response->successful()) {
                throw new ProviderRequestException('HubSpot', 'contact import', $response->status());
            }
            if (! is_array($response->json('results'))) {
                throw new ProviderRequestException('HubSpot', 'contact import');
            }

            $payload = $response->json();
            $pagesProcessed++;

            foreach ($payload['results'] as $contact) {
                if (! is_array($contact)) {
                    $skipped++;

                    continue;
                }

                $contactId = is_scalar($contact['id'] ?? null) ? (string) $contact['id'] : '';
                if (! preg_match('/^\d{1,32}$/D', $contactId)) {
                    $skipped++;

                    continue;
                }

                $captureKey = 'hubspot:'.$connection->portal_id.':'.$contactId;
                if (DB::table('lead_capture_keys')->where('organization_id', $connection->organization_id)->where('key', $captureKey)->exists()) {
                    $skipped++;

                    continue;
                }

                $properties = is_array($contact['properties'] ?? null) ? $contact['properties'] : [];
                $email = $this->property($properties, 'email');
                $email = filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
                $phone = $this->property($properties, 'phone');
                if (! $email && ! $phone) {
                    $skipped++;

                    continue;
                }

                $firstName = $this->property($properties, 'firstname');
                $lastName = $this->property($properties, 'lastname');
                $data = [
                    'first_name' => $firstName ?: 'HubSpot',
                    'last_name' => $lastName ?: 'Contact',
                    'email' => $email,
                    'phone' => $phone ?: null,
                    'company_name' => $this->property($properties, 'company') ?: null,
                    'interests' => null,
                    'custom_values' => [],
                ];

                try {
                    $capture->capture(
                        (int) $connection->organization_id,
                        $captureKey,
                        $data,
                        'hubspot',
                        'HubSpot contact '.$contactId,
                        $leadService,
                        $actor
                    );
                    $imported++;
                } catch (HttpExceptionInterface $exception) {
                    if ($exception->getStatusCode() !== 409) {
                        throw $exception;
                    }
                    $skipped++;
                }
            }

            $nextCursor = data_get($payload, 'paging.next.after');
            $cursor = is_scalar($nextCursor) && (string) $nextCursor !== '' ? (string) $nextCursor : null;
            $moreAvailable = $cursor !== null;
            $connection->forceFill([
                'next_after' => $cursor,
                'import_complete' => ! $moreAvailable,
                'last_imported_at' => now(),
            ])->save();

            if (! $moreAvailable) {
                break;
            }
        }

        return [
            'imported' => $imported,
            'skipped' => $skipped,
            'pages_processed' => $pagesProcessed,
            'more_available' => $moreAvailable,
        ];
    }

    private function property(array $properties, string $key): string
    {
        $value = $properties[$key] ?? null;

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
