<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Replace status-wide unique constraint with pending-only uniqueness
     * so historical approved and rejected NGO requests are preserved.
     */
    public function up(): void
    {
        $driver = DB::getDriverName();

        // Ensure standalone indexes exist for foreign keys before dropping composite unique index on MySQL/TiDB.
        if (!Schema::hasIndex('food_requests', ['user_id']) && !Schema::hasIndex('food_requests', 'food_requests_user_id_idx')) {
            Schema::table('food_requests', function (Blueprint $table) {
                $table->index('user_id', 'food_requests_user_id_idx');
            });
        }

        if (!Schema::hasIndex('food_requests', ['food_id']) && !Schema::hasIndex('food_requests', 'food_requests_food_id_idx')) {
            Schema::table('food_requests', function (Blueprint $table) {
                $table->index('food_id', 'food_requests_food_id_idx');
            });
        }

        if (Schema::hasIndex('food_requests', 'unique_pending_ngo_request', 'unique')) {
            if ($driver === 'sqlite') {
                DB::statement('DROP INDEX unique_pending_ngo_request');
            } else {
                Schema::table('food_requests', function (Blueprint $table) {
                    $table->dropUnique('unique_pending_ngo_request');
                });
            }
        }

        if (!Schema::hasColumn('food_requests', 'pending_lock_key')) {
            Schema::table('food_requests', function (Blueprint $table) {
                $table->string('pending_lock_key')->nullable()->after('status');
            });
        }

        if (
            Schema::hasColumn('food_requests', 'pending_lock_key')
            && !Schema::hasIndex('food_requests', 'unique_pending_ngo_request_key')
            && !Schema::hasIndex('food_requests', ['pending_lock_key'], 'unique')
        ) {
            Schema::table('food_requests', function (Blueprint $table) {
                $table->unique('pending_lock_key', 'unique_pending_ngo_request_key');
            });
        }

        // Backfill pending_lock_key exclusively for currently pending requests
        DB::table('food_requests')
            ->where('status', 'pending')
            ->orderBy('id')
            ->chunkById(100, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('food_requests')
                        ->where('id', $row->id)
                        ->update(['pending_lock_key' => $row->user_id . ':' . $row->food_id]);
                }
            });
    }

    /**
     * Reverse the additive migration.
     */
    public function down(): void
    {
        if (Schema::hasColumn('food_requests', 'pending_lock_key')) {
            $driver = DB::getDriverName();
            if (Schema::hasIndex('food_requests', 'unique_pending_ngo_request_key', 'unique')) {
                if ($driver === 'sqlite') {
                    DB::statement('DROP INDEX unique_pending_ngo_request_key');
                } else {
                    Schema::table('food_requests', function (Blueprint $table) {
                        $table->dropUnique('unique_pending_ngo_request_key');
                    });
                }
            }

            Schema::table('food_requests', function (Blueprint $table) {
                $table->dropColumn('pending_lock_key');
            });
        }
    }
};
