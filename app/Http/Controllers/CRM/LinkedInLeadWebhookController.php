<?php

namespace App\Http\Controllers\CRM;

use App\Domain\Administration\Modules;
use App\Domain\CRM\LeadService;
use App\Domain\Social\ProviderLeadCapture;
use App\Http\Controllers\Controller;
use App\Models\LinkedInLeadAppSettings;
use App\Models\LinkedInLeadSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

class LinkedInLeadWebhookController extends Controller
{
    public function verify(Request $request, string $webhookId): JsonResponse
    {
        $settings = LinkedInLeadSettings::query()->where('webhook_id', $webhookId)->firstOrFail();
        abort_unless(is_string($request->query('key')) && hash_equals($settings->webhook_key, $request->query('key')), 403);

        $appSecret = LinkedInLeadAppSettings::query()->find(1)?->app_secret;
        abort_unless(filled($appSecret), 503, 'LinkedIn app signing secret is not configured.');

        $challenge = $request->query('challengeCode');
        abort_unless(is_string($challenge) && $challenge !== '', 400, 'LinkedIn challenge code is missing.');

        return response()->json([
            'challengeCode' => $challenge,
            'challengeResponse' => hash_hmac('sha256', $challenge, $appSecret),
        ]);
    }

    public function receive(
        Request $request,
        string $webhookId,
        LeadService $service,
        Modules $modules,
        ProviderLeadCapture $capture
    ): JsonResponse {
        abort_unless($modules->enabled('crm') && $modules->enabled('social_media'), 404);

        $settings = LinkedInLeadSettings::query()->where('webhook_id', $webhookId)->firstOrFail();
        abort_unless(is_string($request->query('key')) && hash_equals($settings->webhook_key, $request->query('key')), 403);

        $appSecret = LinkedInLeadAppSettings::query()->find(1)?->app_secret;
        abort_unless(filled($appSecret), 503, 'LinkedIn app signing secret is not configured.');

        $signature = $request->header('X-LI-Signature');
        $expected = hash_hmac('sha256', 'hmacsha256='.$request->getContent(), $appSecret);
        abort_unless(is_string($signature) && hash_equals($expected, strtolower($signature)), 403, 'Invalid LinkedIn webhook signature.');
        abort_unless($settings->is_active, 503, 'This LinkedIn Lead Sync connection is disabled in Integration & API Management.');

        $payload = $request->json()->all();
        $notifications = $payload['elements'] ?? $payload['notifications'] ?? [$payload];
        abort_unless(is_array($notifications) && $notifications !== [], 422, 'LinkedIn notification payload is invalid.');

        $organization = $settings->organization()->where('is_active', true)->first();
        abort_unless($organization, 503, 'LinkedIn integration is mapped to an unavailable organization.');

        foreach ($notifications as $notification) {
            $notification = Validator::make($notification, [
                'leadAction' => ['required', 'string', 'in:CREATED,DELETED'],
                'leadGenFormResponse' => ['required', 'string', 'max:500'],
                'occurredAt' => ['required', 'integer'],
                'owner' => ['required', 'array'],
                'owner.sponsoredAccount' => ['required', 'string', 'max:120'],
            ])->validate();
            $ownerUrn = $notification['owner']['sponsoredAccount'] ?? null;
            abort_unless(is_string($ownerUrn) && hash_equals($settings->owner_urn, $ownerUrn), 403, 'LinkedIn notification owner does not match this organization.');

            if ($notification['leadAction'] === 'CREATED') {
                $this->importNotification($notification, $settings, $organization->id, $service, $capture);
            }
        }

        return response()->json(['received' => true]);
    }

