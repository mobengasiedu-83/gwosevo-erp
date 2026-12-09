<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Organization;
use App\Models\SnapchatLeadSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SnapchatLeadWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const WEBHOOK_SECRET = 'snapchat-hmac-secret-test';

    private Organization $organization;

    private SnapchatLeadSettings $settings;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::create(['name' => 'GWO SEVO', 'code' => 'GWO']);
        $this->settings = SnapchatLeadSettings::create([
            'organization_id' => $this->organization->id,
            'access_token' => 'snapchat-access-token-test',
            'ad_account_id' => 'account-123',
            'form_id' => 'form-456',
            'form_name' => 'GWO Lead Form',
            'webhook_id' => '94c6d6bd-5938-46a2-88fa-e37df4e00131',
            'integration_id' => 'integration-789',
            'webhook_secret' => self::WEBHOOK_SECRET,
        ]);
    }

    public function test_signed_snapchat_lead_is_imported_and_retries_are_deduplicated(): void
    {
        $payload = $this->leadPayload();

        $this->signedPost($payload)->assertOk()->assertJson(['received' => true]);
        $this->signedPost($payload)->assertOk()->assertJson(['received' => true]);

        $lead = Lead::query()->where('source', 'snapchat')->firstOrFail();
        $this->assertSame($this->organization->id, $lead->organization_id);
        $this->assertSame('Ama', $lead->first_name);
        $this->assertSame('Mensah', $lead->last_name);
        $this->assertSame('ama@example.test', $lead->email);
        $this->assertSame('Acme Ghana', $lead->company_name);
        $this->assertStringContainsString('form: GWO Lead Form', $lead->source_detail);
        $this->assertSame(1, Lead::query()->where('source', 'snapchat')->count());
        $this->assertDatabaseHas('lead_capture_keys', [
            'organization_id' => $this->organization->id,
            'key' => 'snapchat:lead-123',
            'lead_id' => $lead->id,
        ]);
    }

    public function test_invalid_snapchat_signature_is_rejected(): void
    {
        $body = json_encode($this->leadPayload(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $this->call('POST', $this->webhookUrl(), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_T' => '1780000000',
            'HTTP_SIGNATURE' => str_repeat('0', 64),
        ], $body)->assertForbidden();

        $this->assertDatabaseCount('leads', 0);
    }

    public function test_snapchat_lead_from_an_unmapped_form_is_rejected(): void
    {
        $payload = $this->leadPayload();
        $payload['form_id'] = 'another-form';

        $this->signedPost($payload)->assertForbidden();
        $this->assertDatabaseCount('leads', 0);
    }

    public function test_snapchat_lead_requires_a_contact_method(): void
    {
        $payload = $this->leadPayload();
        $payload['email'] = null;
        $payload['phone_number'] = null;

        $this->signedPost($payload)->assertUnprocessable();
        $this->assertDatabaseCount('leads', 0);
    }

    public function test_a_disabled_snapchat_connection_rejects_new_leads_and_keeps_its_configuration(): void
    {
        $this->settings->forceFill(['is_active' => false])->save();

        $this->signedPost($this->leadPayload())->assertStatus(503);
        $this->assertDatabaseCount('leads', 0);
        $this->assertDatabaseHas('snapchat_lead_settings', ['id' => $this->settings->id, 'is_active' => false]);

        $this->settings->forceFill(['is_active' => true])->save();
        $this->signedPost($this->leadPayload())->assertOk();
        $this->assertSame(1, Lead::query()->where('source', 'snapchat')->count());
    }

    private function signedPost(array $payload)
    {
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $timestamp = '1780000000';

        return $this->call('POST', $this->webhookUrl(), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_T' => $timestamp,
            'HTTP_SIGNATURE' => hash_hmac('sha256', $timestamp.'.'.$body, self::WEBHOOK_SECRET),
        ], $body);
    }

    private function webhookUrl(): string
    {
        return route('api.webhooks.snapchat.leads.receive', ['webhookId' => $this->settings->webhook_id]);
    }

    private function leadPayload(): array
    {
        return [
            'lead_id' => 'lead-123',
            'form_id' => 'form-456',
            'ad_account_id' => 'account-123',
            'first_name' => 'Ama',
            'last_name' => 'Mensah',
            'email' => 'ama@example.test',
            'phone_number' => '+233555010203',
            'company_name' => 'Acme Ghana',
            'campaign_id' => 'campaign-1',
            'campaign_name' => 'Q4 leads',
        ];
    }
}
