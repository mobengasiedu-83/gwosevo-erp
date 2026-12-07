<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('snapchat_lead_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('access_token');
            $table->string('ad_account_id', 64);
            $table->string('form_id', 64);
            $table->string('form_name', 160);
            $table->uuid('webhook_id')->unique();
            $table->string('integration_id', 100)->nullable();
            $table->text('webhook_secret')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('snapchat_lead_settings');
    }
};
