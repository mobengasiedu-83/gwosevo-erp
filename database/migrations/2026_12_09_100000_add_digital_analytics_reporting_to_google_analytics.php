<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('google_analytics_connections', function (Blueprint $table) {
            $table->string('product_name', 120)->nullable()->after('property_id');
            $table->string('platform', 20)->nullable()->after('product_name');
            $table->string('business_owner', 120)->nullable()->after('platform');
            $table->string('technical_owner', 120)->nullable()->after('business_owner');
            $table->string('sync_frequency', 20)->default('manual')->after('technical_owner');
            $table->timestamp('last_synced_at')->nullable()->after('last_reported_at');
            $table->string('last_error', 255)->nullable()->after('last_synced_at');
        });

        Schema::create('google_analytics_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('google_analytics_connection_id');
            $table->date('period_start');
            $table->date('period_end');
            $table->timestamp('captured_at');
            $table->json('totals');
            $table->json('previous_totals')->nullable();
            $table->json('channels');
            $table->json('trend');
            $table->timestamps();

            $table->foreign('google_analytics_connection_id', 'ga_snapshots_connection_fk')
                ->references('id')
                ->on('google_analytics_connections')
                ->cascadeOnDelete();
            $table->unique(['google_analytics_connection_id', 'period_end'], 'ga_snapshots_connection_period_unique');
            $table->index(['organization_id', 'period_end'], 'ga_snapshots_organization_period_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('google_analytics_snapshots');

        Schema::table('google_analytics_connections', function (Blueprint $table) {
            $table->dropColumn([
                'product_name',
                'platform',
                'business_owner',
                'technical_owner',
                'sync_frequency',
                'last_synced_at',
                'last_error',
            ]);
        });
    }
};
