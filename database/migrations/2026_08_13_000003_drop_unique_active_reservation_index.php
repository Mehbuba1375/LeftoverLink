<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Ensure standalone indexes exist for foreign keys before dropping composite unique_active_reservation on MySQL/TiDB.
        if (!Schema::hasIndex('reservations', ['user_id']) && !Schema::hasIndex('reservations', 'reservations_user_id_idx')) {
            Schema::table('reservations', function (Blueprint $table) {
                $table->index('user_id', 'reservations_user_id_idx');
            });
        }

        if (!Schema::hasIndex('reservations', ['food_id']) && !Schema::hasIndex('reservations', 'reservations_food_id_idx')) {
            Schema::table('reservations', function (Blueprint $table) {
                $table->index('food_id', 'reservations_food_id_idx');
            });
        }

        if (Schema::hasIndex('reservations', 'unique_active_reservation')) {
            if (DB::getDriverName() === 'sqlite') {
                DB::statement('DROP INDEX unique_active_reservation');
            } else {
                Schema::table('reservations', function (Blueprint $table) {
                    $table->dropUnique('unique_active_reservation');
                });
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasIndex('reservations', 'unique_active_reservation')) {
            return;
        }

        $hasDuplicates = DB::table('reservations')
            ->select('user_id', 'food_id', 'status')
            ->groupBy('user_id', 'food_id', 'status')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasDuplicates) {
            throw new \RuntimeException(
                'Cannot restore unique_active_reservation index during rollback because duplicate (user_id, food_id, status) reservation records exist.'
            );
        }

        Schema::table('reservations', function (Blueprint $table) {
            $table->unique(['user_id', 'food_id', 'status'], 'unique_active_reservation');
        });
    }
};
