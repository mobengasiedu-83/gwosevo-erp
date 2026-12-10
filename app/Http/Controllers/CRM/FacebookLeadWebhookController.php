<?php

namespace App\Http\Controllers\CRM;

use App\Domain\Administration\Modules;
use App\Domain\CRM\LeadService;
use App\Domain\Marketing\TouchCaptureService;
use App\Domain\Social\MetaWebhookVerifier;
use App\Http\Controllers\Controller;
use App\Models\FacebookLeadPage;
use App\Models\FacebookLeadSettings;
use App\Models\Lead;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

class FacebookLeadWebhookController extends Controller
{
    public function verify(Request $request, MetaWebhookVerifier $verifier): Response
    {
        $settings = FacebookLeadSettings::query()->find(1);
        return $verifier->verifyChallenge($request, $settings?->webhook_verify_token);
    }

    public function receive(Request $request, LeadService $service, Modules $modules, MetaWebhookVerifier $verifier): JsonResponse
    {
        abort_unless($modules->enabled('crm') && $modules->enabled('social_media'), 404);

        $settings = FacebookLeadSettings::query()->find(1);
        $verifier->verifySignature($request, $settings?->app_secret);

        $payload = Validator::make($request->json()->all(), [
            'object' => ['required', 'in:page'],
            'entry' => ['required', 'array', 'min:1'],
            'entry.*.id' => ['required', 'string', 'max:64'],
            'entry.*.changes' => ['required', 'array'],
            'entry.*.changes.*.field' => ['required', 'string', 'max:100'],
            'entry.*.changes.*.value' => ['required', 'array'],
        ])->validate();

        foreach ($payload['entry'] as $entry) {
            foreach ($entry['changes'] as $change) {
                if ($change['field'] !== 'leadgen') {
                    continue;
                }

                $pageId = (string) ($change['value']['page_id'] ?? $entry['id']);
                $leadId = (string) ($change['value']['leadgen_id'] ?? '');
                abort_unless(preg_match('/^\d+$/D', $pageId) === 1 && preg_match('/^\d+$/D', $leadId) === 1, 422, 'Invalid Facebook lead event.');

                $page = FacebookLeadPage::query()->where('page_id', $pageId)->first();
                abort_unless($page, 503, 'Facebook Page is not mapped to an ERP organization.');
                abort_unless($page->is_active, 503, 'This Facebook Page connection is disabled in Integration & API Management.');
                abort_unless(filled($page->access_token), 503, 'Facebook Page access is not configured.');

                $organization = $page->organization()->where('is_active', true)->first();
                abort_unless($organization, 503, 'Facebook Page is mapped to an unavailable ERP organization.');

                $this->importLead(
                    $leadId,
                    $page,
                    $settings,
                    $organization,
                    $service
                );
            }
        }

        return response()->json(['received' => true]);
    }

