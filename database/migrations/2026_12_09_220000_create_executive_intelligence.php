<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6 of the marketing work: executive intelligence and AI.
 *
 * Every table is additive and organization-scoped, so an installation that never opens the executive
 * view keeps working exactly as before. Each grain carries a unique key that makes a replay harmless:
 * a target is stored once per metric and period with its revisions kept beside it, an alert is stored
 * once per rule and window, an insight run records the exact snapshot it was generated from, and a
 * briefing delivery is stored once per occurrence and recipient.
 *
 * Product scope is stored as the same product name the rest of the marketing module uses (a GA4
 * property, an ad account or a captured touch), and an empty string means every product. The empty
 * string is deliberate: a nullable column would let MySQL and SQLite accept the same organization-wide
 * target twice, because both treat NULLs as distinct in a unique index.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kpi_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            // '' is the organization-wide scope; a name scopes the target to one product.
            $table->string('product_name', 120)->default('');
            $table->string('metric', 64);
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('target', 20, 6);
            $table->string('unit', 24)->default('count');
            // "up" means a higher value is better; "down" inverts the progress bar.
            $table->string('direction', 8)->default('up');
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(
                ['organization_id', 'product_name', 'metric', 'period_start', 'period_end'],
                'kpi_targets_grain_unique'
            );
            $table->index(['organization_id', 'metric'], 'kpi_targets_org_metric_index');
        });

        // Every save is also written here, so a revised target never erases what was agreed before.
        Schema::create('kpi_target_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kpi_target_id')->constrained('kpi_targets')->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('metric', 64);
            $table->string('product_name', 120)->default('');
            $table->date('period_start');
            $table->date('period_end');
            $table->decimal('previous_target', 20, 6)->nullable();
            $table->decimal('target', 20, 6);
            $table->string('unit', 24)->default('count');
            $table->string('direction', 8)->default('up');
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('changed_at');
            $table->timestamps();

            $table->index(['kpi_target_id', 'changed_at'], 'kpi_target_revisions_target_index');
        });

        Schema::create('alert_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('product_name', 120)->default('');
            $table->string('metric', 64);
            // "drop" fires when the metric falls by the threshold; "increase" when it rises by it.
            $table->string('direction', 8)->default('drop');
            // Threshold as a percentage change against the previous complete window of the same length.
            $table->decimal('threshold', 20, 6)->default(20);
            // A quiet row with a big relative move is not an alert, so a minimum sample is required.
            $table->unsignedBigInteger('min_volume')->default(0);
            $table->unsignedSmallInteger('window_days')->default(7);
            $table->unsignedInteger('cooldown_minutes')->default(720);
            $table->string('team', 80)->nullable();
            $table->json('recipient_user_ids')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->timestamp('last_evaluated_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['organization_id', 'is_enabled'], 'alert_rules_org_enabled_index');
        });

        Schema::create('alert_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('alert_rule_id')->constrained('alert_rules')->cascadeOnDelete();
            $table->string('metric', 64);
            // One key per rule and complete window: evaluating the same window twice writes one row.
            $table->string('window_key', 64);
            $table->date('window_start');
            $table->date('window_end');
            $table->decimal('observed_value', 20, 6)->nullable();
            $table->decimal('baseline_value', 20, 6)->nullable();
            $table->decimal('change_percent', 18, 8)->nullable();
            $table->unsignedBigInteger('sample_volume')->default(0);
            $table->string('severity', 16)->default('warning');
            $table->string('status', 16)->default('open');
            $table->string('team', 80)->nullable();
            $table->json('evidence')->nullable();
            $table->timestamp('triggered_at');
            $table->timestamp('acknowledged_at')->nullable();
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['alert_rule_id', 'window_key'], 'alert_events_window_unique');
            $table->index(['organization_id', 'triggered_at'], 'alert_events_org_triggered_index');
        });

        Schema::create('insight_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            // The authorised scope only: product name, from, to and timezone. Never a person's details.
            $table->json('scope');
            // Hash of the exact aggregate snapshot the model was given, so a claim can be traced to it.
            $table->char('snapshot_hash', 64);
            $table->json('input_snapshot');
            $table->string('model', 128)->nullable();
            $table->string('prompt_version', 32)->nullable();
            $table->json('output')->nullable();
            $table->json('validation_issues')->nullable();
            // queued, pending, flagged, approved, rejected, failed.
            $table->string('review_status', 24)->default('queued');
            $table->text('error')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'review_status', 'created_at'], 'insight_runs_org_status_index');
        });

        Schema::create('executive_briefings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('product_name', 120)->default('');
            // "weekly" sends on the chosen weekday; "monthly" on the chosen day of the month.
            $table->string('cadence', 16)->default('weekly');
            $table->string('timezone', 64)->default('UTC');
            $table->unsignedTinyInteger('weekday')->default(1);
            $table->unsignedTinyInteger('day_of_month')->default(1);
            $table->json('recipient_user_ids');
            $table->boolean('include_insights')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamp('next_run_at')->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->text('last_error')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'next_run_at'], 'executive_briefings_due_index');
        });

        Schema::create('executive_briefing_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('executive_briefing_id')->constrained('executive_briefings')->cascadeOnDelete();
            $table->string('occurrence_key', 64);
            $table->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 16)->default('pending');
            $table->timestamp('sent_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            $table->unique(
                ['executive_briefing_id', 'occurrence_key', 'recipient_id'],
                'executive_briefing_deliveries_unique'
            );
            $table->index(['organization_id', 'created_at'], 'executive_briefing_deliveries_org_index');
        });

        // One row per person who asked not to receive executive briefings in this organization.
        Schema::create('executive_briefing_optouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'user_id'], 'executive_briefing_optouts_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('executive_briefing_optouts');
        Schema::dropIfExists('executive_briefing_deliveries');
        Schema::dropIfExists('executive_briefings');
        Schema::dropIfExists('insight_runs');
        Schema::dropIfExists('alert_events');
        Schema::dropIfExists('alert_rules');
        Schema::dropIfExists('kpi_target_revisions');
        Schema::dropIfExists('kpi_targets');
    }
};
