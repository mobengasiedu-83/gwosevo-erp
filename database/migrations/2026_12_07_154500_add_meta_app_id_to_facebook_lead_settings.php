<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facebook_lead_settings', function (Blueprint $table) {
            $table->string('app_id', 64)->nullable()->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('facebook_lead_settings', function (Blueprint $table) {
            $table->dropColumn('app_id');
        });
    }
};
