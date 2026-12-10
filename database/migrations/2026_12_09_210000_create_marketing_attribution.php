<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 of the marketing work: CRM lead linkage and revenue attribution.
 *
 * Everything here is additive, so an organization that never captures a landing-page touch keeps
 * working exactly as before. A touch is one observed arrival with marketing evidence: the standard
 * UTM fields, a permitted click ID, or a referrer host. It is stored with the consent status that was
 * true at the moment of capture, never with the person's email or phone in a campaign field, and it is
 * unique per organization and event key, so replaying the same provider event or form submission adds
 * no second touch.
 *
 * A result is one credit per deal, model version and basis. The unique key is what prevents a deal
 * from being credited twice by the same model: a re-run replaces that deal's row instead of adding a
 * second one. Revenue facts are derived from Finance's own approved invoices, posted payments and
 * issued credit notes, so the amount attributed is never a platform conversion value.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketing_touches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->foreignId('opportunity_id')->nullable()->constrained('opportunities')->nullOnDelete();
            $table->foreignId('marketing_campaign_id')->nullable()->constrained('marketing_campaigns')->nullOnDelete();
            $table->string('product_name', 120)->nullable();
            // Deterministic identity of the observed event; a replay reuses it and stores nothing new.
            $table->string('event_key', 128);
            $table->string('position', 16)->default('last');
            $table->string('intake', 40);
            $table->string('source', 120)->nullable();
            $table->string('medium', 120)->nullable();
            $table->string('campaign', 190)->nullable();
            $table->string('content', 190)->nullable();
            $table->string('term', 190)->nullable();
            $table->string('click_id_type', 24)->nullable();
            $table->string('click_id', 190)->nullable();
            // Path and host only: a query string can carry an address, a token or a person's details.
            $table->string('landing_url', 255)->nullable();
            $table->string('referrer_host', 190)->nullable();
            $table->timestamp('occurred_at');
            $table->string('consent_status', 16)->default('unknown');
            $table->timestamp('captured_at');
            $table->timestamps();

            $table->unique(['organization_id', 'event_key'], 'marketing_touches_event_unique');
            $table->index(['lead_id', 'occurred_at'], 'marketing_touches_lead_time_index');
            $table->index(['organization_id', 'occurred_at'], 'marketing_touches_org_time_index');
            $table->index(['organization_id', 'product_name'], 'marketing_touches_org_product_index');
        });

        Schema::create('attribution_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->foreignId('opportunity_id')->nullable()->constrained('opportunities')->nullOnDelete();
            $table->string('event_type', 40);
            // The provider or CRM event this row was written for. It is kept unchanged on every replay.
            $table->string('source_event_id', 160);
            $table->timestamp('occurred_at');
            $table->json('payload')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'event_type', 'source_event_id'], 'attribution_events_source_unique');
            $table->index(['organization_id', 'occurred_at'], 'attribution_events_org_time_index');
            $table->index(['opportunity_id', 'event_type'], 'attribution_events_deal_type_index');
        });

        Schema::create('revenue_facts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('opportunity_id')->constrained('opportunities')->cascadeOnDelete();
            $table->unsignedBigInteger('invoice_id')->nullable();
            // Finance's own event identity: invoice issued, payment posted or credit note issued.
            $table->string('source_event_id', 160);
            $table->string('basis', 16);
            // Net of tax, because the tax belongs to Finance and must never be credited as revenue.
            $table->decimal('amount', 20, 6)->default(0);
            $table->decimal('tax_amount', 20, 6)->default(0);
            $table->char('currency', 3);
            $table->date('event_date');
            // Kept beside the native amount; a later rate never rewrites the figure Finance approved.
            $table->decimal('converted_amount', 20, 6)->nullable();
            $table->decimal('fx_rate', 20, 10)->nullable();
            $table->date('fx_date')->nullable();
            $table->timestamp('captured_at');
            $table->timestamps();

            $table->foreign('invoice_id', 'revenue_facts_invoice_fk')
                ->references('id')
                ->on('finance_invoices')
                ->nullOnDelete();
            $table->unique(['organization_id', 'source_event_id', 'basis'], 'revenue_facts_source_unique');
            $table->index(['organization_id', 'opportunity_id', 'basis'], 'revenue_facts_deal_basis_index');
            $table->index(['organization_id', 'event_date'], 'revenue_facts_org_date_index');
        });

        Schema::create('attribution_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('opportunity_id')->constrained('opportunities')->cascadeOnDelete();
            $table->string('model_version', 64);
            // Null is the documented unknown bucket: no permitted non-direct touch was found.
            $table->foreignId('marketing_touch_id')->nullable()->constrained('marketing_touches')->nullOnDelete();
            $table->decimal('credit', 18, 8)->default(1);
            // Null means the deal's Finance facts span currencies and no single total is honest.
            $table->decimal('revenue', 20, 6)->nullable();
            $table->char('currency', 3)->nullable();
            $table->string('basis', 16)->default('booked');
            $table->timestamp('computed_at');
            $table->timestamps();

            // One credit per deal, model and basis is the anti-double-credit rule of task 5.04.
            $table->unique(
                ['organization_id', 'opportunity_id', 'model_version', 'basis'],
                'attribution_results_grain_unique'
            );
            $table->index(['organization_id', 'model_version', 'basis'], 'attribution_results_org_model_index');
        });

        // A deal is linked to the Finance invoice that bills it. Finance keeps owning the amount,
        // tax and currency; this column only records which deal the invoice settles.
        Schema::table('finance_invoices', function (Blueprint $table) {
            $table->unsignedBigInteger('opportunity_id')->nullable()->after('project_id');
            $table->index(['organization_id', 'opportunity_id'], 'finance_invoices_deal_index');
        });
    }

    public function down(): void
    {
        Schema::table('finance_invoices', function (Blueprint $table) {
            $table->dropIndex('finance_invoices_deal_index');
            $table->dropColumn('opportunity_id');
        });

        Schema::dropIfExists('attribution_results');
        Schema::dropIfExists('revenue_facts');
        Schema::dropIfExists('attribution_events');
        Schema::dropIfExists('marketing_touches');
    }
};
