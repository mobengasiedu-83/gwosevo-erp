<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('microsoft_graph_app_settings', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id', 255);
            $table->string('client_id', 255);
            $table->text('client_secret');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('microsoft_graph_app_settings');
    }
};
