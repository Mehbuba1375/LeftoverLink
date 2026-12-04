<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add payment_method and proposed meetup schedule columns to reservations.
     */
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->string('payment_method', 30)->nullable()->after('payment_status');
            $table->date('proposed_pickup_date')->nullable()->after('preferred_pickup_time');
            $table->time('proposed_pickup_time')->nullable()->after('proposed_pickup_date');
            $table->timestamp('schedule_proposed_at')->nullable()->after('pickup_schedule_status');
        });

        // Backfill historical records safely without losing payment/schedule history.
        DB::table('reservations')
            ->where('payment_status', 'paid')
            ->whereNull('payment_method')
            ->update(['payment_method' => 'sslcommerz']);

        DB::table('reservations')
            ->where('payment_status', 'not_required')
            ->whereNull('payment_method')
            ->update(['payment_method' => 'free']);
    }

    /**
     * Reverse the additive columns.
     */
    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropColumn([
                'payment_method',
                'proposed_pickup_date',
                'proposed_pickup_time',
                'schedule_proposed_at',
            ]);
        });
    }
};
