<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Search performance history for Google Search Console properties.
 *
 * Google Analytics keeps a full snapshot table, and Search Console needs the same home now that the
 * connector reads clicks, impressions, CTR, average position, top queries and top pages instead of
 * only proving access. Only aggregate provider figures are stored: no credential, no URL inspection
 * result and no user level data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('google_search_console_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('google_search_console_site_id');
            $table->date('period_start');
            $table->date('period_end');
            $table->timestamp('captured_at');
            $table->json('totals');
            $table->json('previous_totals')->nullable();
            $table->json('daily');
            $table->json('queries');
            $table->json('pages');
            $table->timestamps();

            $table->foreign('google_search_console_site_id', 'gsc_snapshots_site_fk')
                ->references('id')
                ->on('google_search_console_sites')
                ->cascadeOnDelete();
            $table->unique(['google_search_console_site_id', 'period_end'], 'gsc_snapshots_site_period_unique');
            $table->index(['organization_id', 'period_end'], 'gsc_snapshots_organization_period_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('google_search_console_snapshots');
    }
};