    private function importNotification(
        array $notification,
        LinkedInLeadSettings $settings,
        int $organizationId,
        LeadService $service,
        ProviderLeadCapture $capture
    ): void {
        $responseUrn = $notification['leadGenFormResponse'];
        abort_unless(preg_match('/^urn:li:leadGenFormResponse:([A-Za-z0-9-]+)$/D', $responseUrn, $matches) === 1, 422, 'Invalid LinkedIn lead response URN.');
        $leadResponse = Http::acceptJson()
            ->withToken($settings->access_token)
            ->withHeaders([
                'Linkedin-Version' => '202611',
                'X-Restli-Protocol-Version' => '2.0.0',
            ])
            ->connectTimeout(3)
            ->timeout(10)
            ->get('https://api.linkedin.com/rest/leadFormResponses/'.rawurlencode($matches[1]))
            ->throw()
            ->json();

        abort_unless(is_array($leadResponse), 502, 'LinkedIn returned an invalid lead response.');
        if (($leadResponse['testLead'] ?? false) === true) {
            return;
        }

        $formQuestions = $this->formQuestions($leadResponse, $settings);
        $fields = $this->answerFields($leadResponse, $formQuestions);
        $fullName = trim((string) ($fields['full_name'] ?? $fields['name'] ?? ''));
        $nameParts = $fullName !== '' ? (preg_split('/\s+/', $fullName, 2) ?: []) : [];
        $firstName = trim((string) ($fields['first_name'] ?? $nameParts[0] ?? ''));
        $lastName = trim((string) ($fields['last_name'] ?? $nameParts[1] ?? ''));

        $data = Validator::make([
            'first_name' => $firstName !== '' ? $firstName : 'LinkedIn',
            'last_name' => $lastName !== '' ? $lastName : ($firstName === '' ? 'Lead' : ''),
            'email' => $fields['email'] ?? $fields['work_email'] ?? null,
            'phone' => $fields['phone_number'] ?? $fields['work_phone_number'] ?? null,
            'company_name' => $fields['company_name'] ?? null,
        ], [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'company_name' => ['nullable', 'string', 'max:255'],
        ])->validate();

        abort_unless(filled($data['email']) || filled($data['phone']), 422, 'LinkedIn lead must include an email address or phone number.');

        $capture->capture(
            $organizationId,
            'linkedin:'.substr(hash('sha256', $responseUrn.'|'.$notification['occurredAt']), 0, 64),
            $data,
            'linkedin',
            'LinkedIn Lead Gen (account: '.$settings->owner_urn.$this->sourceDetails($leadResponse).')',
            $service
        );
    }

    private function sourceDetails(array $leadResponse): string
    {
        $details = array_filter([
            'campaign' => $leadResponse['leadMetadataInfo']['sponsoredLeadMetadataInfo']['campaign']['name']
                ?? $leadResponse['leadMetadata']['sponsoredLeadMetadata']['campaign']
                ?? null,
            'form' => $leadResponse['versionedLeadGenFormUrn'] ?? null,
        ], fn ($value) => is_scalar($value) && (string) $value !== '');

        return $details ? ', '.collect($details)->map(fn ($value, $key) => $key.': '.$value)->implode(', ') : '';
    }

    private function formQuestions(array $leadResponse, LinkedInLeadSettings $settings): array
    {
        $versionedForm = $leadResponse['versionedLeadGenFormUrn'] ?? null;
        if (! is_string($versionedForm)
            || preg_match('/urn:li:leadGenForm:(\d+),\d+/', $versionedForm, $matches) !== 1) {
            return [];
        }

        $form = Http::acceptJson()
            ->withToken($settings->access_token)
            ->withHeaders([
                'Linkedin-Version' => '202611',
                'X-Restli-Protocol-Version' => '2.0.0',
            ])
            ->connectTimeout(3)
            ->timeout(10)
            ->get('https://api.linkedin.com/rest/leadForms/'.$matches[1])
            ->throw()
            ->json();

        $questions = $form['content']['questions'] ?? [];

        return is_array($questions) ? $questions : [];
    }

    private function answerFields(array $leadResponse, array $questions): array
    {
        $questionMap = collect($questions)->keyBy(fn ($question) => (string) ($question['questionId'] ?? ''));
        $fields = [];

        foreach (($leadResponse['formResponse']['answers'] ?? []) as $answer) {
            if (! is_array($answer)) {
                continue;
            }

            $question = $questionMap->get((string) ($answer['questionId'] ?? ''));
            $fieldName = $question['predefinedField'] ?? $answer['name'] ?? $question['name'] ?? '';
            $fieldName = trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower((string) $fieldName)), '_');
            $details = $answer['answerDetails'] ?? $answer['accepted'] ?? [];
            $value = $details['textQuestionAnswer']['answer'] ?? null;

            if ($fieldName !== '' && is_scalar($value) && trim((string) $value) !== '') {
                $fields[$fieldName] = trim((string) $value);
            }
        }

        return $fields;
    }
}
