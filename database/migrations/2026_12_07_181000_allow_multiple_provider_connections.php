<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('google_analytics_connections', function (Blueprint $table) {
            $table->unique(['organization_id', 'property_id'], 'ga_connections_org_property_unique');
            $table->dropUnique('google_analytics_connections_organization_id_unique');
        });

        Schema::table('hubspot_connections', function (Blueprint $table) {
            $table->text('refresh_token')->nullable()->change();
            $table->unique(['organization_id', 'portal_id'], 'hubspot_connections_org_portal_unique');
            $table->dropUnique('hubspot_connections_organization_id_unique');
        });

        Schema::table('google_ads_lead_settings', function (Blueprint $table) {
            $table->index('organization_id', 'google_ads_lead_settings_org_index');
        });
        Schema::table('google_ads_lead_settings', function (Blueprint $table) {
            $table->string('name', 160)->nullable();
            $table->dropUnique('google_ads_lead_settings_organization_id_unique');
        });
        DB::table('google_ads_lead_settings')
            ->whereNull('name')
            ->update(['name' => 'Google Ads Lead Form']);

        Schema::table('linkedin_lead_settings', function (Blueprint $table) {
            $table->unique(['organization_id', 'owner_urn'], 'linkedin_lead_settings_org_owner_unique');
            $table->dropUnique('linkedin_lead_settings_organization_id_unique');
        });

        Schema::table('snapchat_lead_settings', function (Blueprint $table) {
            $table->unique(['organization_id', 'ad_account_id', 'form_id'], 'snapchat_lead_settings_org_form_unique');
            $table->dropUnique('snapchat_lead_settings_organization_id_unique');
        });
    }

    public function down(): void
    {
        foreach ([
            'google_analytics_connections',
            'hubspot_connections',
            'google_ads_lead_settings',
            'linkedin_lead_settings',
            'snapchat_lead_settings',
        ] as $tableName) {
            if (DB::table($tableName)
                ->select('organization_id')
                ->groupBy('organization_id')
                ->havingRaw('COUNT(*) > 1')
                ->exists()) {
                throw new \RuntimeException("Cannot roll back {$tableName}: multiple organization connections must be removed first.");
            }
        }
        if (DB::table('hubspot_connections')->whereNull('refresh_token')->exists()) {
            throw new \RuntimeException('Cannot roll back HubSpot connections while an account has no refresh token.');
        }

        Schema::table('google_analytics_connections', function (Blueprint $table) {
            $table->unique('organization_id', 'google_analytics_connections_organization_id_unique');
            $table->dropUnique('ga_connections_org_property_unique');
        });

        Schema::table('hubspot_connections', function (Blueprint $table) {
            $table->text('refresh_token')->nullable(false)->change();
            $table->unique('organization_id', 'hubspot_connections_organization_id_unique');
            $table->dropUnique('hubspot_connections_org_portal_unique');
        });

        Schema::table('google_ads_lead_settings', function (Blueprint $table) {
            $table->unique('organization_id', 'google_ads_lead_settings_organization_id_unique');
            $table->dropIndex('google_ads_lead_settings_org_index');
            $table->dropColumn('name');
        });

        Schema::table('linkedin_lead_settings', function (Blueprint $table) {
            $table->unique('organization_id', 'linkedin_lead_settings_organization_id_unique');
            $table->dropUnique('linkedin_lead_settings_org_owner_unique');
        });

        Schema::table('snapchat_lead_settings', function (Blueprint $table) {
            $table->unique('organization_id', 'snapchat_lead_settings_organization_id_unique');
            $table->dropUnique('snapchat_lead_settings_org_form_unique');
        });
    }
};
