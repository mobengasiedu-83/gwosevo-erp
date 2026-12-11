<?php

namespace Tests\Feature;

use App\Models\Opportunity;
use App\Models\CommercialQuote;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommercialFormTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $this->organization = Organization::where('code', 'GWO-SEVO')->firstOrFail();
        $admin = User::factory()->create([
            'status' => 'active',
            'active_organization_id' => $this->organization->id,
        ]);
        $admin->assignRole('Administrator');
        $admin->organizations()->attach($this->organization->id, ['scope' => 'organization']);
        $this->actingAsVerified($admin);
    }

    public function test_price_list_validation_retry_keeps_values_and_allocates_a_free_item_index(): void
    {
        $form = route('commercial.price-lists');

        $this->from($form)->post(route('commercial.price-lists.store'), [
            'name' => 'December services',
            'currency' => 'USD',
            'notes' => 'Retain the proposal notes.',
            'effective_from' => '2026-12-11',
            'effective_until' => '2026-12-10',
            'items' => [
                0 => ['description' => 'Setup', 'pricing_type' => 'fixed', 'unit_price' => '50.00'],
                2 => ['description' => 'Support', 'pricing_type' => 'recurring', 'unit_price' => '30.00', 'billing_period' => 'monthly'],
            ],
        ])->assertRedirect($form)->assertSessionHasErrors('effective_until');

        $this->get($form)
            ->assertOk()
            ->assertSee('name="name" value="December services"', false)
            ->assertSee('name="currency" value="USD"', false)
            ->assertSee('Retain the proposal notes.')
            ->assertSee('name="items[1][description]" required maxlength="255" value="Support"', false)
            ->assertSee('name="items[1][billing_period]" value="monthly"', false)
            ->assertSee('value="recurring" selected', false)
            ->assertDontSee('name="items[2][description]"', false)
            ->assertSee('let priceItemIndex=2;', false);
    }

    public function test_quotation_validation_retry_allocates_a_free_line_index(): void
    {
        $opportunity = $this->createOpportunity();
        $form = route('commercial.quotes.create', $opportunity);

        $this->from($form)->post(route('commercial.quotes.store', $opportunity), [
            'currency' => 'GHS',
            'discount_percent' => 101,
            'lines' => [
                0 => ['description' => 'Setup', 'pricing_type' => 'fixed', 'quantity' => 1, 'unit_price' => '50.00'],
                2 => ['description' => 'Support', 'pricing_type' => 'recurring', 'quantity' => 1, 'unit_price' => '30.00'],
            ],
        ])->assertRedirect($form)->assertSessionHasErrors('discount_percent');

        $this->get($form)
            ->assertOk()
            ->assertSee('name="lines[1][description]" value="Support"', false)
            ->assertDontSee('name="lines[2][description]"', false)
            ->assertSee('let quoteLineIndex=2;', false);
    }

    public function test_quotation_rejects_an_overflowing_subtotal_and_preserves_the_draft(): void
    {
        $opportunity = $this->createOpportunity();
        $line = ['description' => 'Setup', 'pricing_type' => 'fixed', 'quantity' => 1, 'unit_price' => '50.00'];
        $this->post(route('commercial.quotes.store', $opportunity), [
            'currency' => 'GHS', 'discount_percent' => 0, 'lines' => [$line],
        ])->assertRedirect();
        $quote = CommercialQuote::where('opportunity_id', $opportunity->id)->firstOrFail();
        $expensiveLine = array_replace($line, ['quantity' => 8000, 'unit_price' => '999999999.00']);
        $form = route('commercial.quotes.edit', $quote);

        $this->from($form)->put(route('commercial.quotes.update', $quote), [
            'currency' => 'USD', 'discount_percent' => 0, 'lines' => [$expensiveLine, $expensiveLine],
        ])->assertRedirect($form)->assertSessionHasErrors('lines');

        $this->assertSame('GHS', $quote->fresh()->currency);
        $this->assertSame('50.00', $quote->fresh()->subtotal);
        $this->assertSame(['50.00'], $quote->lines()->get()->pluck('line_total')->all());
    }

    private function createOpportunity(): Opportunity
    {
        return Opportunity::create([
            'organization_id' => $this->organization->id,
            'name' => 'Quotation test opportunity',
            'reference' => 'OPP-FORM-01',
        ]);
    }
}
