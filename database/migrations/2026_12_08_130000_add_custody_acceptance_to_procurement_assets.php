<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('procurement_assets', function (Blueprint $table) {
            $table->timestamp('custody_assigned_at')->nullable()->after('assigned_to');
            $table->timestamp('custody_accepted_at')->nullable()->after('custody_assigned_at');
            $table->string('custody_acceptance_note', 500)->nullable()->after('custody_accepted_at');
            $table->index(['assigned_to', 'custody_accepted_at'], 'procurement_assets_custody_acceptance_idx');
        });

        // Custody that existed before this feature is treated as already confirmed:
        // there is no handover moment to email or accept retroactively.
        DB::table('procurement_assets')->whereNotNull('assigned_to')->update([
            'custody_assigned_at' => DB::raw('updated_at'),
            'custody_accepted_at' => DB::raw('updated_at'),
        ]);
    }

    public function down(): void
    {
        Schema::table('procurement_assets', function (Blueprint $table) {
            $table->dropIndex('procurement_assets_custody_acceptance_idx');
            $table->dropColumn(['custody_assigned_at', 'custody_accepted_at', 'custody_acceptance_note']);
        });
    }
};
