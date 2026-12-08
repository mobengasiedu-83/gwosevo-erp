<?php

namespace App\Domain\Knowledge;

use App\Models\MicrosoftGraphAppSetting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class MicrosoftGraphAppClient
{
    public function request(): PendingRequest
    {
        $settings = MicrosoftGraphAppSetting::query()->first();
        $tenant = $settings?->tenant_id ?: config('knowledge.legacy_graph_tenant_id');
        $client = $settings?->client_id ?: config('knowledge.legacy_graph_client_id');
        $secret = $settings?->client_secret ?: config('knowledge.legacy_graph_client_secret');
        if (! $tenant || ! $client || ! $secret) {
            throw new RuntimeException('Configure the Microsoft Graph app credentials in Integration & API Management.');
        }

        $response = Http::asForm()->timeout(20)->post(
            'https://login.microsoftonline.com/'.rawurlencode($tenant).'/oauth2/v2.0/token',
            [
                'client_id' => $client,
                'client_secret' => $secret,
                'grant_type' => 'client_credentials',
                'scope' => 'https://graph.microsoft.com/.default',
            ],
        );
        if (! $response->successful()) {
            throw new RuntimeException('Microsoft identity returned HTTP '.$response->status().'. Check the app credentials and Graph consent.');
        }

        $token = $response->json('access_token');
        if (! is_string($token) || $token === '') {
            throw new RuntimeException('Microsoft identity did not return an application access token.');
        }

        return Http::withToken($token)->acceptJson()->timeout(30);
    }
}
