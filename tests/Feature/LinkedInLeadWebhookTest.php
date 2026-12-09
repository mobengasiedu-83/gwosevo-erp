<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\LinkedInLeadAppSettings;
use App\Models\LinkedInLeadSettings;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LinkedInLeadWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const APP_SECRET = 'linkedin-app-secret-test';

    private Organization $organization;

    private LinkedInLeadSettings $settings;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::create(['name' => 'GWO SEVO', 'code' => 'GWO']);
        LinkedInLeadAppSettings::create(['id' => 1, 'app_secret' => self::APP_SECRET]);
        $this->settings = LinkedInLeadSettings::create([
            'organization_id' => $this->organization->id,
            'access_token' => 'linkedin-access-token-test',
            'owner_urn' => 'urn:li:sponsoredAccount:123456',
            'webhook_id' => '6189a6a9-6d51-49cd-bf06-84261d650801',
            'webhook_key' => 'linkedin-webhook-key-test',
            'subscription_id' => '321',
        ]);
    }

    public function test_linkedin_webhook_challenge_uses_the_app_secret(): void
    {
        $this->get(route('api.webhooks.linkedin.leads.verify', [
            'webhookId' => $this->settings->webhook_id,
            'key' => $this->settings->webhook_key,
            'challengeCode' => 'challenge-code-test',
        ]))->assertOk()->assertExactJson([
            'challengeCode' => 'challenge-code-test',
            'challengeResponse' => hash_hmac('sha256', 'challenge-code-test', self::APP_SECRET),
        ]);
    }

    public function test_signed_linkedin_notification_fetches_and_deduplicates_a_lead_response(): void
    {
        Http::fake([
            'https://api.linkedin.com/rest/leadFormResponses/*' => Http::response([
                'id' => 'response-123',
                'testLead' => false,
                'versionedLeadGenFormUrn' => 'urn:li:versionedLeadGenForm:(urn:li:leadGenForm:456,1)',
                'formResponse' => ['answers' => [
                    ['questionId' => 1, 'answerDetails' => ['textQuestionAnswer' => ['answer' => 'Ama']]],
                    ['questionId' => 2, 'answerDetails' => ['textQuestionAnswer' => ['answer' => 'Mensah']]],
                    ['questionId' => 3, 'answerDetails' => ['textQuestionAnswer' => ['answer' => 'ama@example.test']]],
                    ['questionId' => 4, 'answerDetails' => ['textQuestionAnswer' => ['answer' => 'Acme Ghana']]],
                ]],
            ]),
            'https://api.linkedin.com/rest/leadForms/456' => Http::response([
                'content' => ['questions' => [
                    ['questionId' => 1, 'predefinedField' => 'FIRST_NAME'],
                    ['questionId' => 2, 'predefinedField' => 'LAST_NAME'],
                    ['questionId' => 3, 'predefinedField' => 'EMAIL'],
                    ['questionId' => 4, 'predefinedField' => 'COMPANY_NAME'],
                ]],
            ]),
        ]);

        $payload = [
            'type' => 'LEAD_ACTION',
            'leadGenFormResponse' => 'urn:li:leadGenFormResponse:response-123',
            'leadAction' => 'CREATED',
            'leadType' => 'SPONSORED',
            'owner' => ['sponsoredAccount' => 'urn:li:sponsoredAccount:123456'],
            'occurredAt' => 1780000000000,
        ];

        $this->signedPost($payload)->assertOk()->assertJson(['received' => true]);
        $this->signedPost($payload)->assertOk()->assertJson(['received' => true]);

        $lead = Lead::query()->where('source', 'linkedin')->firstOrFail();
        $this->assertSame($this->organization->id, $lead->organization_id);
        $this->assertSame('Ama', $lead->first_name);
        $this->assertSame('Mensah', $lead->last_name);
        $this->assertSame('ama@example.test', $lead->email);
        $this->assertSame('Acme Ghana', $lead->company_name);
        $this->assertSame(1, Lead::query()->where('source', 'linkedin')->count());
        $this->assertDatabaseHas('lead_capture_keys', [
            'organization_id' => $this->organization->id,
            'key' => 'linkedin:'.substr(hash('sha256', 'urn:li:leadGenFormResponse:response-123|1780000000000'), 0, 64),
            'lead_id' => $lead->id,
        ]);
        Http::assertSentCount(4);
    }

    public function test_invalid_linkedin_signature_is_rejected_without_fetching_lead_data(): void
    {
        $this->call('POST', $this->webhookUrl(), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_LI_SIGNATURE' => str_repeat('0', 64),
        ], json_encode($this->notification(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
            ->assertForbidden();

        $this->assertDatabaseCount('leads', 0);
        Http::assertNothingSent();
    }

    public function test_linkedin_test_lead_is_ignored(): void
    {
        Http::fake([
            'https://api.linkedin.com/rest/leadFormResponses/*' => Http::response([
                'testLead' => true,
            ]),
        ]);

        $this->signedPost($this->notification())->assertOk();

        $this->assertDatabaseCount('leads', 0);
    }

    public function test_linkedin_deleted_notification_is_acknowledged_without_creating_a_lead(): void
    {
        Http::fake();
        $payload = $this->notification();
        $payload['leadAction'] = 'DELETED';

        $this->signedPost($payload)->assertOk()->assertJson(['received' => true]);

        $this->assertDatabaseCount('leads', 0);
        Http::assertNothingSent();
    }

    public function test_a_disabled_linkedin_connection_rejects_signed_notifications_without_calling_linkedin(): void
    {
        Http::fake();
        $this->settings->forceFill(['is_active' => false])->save();

        $this->signedPost($this->notification())->assertStatus(503);

        $this->assertDatabaseCount('leads', 0);
        Http::assertNothingSent();
        $this->assertDatabaseHas('linkedin_lead_settings', ['id' => $this->settings->id, 'is_active' => false]);
    }

    private function signedPost(array $payload)
    {
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $this->call('POST', $this->webhookUrl(), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_LI_SIGNATURE' => hash_hmac('sha256', 'hmacsha256='.$body, self::APP_SECRET),
        ], $body);
    }

    private function webhookUrl(): string
    {
        return route('api.webhooks.linkedin.leads.receive', [
            'webhookId' => $this->settings->webhook_id,
            'key' => $this->settings->webhook_key,
        ]);
    }

    private function notification(): array
    {
        return [
            'type' => 'LEAD_ACTION',
            'leadGenFormResponse' => 'urn:li:leadGenFormResponse:response-123',
            'leadAction' => 'CREATED',
            'leadType' => 'SPONSORED',
            'owner' => ['sponsoredAccount' => 'urn:li:sponsoredAccount:123456'],
            'occurredAt' => 1780000000000,
        ];
    }
}
