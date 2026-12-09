<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Organization-scoped connector rows keep their saved credentials and history when disabled.
     * Only new provider activity (webhooks, imports, reports and scheduled syncs) stops.
     */
    private const TABLES = [
        'google_analytics_connections',
        'hubspot_connections',
        'facebook_lead_pages',
        'google_ads_lead_settings',
        'whatsapp_business_numbers',
        'linkedin_lead_settings',
        'snapchat_lead_settings',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->boolean('is_active')->default(true)->after('organization_id')->index();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('is_active');
            });
        }
    }
};
