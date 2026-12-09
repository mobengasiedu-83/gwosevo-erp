<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1 channel filter: a stored report block is now keyed by the default channel group it was
 * limited to.
 *
 * The column is additive and defaults to an empty string, so every block stored before this
 * migration keeps its meaning: an empty filter key is the unfiltered read of the period. The unique
 * index grows to include the filter key, so a filtered read and an unfiltered read of the same
 * period are stored side by side instead of replacing each other.
 */
return new class extends Migration
{
    private const TABLE = 'google_analytics_report_snapshots';

    private const INDEX = 'ga_report_snapshots_unique';

    /** The replacement index, created before the original is dropped. */
    private const FILTERED_INDEX = 'ga_report_snapshots_filtered_unique';

    public function up(): void
    {
        if (! Schema::hasColumn(self::TABLE, 'filter_key')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->string('filter_key', 120)->default('')->after('block');
            });
        }

        // MySQL refuses to drop the unique index the foreign key currently relies on, so the wider
        // index is created first. It also starts with the connection id, so it satisfies the key.
        if (! Schema::hasIndex(self::TABLE, self::FILTERED_INDEX)) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->unique(
                    ['google_analytics_connection_id', 'report', 'block', 'filter_key', 'period_start', 'period_end'],
                    self::FILTERED_INDEX
                );
            });
        }

        if (Schema::hasIndex(self::TABLE, self::INDEX)) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->dropUnique(self::INDEX);
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasIndex(self::TABLE, self::INDEX)) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->unique(
                    ['google_analytics_connection_id', 'report', 'block', 'period_start', 'period_end'],
                    self::INDEX
                );
            });
        }

        if (Schema::hasIndex(self::TABLE, self::FILTERED_INDEX)) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->dropUnique(self::FILTERED_INDEX);
            });
        }

        if (Schema::hasColumn(self::TABLE, 'filter_key')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->dropColumn('filter_key');
            });
        }
    }
};
