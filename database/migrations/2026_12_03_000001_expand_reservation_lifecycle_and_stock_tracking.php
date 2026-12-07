<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Expand reservation status lifecycle and add stock_deducted tracking.
     * Additive and backward-compatible with existing 'reserved', 'completed', and 'cancelled' rows.
     */
    public function up(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            if (!Schema::hasColumn('reservations', 'status_tmp')) {
                Schema::table('reservations', function (Blueprint $table) {
                    $table->string('status_tmp', 50)->default('pending_approval')->after('quantity');
                });
            }

            DB::table('reservations')->update([
                'status_tmp' => DB::raw('CAST(`status` AS CHAR)'),
            ]);

            Schema::table('reservations', function (Blueprint $table) {
                $table->dropColumn('status');
            });

            Schema::table('reservations', function (Blueprint $table) {
                $table->renameColumn('status_tmp', 'status');
            });

            Schema::table('reservations', function (Blueprint $table) {
                $table->boolean('stock_deducted')->default(true)->after('quantity');
                $table->timestamp('approved_at')->nullable()->after('reserved_at');
                $table->timestamp('ready_at')->nullable()->after('approved_at');
                $table->timestamp('rejected_at')->nullable()->after('cancelled_at');
            });
        } else {
            Schema::table('reservations', function (Blueprint $table) {
                $table->string('status', 50)->default('pending_approval')->change();
                $table->boolean('stock_deducted')->default(true)->after('quantity');
                $table->timestamp('approved_at')->nullable()->after('reserved_at');
                $table->timestamp('ready_at')->nullable()->after('approved_at');
                $table->timestamp('rejected_at')->nullable()->after('cancelled_at');
            });
        }

        // Existing cancelled reservations already had their stock restored.
        DB::table('reservations')
            ->whereIn('status', ['cancelled', 'rejected'])
            ->update(['stock_deducted' => false]);
    }

    /**
     * Reverse the additive columns while preserving existing records.
     */
    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn(['stock_deducted', 'approved_at', 'ready_at', 'rejected_at']);
        });
    }
};
