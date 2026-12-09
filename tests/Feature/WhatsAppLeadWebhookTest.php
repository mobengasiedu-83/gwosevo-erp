<?php

namespace Tests\Feature;

use App\Models\FacebookLeadSettings;
use App\Models\Lead;
use App\Models\Organization;
use App\Models\WhatsAppBusinessNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WhatsAppLeadWebhookTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private const APP_SECRET = 'meta-app-secret-test';

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::create(['name' => 'GWO SEVO', 'code' => 'GWO']);
        FacebookLeadSettings::create([
            'id' => 1,
            'app_secret' => self::APP_SECRET,
            'webhook_verify_token' => 'meta-verify-test',
            'graph_api_version' => 'v25.0',
        ]);
        WhatsAppBusinessNumber::create([
            'organization_id' => $this->organization->id,
            'phone_number_id' => '106540352242922',
            'display_phone_number' => '+15550783881',
        ]);
    }

    public function test_meta_verification_returns_the_whatsapp_webhook_challenge(): void
    {
        $this->get(route('api.webhooks.whatsapp.leads.verify', [
            'hub.mode' => 'subscribe',
            'hub.verify_token' => 'meta-verify-test',
            'hub.challenge' => 'challenge-value',
        ]))->assertOk()->assertSeeText('challenge-value');
    }

    public function test_first_inbound_message_creates_one_crm_lead_per_contact_and_retries_are_idempotent(): void
    {
        $payload = $this->payload();
        $payload['entry'][0]['changes'][0]['value']['messages'][] = [
            'from' => '16505551234',
            'from_user_id' => 'user-scoped-id-1',
            'id' => 'wamid.second-message',
            'type' => 'text',
            'text' => ['body' => 'Second inbound message'],
        ];

        $this->signedPost($payload)->assertOk()->assertJson(['received' => true]);
        $this->signedPost($payload)->assertOk()->assertJson(['received' => true]);

        $lead = Lead::query()->where('source', 'whatsapp')->firstOrFail();
        $this->assertSame($this->organization->id, $lead->organization_id);
        $this->assertSame('Sheena', $lead->first_name);
        $this->assertSame('Nelson', $lead->last_name);
        $this->assertSame('16505551234', $lead->phone);
        $this->assertSame('WhatsApp Business inbound conversation', $lead->source_detail);
        $this->assertSame(1, Lead::query()->where('source', 'whatsapp')->count());
    }

    public function test_invalid_meta_signature_is_rejected_before_lead_creation(): void
    {
        $this->call('POST', route('api.webhooks.whatsapp.leads.receive'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.str_repeat('0', 64),
        ], json_encode($this->payload(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE))
            ->assertForbidden();

        $this->assertDatabaseCount('leads', 0);
    }

    public function test_a_disabled_whatsapp_number_is_acknowledged_without_creating_a_lead(): void
    {
        WhatsAppBusinessNumber::query()->where('phone_number_id', '106540352242922')->firstOrFail()
            ->forceFill(['is_active' => false])->save();

        $this->signedPost($this->payload())->assertOk()->assertJson(['received' => true]);
        $this->assertDatabaseCount('leads', 0);
        $this->assertDatabaseHas('whatsapp_business_numbers', [
            'phone_number_id' => '106540352242922',
            'is_active' => false,
        ]);

        WhatsAppBusinessNumber::query()->where('phone_number_id', '106540352242922')->firstOrFail()
            ->forceFill(['is_active' => true])->save();
        $this->signedPost($this->payload())->assertOk();
        $this->assertSame(1, Lead::query()->where('source', 'whatsapp')->count());
    }

    private function signedPost(array $payload)
    {
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $this->call('POST', route('api.webhooks.whatsapp.leads.receive'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, self::APP_SECRET),
        ], $body);
    }

    private function payload(): array
    {
        return [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => '102290129340398',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'messaging_product' => 'whatsapp',
                        'metadata' => [
                            'phone_number_id' => '106540352242922',
                            'display_phone_number' => '+15550783881',
                        ],
                        'contacts' => [[
                            'profile' => ['name' => 'Sheena Nelson'],
                            'wa_id' => '16505551234',
                            'user_id' => 'user-scoped-id-1',
                        ]],
                        'messages' => [[
                            'from' => '16505551234',
                            'from_user_id' => 'user-scoped-id-1',
                            'id' => 'wamid.first-message',
                            'type' => 'text',
                            'text' => ['body' => 'This private message must not be stored'],
                        ]],
                    ],
                ]],
            ]],
        ];
    }
}
