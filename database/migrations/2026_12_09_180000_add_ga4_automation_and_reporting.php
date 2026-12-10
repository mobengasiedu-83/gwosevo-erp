<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 of the GA4 work: automation, history, reports, exports and delivery.
 *
 * Everything here is additive. The connection gains token and health state that a property without
 * any automation reads as "ok" and "not checked yet", so an existing mapping keeps working exactly as
 * it did. The new tables hold one row per provider chunk, one row per daily fact grain, the saved
 * report definitions, the queued exports and the delivery schedules.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('google_analytics_connections', function (Blueprint $table) {
            $table->string('token_state', 20)->default('ok')->after('validation_message');
            $table->timestamp('token_checked_at')->nullable()->after('token_state');
            $table->timestamp('sync_paused_at')->nullable()->after('token_checked_at');
            $table->string('last_health_status', 20)->nullable()->after('sync_paused_at');
            $table->timestamp('last_health_check_at')->nullable()->after('last_health_status');
            $table->timestamp('last_successful_sync_at')->nullable()->after('last_health_check_at');
        });

        Schema::create('google_analytics_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('google_analytics_connection_id');
            $table->string('report', 40);
            $table->string('mode', 20)->default('manual');
            $table->date('window_start');
            $table->date('window_end');
            $table->string('status', 20)->default('queued');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedInteger('blocks')->default(0);
            $table->unsignedInteger('rows')->default(0);
            $table->string('error_code', 40)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->foreign('google_analytics_connection_id', 'ga_sync_runs_connection_fk')
                ->references('id')
                ->on('google_analytics_connections')
                ->cascadeOnDelete();
            // One run per property, report and window: replaying a chunk updates the same row.
            $table->unique(
                ['google_analytics_connection_id', 'report', 'window_start', 'window_end', 'mode'],
                'ga_sync_runs_chunk_unique'
            );
            $table->index(['organization_id', 'status'], 'ga_sync_runs_org_status_index');
        });

        Schema::create('google_analytics_daily_facts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('google_analytics_connection_id');
            $table->string('report', 40);
            $table->string('block', 40);
            $table->char('dimension_hash', 40);
            $table->string('dimension_value', 200)->nullable();
            $table->date('fact_date');
            $table->json('metrics');
            $table->timestamp('fetched_at');
            $table->timestamps();

            $table->foreign('google_analytics_connection_id', 'ga_daily_facts_connection_fk')
                ->references('id')
                ->on('google_analytics_connections')
                ->cascadeOnDelete();
            // The unique grain is what makes a replayed day replace its own row instead of adding one.
            $table->unique(
                ['google_analytics_connection_id', 'report', 'block', 'dimension_hash', 'fact_date'],
                'ga_daily_facts_grain_unique'
            );
            $table->index(['organization_id', 'fact_date'], 'ga_daily_facts_org_date_index');
        });

        Schema::create('google_analytics_saved_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('report', 40);
            $table->string('platform', 20)->nullable();
            $table->string('channel', 80)->nullable();
            $table->unsignedBigInteger('google_analytics_connection_id')->nullable();
            $table->string('period_kind', 20)->default('last_28_days');
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->json('definition');
            $table->boolean('is_shared')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['organization_id', 'name'], 'ga_saved_reports_name_unique');
            $table->index(['organization_id', 'report'], 'ga_saved_reports_org_report_index');
        });

        Schema::create('google_analytics_report_exports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('google_analytics_saved_report_id')->nullable();
            $table->string('report', 40);
            $table->string('format', 10)->default('csv');
            $table->json('filters')->nullable();
            $table->string('status', 20)->default('queued');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('storage_path', 255)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->unsignedInteger('rows')->nullable();
            $table->string('occurrence_key', 80)->nullable();
            $table->string('error_message', 255)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();

            $table->foreign('google_analytics_saved_report_id', 'ga_exports_saved_report_fk')
                ->references('id')
                ->on('google_analytics_saved_reports')
                ->nullOnDelete();
            // A delivery occurrence is handled once, even if two workers pick it up.
            $table->unique('occurrence_key', 'ga_exports_occurrence_unique');
            $table->index(['organization_id', 'status'], 'ga_exports_org_status_index');
        });

        Schema::create('google_analytics_report_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('google_analytics_saved_report_id')->nullable();
            $table->string('report', 40);
            $table->string('frequency', 20)->default('weekly');
            $table->json('recipient_user_ids');
            $table->json('filters')->nullable();
            $table->string('format', 10)->default('csv');
            $table->boolean('is_active')->default(true);
            $table->timestamp('next_run_at')->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->foreign('google_analytics_saved_report_id', 'ga_schedules_saved_report_fk')
                ->references('id')
                ->on('google_analytics_saved_reports')
                ->nullOnDelete();
            $table->index(['organization_id', 'is_active', 'next_run_at'], 'ga_schedules_due_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('google_analytics_report_schedules');
        Schema::dropIfExists('google_analytics_report_exports');
        Schema::dropIfExists('google_analytics_saved_reports');
        Schema::dropIfExists('google_analytics_daily_facts');
        Schema::dropIfExists('google_analytics_sync_runs');

        Schema::table('google_analytics_connections', function (Blueprint $table) {
            $table->dropColumn([
                'token_state',
                'token_checked_at',
                'sync_paused_at',
                'last_health_status',
                'last_health_check_at',
                'last_successful_sync_at',
            ]);
        });
    }
};
