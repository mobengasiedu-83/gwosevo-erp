<?php

namespace Tests\Feature;

use App\Models\GoogleAdsLeadSettings;
use App\Models\Lead;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GoogleAdsLeadWebhookTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private GoogleAdsLeadSettings $settings;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::create(['name' => 'GWO SEVO', 'code' => 'GWO']);
        $this->settings = GoogleAdsLeadSettings::create([
            'organization_id' => $this->organization->id,
            'webhook_id' => '58a9ac75-1a66-47ef-a5cb-c342f125bf04',
            'webhook_key' => 'google-webhook-key-test',
        ]);
    }

    public function test_google_ads_lead_is_created_in_the_mapped_organization_and_retries_are_deduplicated(): void
    {
        $payload = $this->leadPayload();

        $this->postJson($this->webhookUrl(), $payload)->assertOk()->assertContent('{}');
        $this->postJson($this->webhookUrl(), $payload)->assertOk()->assertContent('{}');

        $lead = Lead::query()->where('source', 'google_ads')->firstOrFail();
        $this->assertSame($this->organization->id, $lead->organization_id);
        $this->assertSame('Ama', $lead->first_name);
        $this->assertSame('Mensah', $lead->last_name);
        $this->assertSame('ama@example.test', $lead->email);
        $this->assertSame('Acme Ghana', $lead->company_name);
        $this->assertStringContainsString('campaign: 12345', $lead->source_detail);
        $this->assertSame(1, Lead::query()->where('source', 'google_ads')->count());
        $this->assertDatabaseHas('lead_capture_keys', [
            'organization_id' => $this->organization->id,
            'key' => 'google_ads:lead-123',
            'lead_id' => $lead->id,
        ]);
    }

    public function test_google_ads_test_lead_is_acknowledged_without_creating_a_crm_lead(): void
    {
        $this->postJson($this->webhookUrl(), [
            'google_key' => 'google-webhook-key-test',
            'is_test' => true,
        ])->assertOk()->assertContent('{}');

        $this->assertDatabaseCount('leads', 0);
    }

    public function test_google_ads_webhook_rejects_an_invalid_key_before_processing_the_payload(): void
    {
        $this->postJson($this->webhookUrl(), [
            ...$this->leadPayload(),
            'google_key' => 'wrong-key',
        ])->assertForbidden();

        $this->assertDatabaseCount('leads', 0);
    }

    public function test_google_ads_lead_requires_a_contact_method(): void
    {
        $payload = $this->leadPayload();
        $payload['user_column_data'] = [
            ['column_id' => 'FULL_NAME', 'string_value' => 'Ama Mensah'],
        ];

        $this->postJson($this->webhookUrl(), $payload)->assertUnprocessable();
        $this->assertDatabaseCount('leads', 0);
    }

    public function test_a_disabled_google_ads_connection_rejects_new_leads_and_keeps_its_configuration(): void
    {
        $this->settings->forceFill(['is_active' => false])->save();

        $this->postJson($this->webhookUrl(), $this->leadPayload())->assertStatus(503);
        $this->assertDatabaseCount('leads', 0);
        $this->assertDatabaseHas('google_ads_lead_settings', ['id' => $this->settings->id, 'is_active' => false]);

        $this->settings->forceFill(['is_active' => true])->save();
        $this->postJson($this->webhookUrl(), $this->leadPayload())->assertOk();
        $this->assertSame(1, Lead::query()->where('source', 'google_ads')->count());
    }

    private function webhookUrl(): string
    {
        return route('api.webhooks.google-ads.leads.receive', ['webhookId' => $this->settings->webhook_id]);
    }

    private function leadPayload(): array
    {
        return [
            'google_key' => 'google-webhook-key-test',
            'lead_id' => 'lead-123',
            'form_id' => 991,
            'campaign_id' => 12345,
            'user_column_data' => [
                ['column_id' => 'FULL_NAME', 'string_value' => 'Ama Mensah'],
                ['column_id' => 'EMAIL', 'string_value' => 'ama@example.test'],
                ['column_id' => 'COMPANY_NAME', 'string_value' => 'Acme Ghana'],
            ],
        ];
    }
}
