<?php

namespace App\Console\Commands;

use App\Models\Reservation;
use App\Services\AppNotificationService;
use Illuminate\Console\Command;

class SendPickupReminders extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'app:send-pickup-reminders';

    /**
     * The console command description.
     */
    protected $description = 'Send in-app and push pickup reminders for reservations scheduled for tomorrow';

    /**
     * Execute the console command.
     */
    public function handle(AppNotificationService $notifications): int
    {
        $tomorrow = now()->addDay()->toDateString();

        $reservations = Reservation::whereIn('status', Reservation::ACTIVE_STATUSES)
            ->whereDate('approved_pickup_date', $tomorrow)
            ->with(['user', 'food'])
            ->get();

        if ($reservations->isEmpty()) {
            $this->info('No pickup reminders to send for tomorrow.');
            return Command::SUCCESS;
        }

        $sent = 0;

        foreach ($reservations as $reservation) {
            try {
                $foodName = $reservation->food?->food_name ?? 'surplus food';
                $window = $reservation->food?->pickup_window ?? 'scheduled window';

                $notifications->dispatch(
                    recipient: $reservation->user,
                    type: 'reservation.pickup_reminder',
                    title: 'Pickup Reminder for Tomorrow',
                    message: "Reminder: pick up your {$foodName} tomorrow ({$window}).",
                    relatedType: 'Reservation',
                    relatedId: $reservation->id,
                    actionUrl: route('reservations.history_dashboard')
                );

                $sent++;
                $this->line("Reminder sent to {$reservation->user?->name} for \"{$foodName}\".");
            } catch (\Throwable $e) {
                $this->error("Failed to send reminder for reservation #{$reservation->id}: {$e->getMessage()}");
            }
        }

        $this->info("Pickup reminders sent: {$sent}/{$reservations->count()}.");

        return Command::SUCCESS;
    }
}
