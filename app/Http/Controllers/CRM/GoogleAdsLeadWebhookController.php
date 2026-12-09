<?php

namespace App\Http\Controllers\CRM;

use App\Domain\Administration\Modules;
use App\Domain\CRM\LeadService;
use App\Http\Controllers\Controller;
use App\Models\GoogleAdsLeadSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class GoogleAdsLeadWebhookController extends Controller
{
    public function receive(Request $request, string $webhookId, LeadService $service, Modules $modules): JsonResponse
    {
        abort_unless($modules->enabled('crm') && $modules->enabled('social_media'), 404);

        $settings = GoogleAdsLeadSettings::query()->where('webhook_id', $webhookId)->firstOrFail();
        abort_unless($settings->is_active, 503, 'This Google Ads lead-form connection is disabled in Integration & API Management.');
        $payload = $request->json()->all();
        $googleKey = $payload['google_key'] ?? null;
        abort_unless(is_string($googleKey) && hash_equals($settings->webhook_key, $googleKey), 403, 'Invalid Google Ads webhook key.');

        if (($payload['is_test'] ?? false) === true) {
            return response()->json(new \stdClass);
        }

        foreach (['lead_id', 'form_id', 'campaign_id', 'adgroup_id', 'creative_id', 'asset_group_id'] as $identifier) {
            if (is_int($payload[$identifier] ?? null)) {
                $payload[$identifier] = (string) $payload[$identifier];
            }
        }

        $validated = Validator::make($payload, [
            'lead_id' => ['required', 'string', 'max:128'],
            'user_column_data' => ['required', 'array', 'max:100'],
            'user_column_data.*' => ['array'],
            'user_column_data.*.column_id' => ['nullable', 'string', 'max:100'],
            'user_column_data.*.string_value' => ['nullable', 'string', 'max:1000'],
            'form_id' => ['nullable', 'string', 'max:40'],
            'campaign_id' => ['nullable', 'string', 'max:40'],
            'adgroup_id' => ['nullable', 'string', 'max:40'],
            'creative_id' => ['nullable', 'string', 'max:40'],
            'asset_group_id' => ['nullable', 'string', 'max:40'],
        ])->validate();

        $fields = [];
        foreach ($validated['user_column_data'] as $column) {
            $columnId = strtoupper((string) ($column['column_id'] ?? ''));
            $value = trim((string) ($column['string_value'] ?? ''));
            if ($columnId !== '' && $value !== '') {
                $fields[$columnId] = $value;
            }
        }

        $fullName = trim((string) ($fields['FULL_NAME'] ?? ''));
        $nameParts = $fullName !== '' ? (preg_split('/\s+/', $fullName, 2) ?: []) : [];
        $firstName = trim((string) ($fields['FIRST_NAME'] ?? $nameParts[0] ?? ''));
        $lastName = trim((string) ($fields['LAST_NAME'] ?? $nameParts[1] ?? ''));
        $data = Validator::make([
            'first_name' => $firstName !== '' ? $firstName : 'Google',
            'last_name' => $lastName !== '' ? $lastName : 'Lead',
            'email' => $fields['EMAIL'] ?? $fields['WORK_EMAIL'] ?? null,
            'phone' => $fields['PHONE_NUMBER'] ?? $fields['WORK_PHONE'] ?? null,
            'company_name' => $fields['COMPANY_NAME'] ?? null,
        ], [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'company_name' => ['nullable', 'string', 'max:255'],
        ])->validate();
        abort_unless(filled($data['email']) || filled($data['phone']), 422, 'Google Ads lead must include an email address or phone number.');

        $organization = $settings->organization()->where('is_active', true)->first();
        abort_unless($organization, 503, 'Google Ads webhook is mapped to an unavailable organization.');

        $captureKey = 'google_ads:'.$validated['lead_id'];
        $sourceDetails = array_filter([
            'form' => $validated['form_id'] ?? null,
            'campaign' => $validated['campaign_id'] ?? null,
            'ad group' => $validated['adgroup_id'] ?? null,
            'creative' => $validated['creative_id'] ?? null,
            'asset group' => $validated['asset_group_id'] ?? null,
        ], fn ($value) => is_scalar($value) && (string) $value !== '');
        $sourceDetail = 'Google Ads Lead Form'.($sourceDetails
            ? ' ('.collect($sourceDetails)->map(fn ($value, $key) => $key.': '.$value)->implode(', ').')'
            : '');

        DB::transaction(function () use ($organization, $captureKey, $data, $sourceDetail, $service) {
            $payloadHash = hash('sha256', json_encode(
                ['source' => 'google_ads', 'data' => $data, 'source_detail' => $sourceDetail],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            ));

            DB::table('lead_capture_keys')->insertOrIgnore([
                'organization_id' => $organization->id,
                'key' => $captureKey,
                'payload_hash' => $payloadHash,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $saved = DB::table('lead_capture_keys')
                ->where('organization_id', $organization->id)
                ->where('key', $captureKey)
                ->lockForUpdate()
                ->first();

            abort_unless($saved && hash_equals($saved->payload_hash, $payloadHash), 409, 'Google Ads lead conflicts with an existing capture.');
            if ($saved->lead_id) {
                return;
            }

            $lead = $service->create([
                ...$data,
                'organization_id' => $organization->id,
                'source' => 'google_ads',
                'source_detail' => $sourceDetail,
            ], null);

            DB::table('lead_capture_keys')->where('id', $saved->id)->update([
                'lead_id' => $lead->id,
                'updated_at' => now(),
            ]);
        });

        return response()->json(new \stdClass);
    }
}
