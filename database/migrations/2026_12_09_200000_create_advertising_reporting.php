<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 of the marketing work: read-only advertising reporting.
 *
 * Everything here is additive. An organization that never maps an advertising account keeps the
 * account-level figures on the connector cards exactly as before, because the new tables simply stay
 * empty. Stored facts are kept per provider, account, grain and day, so a campaign figure is never
 * added to an ad group figure: the grains are separate rows and a screen reads one grain at a time.
 * The native amount, currency and attribution window are kept next to the converted amount, because
 * a rate can be replaced later and the provider figure must never be recomputed from it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('marketing_platform_connection_id');
            $table->string('provider', 30);
            $table->string('product_name', 120)->nullable();
            $table->string('attribution_window', 60)->default('provider_default');
            $table->char('currency', 3)->nullable();
            $table->string('timezone', 64)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->json('last_summary')->nullable();
            $table->timestamps();

            $table->foreign('marketing_platform_connection_id', 'ad_accounts_connection_fk')
                ->references('id')
                ->on('marketing_platform_connections')
                ->cascadeOnDelete();
            // One reporting profile per stored connector connection.
            $table->unique(['marketing_platform_connection_id'], 'ad_accounts_connection_unique');
            $table->index(['organization_id', 'is_active'], 'ad_accounts_org_active_index');
        });

        Schema::create('ad_entities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('ad_account_id');
            $table->string('provider', 30);
            $table->string('level', 16);
            $table->string('external_id', 190);
            $table->string('parent_external_id', 190)->nullable();
            $table->string('name', 255)->nullable();
            $table->string('status', 40)->nullable();
            $table->timestamp('captured_at');
            $table->timestamps();

            $table->foreign('ad_account_id', 'ad_entities_account_fk')
                ->references('id')
                ->on('ad_accounts')
                ->cascadeOnDelete();
            $table->unique(['ad_account_id', 'level', 'external_id'], 'ad_entities_grain_unique');
            $table->index(['organization_id', 'level'], 'ad_entities_org_level_index');
        });

        Schema::create('ad_daily_facts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('ad_account_id');
            $table->string('provider', 30);
            $table->string('level', 16);
            $table->string('external_id', 190);
            $table->string('entity_name', 255)->nullable();
            $table->string('parent_external_id', 190)->nullable();
            $table->date('fact_date');
            $table->char('currency', 3)->nullable();
            $table->string('timezone', 64)->nullable();
            $table->string('attribution_window', 60)->nullable();
            $table->unsignedBigInteger('impressions')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);
            // Google reports cost in micros; the native decimal is stored beside it for every provider.
            $table->unsignedBigInteger('cost_micros')->nullable();
            $table->decimal('spend', 18, 6)->default(0);
            $table->decimal('reported_conversions', 18, 4)->default(0);
            $table->decimal('conversion_value', 18, 6)->default(0);
            $table->string('action_type', 80)->nullable();
            $table->decimal('converted_spend', 18, 6)->nullable();
            $table->decimal('converted_value', 18, 6)->nullable();
            $table->decimal('fx_rate', 20, 10)->nullable();
            $table->date('fx_date')->nullable();
            $table->string('fx_source', 60)->nullable();
            $table->timestamp('captured_at');
            $table->timestamps();

            $table->foreign('ad_account_id', 'ad_facts_account_fk')
                ->references('id')
                ->on('ad_accounts')
                ->cascadeOnDelete();
            // The attribution window is part of the grain: re-reading with another window must not
            // overwrite the figure that was stored under the earlier one.
            $table->unique(
                ['ad_account_id', 'level', 'external_id', 'fact_date', 'attribution_window'],
                'ad_facts_grain_unique'
            );
            $table->index(['organization_id', 'level', 'fact_date'], 'ad_facts_org_level_date_index');
            $table->index(['ad_account_id', 'fact_date'], 'ad_facts_account_date_index');
        });

        Schema::create('ad_fx_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->char('base_currency', 3);
            $table->char('quote_currency', 3);
            $table->date('rate_date');
            $table->decimal('rate', 20, 10);
            $table->string('source', 60)->default('Finance approved');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // One approved rate per organization, currency pair and day; a later approval replaces
            // that day's value and never another organization's.
            $table->unique(['organization_id', 'base_currency', 'quote_currency', 'rate_date'], 'ad_fx_rates_day_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_fx_rates');
        Schema::dropIfExists('ad_daily_facts');
        Schema::dropIfExists('ad_entities');
        Schema::dropIfExists('ad_accounts');
    }
};
