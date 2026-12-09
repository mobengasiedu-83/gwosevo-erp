<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('google_search_console_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_active')->default(true)->index();
            $table->string('site_url', 255);
            $table->string('product_name', 120)->nullable();
            $table->text('refresh_token')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'site_url'], 'gsc_sites_organization_site_unique');
            $table->index(['organization_id', 'is_active'], 'gsc_sites_organization_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('google_search_console_sites');
    }
};
