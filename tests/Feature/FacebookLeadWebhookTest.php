<?php

namespace Tests\Feature;

use App\Models\FacebookLeadPage;
use App\Models\FacebookLeadSettings;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class FacebookLeadWebhookTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::create(['name' => 'GWO SEVO', 'code' => 'GWO']);
        FacebookLeadSettings::create([
            'id' => 1,
            'app_secret' => 'test-app-secret',
            'webhook_verify_token' => 'test-verify-token',
            'graph_api_version' => 'v25.0',
        ]);
        FacebookLeadPage::create([
            'organization_id' => $this->organization->id,
            'page_id' => '123456789',
            'page_name' => 'GWO SEVO Facebook',
            'access_token' => 'test-page-token',
        ]);
    }

    public function test_meta_webhook_verification_returns_the_challenge(): void
    {
        $this->get('/api/webhooks/facebook/leads?hub.mode=subscribe&hub.verify_token=test-verify-token&hub.challenge=challenge-value')
            ->assertOk()
            ->assertSeeText('challenge-value');
    }

    public function test_signed_lead_event_creates_one_crm_lead_and_ignores_retries(): void
    {
        Http::fake([
            'https://graph.facebook.com/v25.0/9988776655*' => Http::response([
                'id' => '9988776655',
                'form_id' => 'form-17',
                'campaign_id' => 'campaign-23',
                'field_data' => [
                    ['name' => 'full_name', 'values' => ['Ama Mensah']],
                    ['name' => 'email', 'values' => ['ama@example.test']],
                    ['name' => 'phone_number', 'values' => ['+233201234567']],
                    ['name' => 'company_name', 'values' => ['Acme Ghana']],
                ],
            ]),
        ]);

        $payload = [
            'object' => 'page',
            'entry' => [[
                'id' => '123456789',
                'changes' => [[
                    'field' => 'leadgen',
                    'value' => ['leadgen_id' => '9988776655', 'page_id' => '123456789'],
                ]],
            ]],
        ];

        $this->postSignedEvent($payload)->assertOk()->assertJson(['received' => true]);
        $this->postSignedEvent($payload)->assertOk()->assertJson(['received' => true]);

        $this->assertDatabaseCount('leads', 1);
        $this->assertDatabaseCount('marketing_touches', 1);
        $this->assertDatabaseHas('marketing_touches', [
            'organization_id' => $this->organization->id,
            'intake' => 'facebook_lead_ads',
            'position' => 'last',
            'source' => 'meta',
            'medium' => 'lead_ads',
            'event_key' => 'facebook:123456789:9988776655',
        ]);
        $this->assertDatabaseHas('leads', [
            'organization_id' => $this->organization->id,
            'first_name' => 'Ama',
            'last_name' => 'Mensah',
            'email' => 'ama@example.test',
            'phone' => '+233201234567',
            'company_name' => 'Acme Ghana',
            'source' => 'social',
            'source_detail' => 'Facebook Lead Ads (form: form-17, campaign: campaign-23)',
        ]);
        Http::assertSentCount(1);
    }

    public function test_invalid_webhook_signature_is_rejected_before_fetching_lead_data(): void
    {
        Http::fake();

        $response = $this->call(
            'POST',
            '/api/webhooks/facebook/leads',
            [],
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.str_repeat('0', 64)],
            json_encode(['object' => 'page', 'entry' => []], JSON_THROW_ON_ERROR)
        );

        $response->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_a_disabled_facebook_page_connection_rejects_lead_events_without_calling_meta(): void
    {
        Http::fake();
        FacebookLeadPage::query()->where('page_id', '123456789')->firstOrFail()
            ->forceFill(['is_active' => false])->save();

        $this->postSignedEvent([
            'object' => 'page',
            'entry' => [[
                'id' => '123456789',
                'changes' => [[
                    'field' => 'leadgen',
                    'value' => ['leadgen_id' => '9988776655', 'page_id' => '123456789'],
                ]],
            ]],
        ])->assertStatus(503);

        $this->assertDatabaseCount('leads', 0);
        Http::assertNothingSent();
        $this->assertDatabaseHas('facebook_lead_pages', ['page_id' => '123456789', 'is_active' => false]);
    }

    public function test_each_facebook_page_creates_leads_in_its_mapped_organization(): void
    {
        $otherOrganization = Organization::create(['name' => 'Other Organization', 'code' => 'OTHER']);
        FacebookLeadPage::create([
            'organization_id' => $otherOrganization->id,
            'page_id' => '987654321',
            'page_name' => 'Other Page',
            'access_token' => 'other-page-token',
        ]);
        Http::fake([
            'https://graph.facebook.com/v25.0/1111111111*' => Http::response([
                'field_data' => [
                    ['name' => 'first_name', 'values' => ['Ama']],
                    ['name' => 'last_name', 'values' => ['Mensah']],
                    ['name' => 'email', 'values' => ['ama@example.test']],
                ],
            ]),
            'https://graph.facebook.com/v25.0/2222222222*' => Http::response([
                'field_data' => [
                    ['name' => 'first_name', 'values' => ['Kojo']],
                    ['name' => 'last_name', 'values' => ['Owusu']],
                    ['name' => 'email', 'values' => ['kojo@example.test']],
                ],
            ]),
        ]);

        $this->postSignedEvent([
            'object' => 'page',
            'entry' => [
                [
                    'id' => '123456789',
                    'changes' => [[
                        'field' => 'leadgen',
                        'value' => ['leadgen_id' => '1111111111', 'page_id' => '123456789'],
                    ]],
                ],
                [
                    'id' => '987654321',
                    'changes' => [[
                        'field' => 'leadgen',
                        'value' => ['leadgen_id' => '2222222222', 'page_id' => '987654321'],
                    ]],
                ],
            ],
        ])->assertOk();

        $this->assertDatabaseHas('leads', [
            'organization_id' => $this->organization->id,
            'email' => 'ama@example.test',
        ]);
        $this->assertDatabaseHas('leads', [
            'organization_id' => $otherOrganization->id,
            'email' => 'kojo@example.test',
        ]);
    }

    private function postSignedEvent(array $payload): TestResponse
    {
        $content = json_encode($payload, JSON_THROW_ON_ERROR);

        return $this->call(
            'POST',
            '/api/webhooks/facebook/leads',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $content, 'test-app-secret'),
            ],
            $content
        );
    }
}
