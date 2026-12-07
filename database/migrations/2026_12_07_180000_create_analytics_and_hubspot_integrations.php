<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('google_analytics_app_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('client_id', 255);
            $table->text('client_secret');
            $table->timestamps();
        });

        Schema::create('google_analytics_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('property_id', 32);
            $table->text('refresh_token')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('last_reported_at')->nullable();
            $table->timestamps();
        });

        Schema::create('hubspot_app_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->string('client_id', 255);
            $table->text('client_secret');
            $table->timestamps();
        });

        Schema::create('hubspot_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('portal_id', 32)->nullable();
            $table->text('refresh_token');
            $table->string('next_after', 255)->nullable();
            $table->boolean('import_complete')->default(false);
            $table->timestamp('last_imported_at')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hubspot_connections');
        Schema::dropIfExists('hubspot_app_settings');
        Schema::dropIfExists('google_analytics_connections');
        Schema::dropIfExists('google_analytics_app_settings');
    }
};
