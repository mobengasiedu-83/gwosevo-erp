<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketing_platform_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 60);
            $table->string('account_identifier', 190);
            $table->string('label', 120)->nullable();
            $table->text('credentials');
            $table->boolean('is_active')->default(true);
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('last_checked_at')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->json('last_summary')->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'provider', 'account_identifier'], 'marketing_platform_connections_unique');
            $table->index(['organization_id', 'is_active'], 'marketing_platform_connections_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_platform_connections');
    }
};
