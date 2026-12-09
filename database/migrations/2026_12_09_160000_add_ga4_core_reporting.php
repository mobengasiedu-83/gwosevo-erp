<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1 of the GA4 core work: property mapping metadata and report snapshots.
 *
 * The mapping columns are additive and nullable (or defaulted), so existing connections keep
 * working: a property without a display name or timezone still reports in UTC with the figures it
 * already had. The snapshot table stores one row per property, report tab, block and period, which
 * lets the dashboard render the last good read without contacting Google again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('google_analytics_connections', function (Blueprint $table) {
            $table->string('display_name', 120)->nullable()->after('product_name');
            $table->string('timezone', 64)->default('UTC')->after('display_name');
            $table->string('currency', 3)->default('USD')->after('timezone');
            $table->string('validation_status', 20)->default('unverified')->after('currency');
            $table->timestamp('validated_at')->nullable()->after('validation_status');
            $table->string('validation_message', 255)->nullable()->after('validated_at');
        });

        Schema::create('google_analytics_report_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('google_analytics_connection_id');
            $table->string('report', 40);
            $table->string('block', 40);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 20)->default('complete');
            $table->timestamp('captured_at');
            $table->json('dimensions')->nullable();
            $table->json('metrics')->nullable();
            $table->json('rows')->nullable();
            $table->json('totals')->nullable();
            $table->json('previous_totals')->nullable();
            $table->json('trend')->nullable();
            $table->json('warnings')->nullable();
            $table->timestamps();

            $table->foreign('google_analytics_connection_id', 'ga_report_snapshots_connection_fk')
                ->references('id')
                ->on('google_analytics_connections')
                ->cascadeOnDelete();
            $table->unique(
                ['google_analytics_connection_id', 'report', 'block', 'period_start', 'period_end'],
                'ga_report_snapshots_unique'
            );
            $table->index(['organization_id', 'report', 'period_end'], 'ga_report_snapshots_org_report_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('google_analytics_report_snapshots');

        Schema::table('google_analytics_connections', function (Blueprint $table) {
            $table->dropColumn([
                'display_name',
                'timezone',
                'currency',
                'validation_status',
                'validated_at',
                'validation_message',
            ]);
        });
    }
};
