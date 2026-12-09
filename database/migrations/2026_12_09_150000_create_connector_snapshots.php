<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-connection figure history for the read-only marketing connectors.
 *
 * The connection row only keeps the latest access check. Keeping every check here lets the
 * connector report screens show a trend and a change against the previous reading without asking
 * the provider for history it does not expose.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('connector_snapshots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 60);
            $table->unsignedBigInteger('marketing_platform_connection_id');
            $table->string('source', 20)->default('check');
            $table->timestamp('captured_at');
            $table->string('summary', 255)->nullable();
            $table->json('figures');
            $table->timestamps();

            $table->foreign('marketing_platform_connection_id', 'connector_snapshots_connection_fk')
                ->references('id')
                ->on('marketing_platform_connections')
                ->cascadeOnDelete();
            $table->index(['marketing_platform_connection_id', 'captured_at'], 'connector_snapshots_connection_index');
            $table->index(['organization_id', 'provider', 'captured_at'], 'connector_snapshots_org_provider_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('connector_snapshots');
    }
};
