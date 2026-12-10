<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 of the marketing work: Search Console and SEO monitoring.
 *
 * Everything here is additive. A property that never runs an SEO sync keeps reading its stored
 * overview snapshot exactly as before, because the new columns default to the settled web report and
 * the new tables simply stay empty. Row level facts are kept per dimension grain (date, query, page,
 * device and country) for both the reported window and the window before it, so a screen can show a
 * real per-row change instead of only a headline change. Sitemaps are stored read-only and URL
 * inspections are sampled, never assumed to be a site-wide index count.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('google_search_console_sites', function (Blueprint $table) {
            $table->string('search_type', 16)->default('web')->after('site_url');
            $table->string('timezone', 64)->nullable()->after('search_type');
            $table->timestamp('last_synced_at')->nullable()->after('connected_at');
            $table->timestamp('sitemaps_checked_at')->nullable()->after('last_synced_at');
        });

        Schema::table('google_search_console_snapshots', function (Blueprint $table) {
            $table->string('search_type', 16)->default('web')->after('period_end');
            $table->json('coverage')->nullable()->after('pages');
            $table->json('incomplete')->nullable()->after('coverage');
        });

        Schema::create('google_search_console_facts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('google_search_console_site_id');
            $table->string('dimension', 12);
            $table->string('search_type', 16)->default('web');
            $table->char('value_hash', 40);
            $table->string('dimension_value', 255);
            $table->date('period_start');
            $table->date('period_end');
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedInteger('impressions')->default(0);
            $table->decimal('ctr', 8, 4)->default(0);
            $table->decimal('position', 8, 2)->default(0);
            $table->timestamp('captured_at');
            $table->timestamps();

            $table->foreign('google_search_console_site_id', 'gsc_facts_site_fk')
                ->references('id')
                ->on('google_search_console_sites')
                ->cascadeOnDelete();
            // The hashed grain stays inside the index length limit while the readable value is kept.
            $table->unique(
                ['google_search_console_site_id', 'dimension', 'search_type', 'value_hash', 'period_start', 'period_end'],
                'gsc_facts_grain_unique'
            );
            $table->index(['organization_id', 'dimension', 'period_end'], 'gsc_facts_org_dimension_index');
            $table->index(['google_search_console_site_id', 'period_end'], 'gsc_facts_site_period_index');
        });

        Schema::create('google_search_console_sitemaps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('google_search_console_site_id');
            $table->string('path', 255);
            $table->string('type', 24)->nullable();
            $table->timestamp('last_submitted')->nullable();
            $table->timestamp('last_downloaded')->nullable();
            $table->boolean('is_pending')->default(false);
            $table->boolean('is_sitemap_index')->default(false);
            $table->unsignedInteger('errors')->default(0);
            $table->unsignedInteger('warnings')->default(0);
            $table->json('contents')->nullable();
            $table->timestamp('captured_at');
            $table->timestamps();

            $table->foreign('google_search_console_site_id', 'gsc_sitemaps_site_fk')
                ->references('id')
                ->on('google_search_console_sites')
                ->cascadeOnDelete();
            $table->unique(['google_search_console_site_id', 'path'], 'gsc_sitemaps_site_path_unique');
        });

        Schema::create('google_search_console_inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('google_search_console_site_id');
            $table->string('url', 500);
            $table->char('url_hash', 40);
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('queued');
            $table->string('verdict', 40)->nullable();
            $table->string('coverage_state', 80)->nullable();
            $table->string('indexing_state', 80)->nullable();
            $table->string('robots_txt_state', 80)->nullable();
            $table->string('page_fetch_state', 80)->nullable();
            $table->string('canonical_url', 500)->nullable();
            $table->timestamp('crawled_at')->nullable();
            $table->timestamp('inspected_at')->nullable();
            $table->string('error', 255)->nullable();
            $table->timestamps();

            $table->foreign('google_search_console_site_id', 'gsc_inspections_site_fk')
                ->references('id')
                ->on('google_search_console_sites')
                ->cascadeOnDelete();
            // One stored inspection per property and URL: a re-inspection replaces the older verdict.
            $table->unique(['google_search_console_site_id', 'url_hash'], 'gsc_inspections_site_url_unique');
            $table->index(['organization_id', 'status'], 'gsc_inspections_org_status_index');
            $table->index(['google_search_console_site_id', 'created_at'], 'gsc_inspections_site_created_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('google_search_console_inspections');
        Schema::dropIfExists('google_search_console_sitemaps');
        Schema::dropIfExists('google_search_console_facts');

        Schema::table('google_search_console_snapshots', function (Blueprint $table) {
            $table->dropColumn(['search_type', 'coverage', 'incomplete']);
        });

        Schema::table('google_search_console_sites', function (Blueprint $table) {
            $table->dropColumn(['search_type', 'timezone', 'last_synced_at', 'sitemaps_checked_at']);
        });
    }
};
