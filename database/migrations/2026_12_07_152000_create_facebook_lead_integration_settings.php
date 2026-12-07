<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('facebook_lead_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->text('app_secret')->nullable();
            $table->text('webhook_verify_token')->nullable();
            $table->string('graph_api_version', 16)->default('v25.0');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('facebook_lead_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('page_id', 64)->unique();
            $table->string('page_name', 160);
            $table->text('access_token');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['organization_id', 'page_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facebook_lead_pages');
        Schema::dropIfExists('facebook_lead_settings');
    }
};
