<?php

namespace App\Http\Controllers\CRM;

use App\Domain\Administration\Modules;
use App\Domain\CRM\LeadService;
use App\Domain\Social\ProviderLeadCapture;
use App\Http\Controllers\Controller;
use App\Models\SnapchatLeadSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SnapchatLeadWebhookController extends Controller
{
    public function receive(
        Request $request,
        string $webhookId,
        LeadService $service,
        Modules $modules,
        ProviderLeadCapture $capture
    ): JsonResponse {
        abort_unless($modules->enabled('crm') && $modules->enabled('social_media'), 404);

        $settings = SnapchatLeadSettings::query()->where('webhook_id', $webhookId)->firstOrFail();
        abort_unless($settings->is_active, 503, 'This Snapchat lead form connection is disabled in Integration & API Management.');
        abort_unless(filled($settings->integration_id) && filled($settings->webhook_secret), 503, 'Snapchat webhook integration is not configured.');

        $timestamp = $request->header('t');
        $signature = $request->header('Signature');
        abort_unless(is_string($timestamp) && $timestamp !== '' && is_string($signature), 403, 'Snapchat signature headers are missing.');

        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $settings->webhook_secret);
        abort_unless(hash_equals($expected, strtolower($signature)), 403, 'Invalid Snapchat webhook signature.');

        $payload = Validator::make($request->json()->all(), [
            'lead_id' => ['required', 'string', 'max:100'],
            'form_id' => ['required', 'string', 'max:64'],
            'ad_account_id' => ['required', 'string', 'max:64'],
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone_number' => ['nullable', 'string', 'max:50'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'campaign_id' => ['nullable', 'string', 'max:100'],
            'campaign_name' => ['nullable', 'string', 'max:255'],
            'ad_id' => ['nullable', 'string', 'max:100'],
            'ad_name' => ['nullable', 'string', 'max:255'],
        ])->validate();

        abort_unless($payload['form_id'] === $settings->form_id && $payload['ad_account_id'] === $settings->ad_account_id, 403, 'Snapchat event does not match the configured form.');

        $data = Validator::make([
            'first_name' => filled($payload['first_name'] ?? null) ? $payload['first_name'] : 'Snapchat',
            'last_name' => filled($payload['last_name'] ?? null) ? $payload['last_name'] : 'Lead',
            'email' => $payload['email'] ?? null,
            'phone' => $payload['phone_number'] ?? null,
            'company_name' => $payload['company_name'] ?? null,
        ], [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'company_name' => ['nullable', 'string', 'max:255'],
        ])->validate();

        abort_unless(filled($data['email']) || filled($data['phone']), 422, 'Snapchat lead must include an email address or phone number.');

        $organization = $settings->organization()->where('is_active', true)->first();
        abort_unless($organization, 503, 'Snapchat integration is mapped to an unavailable organization.');

        $details = array_filter([
            'form' => $settings->form_name,
            'campaign' => $payload['campaign_name'] ?? $payload['campaign_id'] ?? null,
            'ad' => $payload['ad_name'] ?? $payload['ad_id'] ?? null,
        ], fn ($value) => is_scalar($value) && (string) $value !== '');

        $capture->capture(
            $organization->id,
            'snapchat:'.$payload['lead_id'],
            $data,
            'snapchat',
            'Snapchat Lead Ads ('.collect($details)->map(fn ($value, $key) => $key.': '.$value)->implode(', ').')',
            $service
        );

        return response()->json(['received' => true]);
    }
}
