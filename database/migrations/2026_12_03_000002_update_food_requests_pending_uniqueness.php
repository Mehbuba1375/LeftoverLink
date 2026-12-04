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

        if ($driver === 'sqlite') {
            DB::statement('DROP INDEX IF EXISTS unique_pending_ngo_request');
        } else {
            // Ensure an explicit index exists on user_id before dropping composite index in InnoDB
            try {
                Schema::table('food_requests', function (Blueprint $table) {
                    $table->index('user_id', 'food_requests_user_id_idx');
                });
            } catch (\Throwable $e) {
                // Index may already exist
            }

            try {
                Schema::table('food_requests', function (Blueprint $table) {
                    $table->dropUnique('unique_pending_ngo_request');
                });
            } catch (\Throwable $e) {
                // Index may already be absent
            }
        }

        if (!Schema::hasColumn('food_requests', 'pending_lock_key')) {
            Schema::table('food_requests', function (Blueprint $table) {
                $table->string('pending_lock_key')->nullable()->unique('unique_pending_ngo_request_key')->after('status');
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
            if ($driver === 'sqlite') {
                DB::statement('DROP INDEX IF EXISTS unique_pending_ngo_request_key');
            } else {
                try {
                    Schema::table('food_requests', function (Blueprint $table) {
                        $table->dropUnique('unique_pending_ngo_request_key');
                    });
                } catch (\Throwable $e) {
                    // Ignore
                }
            }

            Schema::table('food_requests', function (Blueprint $table) {
                $table->dropColumn('pending_lock_key');
            });
        }
    }
};
