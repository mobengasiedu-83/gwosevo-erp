<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('calendar_sync_app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20)->unique();
            $table->string('client_id', 255);
            $table->text('client_secret');
            $table->timestamps();
        });

        Schema::create('calendar_sync_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20);
            $table->string('provider_account_id', 255);
            $table->text('account_email')->nullable();
            $table->text('access_token');
            $table->text('refresh_token');
            $table->timestamp('token_expires_at')->nullable();
            $table->text('sync_cursor')->nullable();
            $table->timestamp('sync_window_start')->nullable();
            $table->timestamp('sync_window_end')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'user_id', 'provider'], 'calendar_sync_connection_scope_unique');
        });

        Schema::create('calendar_event_sync_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connection_id')->constrained('calendar_sync_connections')->cascadeOnDelete();
            $table->foreignId('local_event_id')->nullable()->constrained('workspace_calendar_events')->nullOnDelete();
            $table->string('source_type', 20);
            $table->string('source_id', 191);
            $table->text('remote_event_id')->nullable();
            $table->char('remote_event_key', 64)->nullable();
            $table->char('local_hash', 64)->nullable();
            $table->char('remote_hash', 64)->nullable();
            $table->timestamp('remote_updated_at')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
            $table->unique(['connection_id', 'source_type', 'source_id'], 'calendar_sync_source_unique');
            $table->unique(['connection_id', 'remote_event_key'], 'calendar_sync_remote_unique');
            $table->index(['connection_id', 'source_type', 'local_event_id'], 'calendar_sync_local_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('calendar_event_sync_mappings');
        Schema::dropIfExists('calendar_sync_connections');
        Schema::dropIfExists('calendar_sync_app_settings');
    }
};
