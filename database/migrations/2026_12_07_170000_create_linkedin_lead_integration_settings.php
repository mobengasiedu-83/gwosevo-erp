<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('linkedin_lead_app_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->text('app_secret');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('linkedin_lead_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('access_token');
            $table->string('owner_urn', 120);
            $table->uuid('webhook_id')->unique();
            $table->text('webhook_key');
            $table->string('subscription_id', 100)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('linkedin_lead_settings');
        Schema::dropIfExists('linkedin_lead_app_settings');
    }
};
