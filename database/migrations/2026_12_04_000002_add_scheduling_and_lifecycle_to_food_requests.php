<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Extend food_requests lifecycle statuses, stock tracking, and two-party pickup scheduling columns.
     * Additive and backward-compatible with all existing NGO request records.
     */
    public function up(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            if (!Schema::hasColumn('food_requests', 'status_tmp')) {
                Schema::table('food_requests', function (Blueprint $table) {
                    $table->string('status_tmp', 50)->default('pending')->after('quantity');
                });
            }

            DB::table('food_requests')->update([
                'status_tmp' => DB::raw('CAST(`status` AS CHAR)'),
            ]);

            Schema::table('food_requests', function (Blueprint $table) {
                $table->dropColumn('status');
            });

            Schema::table('food_requests', function (Blueprint $table) {
                $table->renameColumn('status_tmp', 'status');
            });

            Schema::table('food_requests', function (Blueprint $table) {
                $table->boolean('stock_deducted')->default(false)->after('quantity');
                $table->date('preferred_pickup_date')->nullable()->after('notes');
                $table->time('preferred_pickup_time')->nullable()->after('preferred_pickup_date');
                $table->date('proposed_pickup_date')->nullable()->after('preferred_pickup_time');
                $table->time('proposed_pickup_time')->nullable()->after('proposed_pickup_date');
                $table->date('approved_pickup_date')->nullable()->after('proposed_pickup_time');
                $table->time('approved_pickup_time')->nullable()->after('approved_pickup_date');
                $table->string('pickup_schedule_status', 30)->default('pending')->after('approved_pickup_time');
                $table->timestamp('schedule_proposed_at')->nullable()->after('pickup_schedule_status');
                $table->timestamp('ready_at')->nullable()->after('approved_at');
                $table->timestamp('completed_at')->nullable()->after('ready_at');
                $table->timestamp('cancelled_at')->nullable()->after('rejected_at');
            });
        } else {
            Schema::table('food_requests', function (Blueprint $table) {
                $table->string('status', 50)->default('pending')->change();
                $table->boolean('stock_deducted')->default(false)->after('quantity');
                $table->date('preferred_pickup_date')->nullable()->after('notes');
                $table->time('preferred_pickup_time')->nullable()->after('preferred_pickup_date');
                $table->date('proposed_pickup_date')->nullable()->after('preferred_pickup_time');
                $table->time('proposed_pickup_time')->nullable()->after('proposed_pickup_date');
                $table->date('approved_pickup_date')->nullable()->after('proposed_pickup_time');
                $table->time('approved_pickup_time')->nullable()->after('approved_pickup_date');
                $table->string('pickup_schedule_status', 30)->default('pending')->after('approved_pickup_time');
                $table->timestamp('schedule_proposed_at')->nullable()->after('pickup_schedule_status');
                $table->timestamp('ready_at')->nullable()->after('approved_at');
                $table->timestamp('completed_at')->nullable()->after('ready_at');
                $table->timestamp('cancelled_at')->nullable()->after('rejected_at');
            });
        }

        // Historical approved requests already decremented food stock when approved.
        DB::table('food_requests')
            ->where('status', 'approved')
            ->update([
                'stock_deducted' => true,
                'pickup_schedule_status' => 'approved',
            ]);
    }

    /**
     * Reverse the additive columns cleanly.
     */
    public function down(): void
    {
        Schema::table('food_requests', function (Blueprint $table) {
            $table->dropColumn([
                'stock_deducted',
                'preferred_pickup_date',
                'preferred_pickup_time',
                'proposed_pickup_date',
                'proposed_pickup_time',
                'approved_pickup_date',
                'approved_pickup_time',
                'pickup_schedule_status',
                'schedule_proposed_at',
                'ready_at',
                'completed_at',
                'cancelled_at',
            ]);
        });
    }
};