    private function importLead(
        string $leadId,
        FacebookLeadPage $page,
        FacebookLeadSettings $settings,
        Organization $organization,
        LeadService $service
    ): Lead {
        $key = 'facebook:'.$page->page_id.':'.$leadId;
        abort_unless(strlen($key) <= 128, 422, 'Facebook lead identifier is too long.');

        $existing = DB::table('lead_capture_keys')
            ->where('organization_id', $organization->id)
            ->where('key', $key)
            ->value('lead_id');
        if ($existing) {
            return Lead::findOrFail($existing);
        }

        $version = (string) $settings->graph_api_version;
        abort_unless(preg_match('/^v\d+\.\d+$/D', $version) === 1, 503, 'Facebook Graph API version is invalid.');

        $leadData = Http::acceptJson()
            ->withToken($page->access_token)
            ->connectTimeout(3)
            ->timeout(10)
            ->get("https://graph.facebook.com/{$version}/{$leadId}", [
                'fields' => 'id,created_time,field_data,form_id,campaign_id,ad_id',
            ])
            ->throw()
            ->json();

        abort_unless(is_array($leadData) && is_array($leadData['field_data'] ?? null), 502, 'Facebook returned an invalid lead record.');

        $fields = $this->normalizeFields($leadData['field_data']);
        $fullName = trim((string) ($fields['full_name'] ?? $fields['name'] ?? ''));
        $firstName = trim((string) ($fields['first_name'] ?? ''));
        $lastName = trim((string) ($fields['last_name'] ?? ''));
        if ($fullName !== '' && ($firstName === '' || $lastName === '')) {
            $parts = preg_split('/\s+/', $fullName, 2) ?: [];
            $firstName = $firstName ?: (string) ($parts[0] ?? '');
            $lastName = $lastName ?: (string) ($parts[1] ?? '');
        }

        $data = Validator::make([
            'first_name' => $firstName !== '' ? $firstName : 'Facebook',
            'last_name' => $lastName !== '' ? $lastName : ($firstName === '' ? 'Lead' : ''),
            'email' => $fields['email'] ?? null,
            'phone' => $fields['phone_number'] ?? $fields['phone'] ?? $fields['mobile_phone'] ?? null,
            'company_name' => $fields['company_name'] ?? $fields['company'] ?? null,
            'industry' => $fields['industry'] ?? null,
        ], [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'industry' => ['nullable', 'string', 'max:255'],
        ])->validate();

        abort_unless(filled($data['email']) || filled($data['phone']), 422, 'Facebook lead must include an email address or phone number.');

        $details = array_filter([
            'form' => $leadData['form_id'] ?? null,
            'campaign' => $leadData['campaign_id'] ?? null,
            'ad' => $leadData['ad_id'] ?? null,
        ], fn ($value) => is_scalar($value) && (string) $value !== '');
        $sourceDetail = 'Facebook Lead Ads'.($details ? ' ('.collect($details)->map(fn ($value, $key) => $key.': '.$value)->implode(', ').')' : '');

        // A Meta lead-form submission is the arrival evidence: the campaign and ad identifiers Meta
        // returns are long numeric codes, which the capture service never stores because a long digit
        // run may be a phone number. The provider event key still makes the touch unique and replayed
        // webhooks write one row.
        $touches = app(TouchCaptureService::class)->fromProvider('facebook_lead_ads', [
            'source' => 'meta',
            'medium' => 'lead_ads',
            'event_key' => $key,
            'occurred_at' => $leadData['created_time'] ?? null,
        ]);

        return DB::transaction(function () use ($organization, $key, $data, $sourceDetail, $service, $touches) {
            $payloadHash = hash('sha256', json_encode(
                ['source' => 'facebook', 'data' => $data, 'source_detail' => $sourceDetail],
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            ));

            DB::table('lead_capture_keys')->insertOrIgnore([
                'organization_id' => $organization->id,
                'key' => $key,
                'payload_hash' => $payloadHash,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $saved = DB::table('lead_capture_keys')
                ->where('organization_id', $organization->id)
                ->where('key', $key)
                ->lockForUpdate()
                ->first();

            abort_unless($saved && hash_equals($saved->payload_hash, $payloadHash), 409, 'Facebook lead event conflicts with an existing capture.');
            if ($saved->lead_id) {
                return Lead::findOrFail($saved->lead_id);
            }

            $lead = $service->create([
                ...$data,
                'organization_id' => $organization->id,
                'source' => 'social',
                'source_detail' => $sourceDetail,
            ], null, $touches);

            DB::table('lead_capture_keys')->where('id', $saved->id)->update([
                'lead_id' => $lead->id,
                'updated_at' => now(),
            ]);

            return $lead;
        });
    }

    private function normalizeFields(array $fieldData): array
    {
        $fields = [];
        foreach ($fieldData as $field) {
            if (! is_array($field) || ! is_string($field['name'] ?? null) || ! is_array($field['values'] ?? null)) {
                continue;
            }

            $name = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower($field['name'])), '_');
            $value = $field['values'][0] ?? null;
            if ($name !== '' && is_scalar($value) && trim((string) $value) !== '') {
                $fields[$name] = trim((string) $value);
            }
        }

        return $fields;
    }
}
