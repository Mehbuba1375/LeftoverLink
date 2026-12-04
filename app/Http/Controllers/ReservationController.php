<?php

namespace App\Http\Controllers;

use App\Models\Food;
use App\Models\FoodRequest;
use App\Models\Reservation;
use App\Services\ActivityLogger;
use App\Services\AppNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReservationController extends Controller
{
    private function errorResponse(Request $request, string $message, int $status = 422)
    {
        if ($request->wantsJson()) {
            return response()->json(['message' => $message], $status);
        }

        if ($status === 403) {
            abort(403, $message);
        }

        return back()->with('error', $message);
    }

    /**
     * Consumer creates a reservation for a food item.
     * Atomically checks & decrements food quantity and creates a Pending Approval reservation.
     */
    public function store(Request $request, Food $food)
    {
        $user = auth()->user();

        if ((int) $food->user_id === (int) $user->id) {
            return $this->errorResponse($request, 'You cannot reserve your own food listing.', 403);
        }

        $validated = $request->validate([
            'quantity' => 'required|integer|min:1',
            'preferred_pickup_date' => 'nullable|date|after_or_equal:today',
            'preferred_pickup_time' => 'nullable|string',
            'notes' => 'nullable|string|max:500',
        ]);

        // Validate preferred pickup time falls within food listing's pickup window
        if (!empty($validated['preferred_pickup_time']) && $food->pickup_start_time && $food->pickup_end_time) {
            if (!$this->isTimeWithinWindow($validated['preferred_pickup_time'], $food->pickup_start_time, $food->pickup_end_time)) {
                return $this->errorResponse($request, "Selected pickup time must fall within the food listing's pickup window ({$food->pickup_window}).");
            }
        }

        $reservation = null;
        $errorMessage = null;
        $errorStatus = 422;

        DB::transaction(function () use ($food, $user, $validated, &$reservation, &$errorMessage, &$errorStatus) {
            $lockedFood = Food::where('id', $food->id)->lockForUpdate()->first();

            if (!$lockedFood || ($lockedFood->expiration_time && $lockedFood->expiration_time <= now())) {
                $errorMessage = 'This food item has expired and is no longer available.';
                return;
            }

            if ($lockedFood->quantity <= 0) {
                $errorMessage = 'This food item is out of stock.';
                return;
            }

            if ($validated['quantity'] > $lockedFood->quantity) {
                $errorMessage = 'Requested quantity exceeds available stock. Only ' . $lockedFood->quantity . ' items available.';
                return;
            }

            $existingReservation = Reservation::where('user_id', $user->id)
                ->where('food_id', $lockedFood->id)
                ->whereIn('status', Reservation::ACTIVE_STATUSES)
                ->lockForUpdate()
                ->first();

            if ($existingReservation) {
                $errorMessage = 'You already have an active reservation for this food item.';
                return;
            }

            $lockedFood->decrement('quantity', $validated['quantity']);

            $isFree = (bool) $lockedFood->donation_status || (float) $lockedFood->price <= 0;

            $reservation = Reservation::create([
                'user_id' => $user->id,
                'food_id' => $lockedFood->id,
                'quantity' => $validated['quantity'],
                'stock_deducted' => true,
                'status' => Reservation::STATUS_PENDING_APPROVAL,
                'payment_status' => $isFree ? 'not_required' : 'unpaid',
                'payment_method' => $isFree ? Reservation::PAYMENT_METHOD_FREE : null,
                'preferred_pickup_date' => $validated['preferred_pickup_date'] ?? null,
                'preferred_pickup_time' => $validated['preferred_pickup_time'] ?? null,
                'approved_pickup_date' => null,
                'approved_pickup_time' => null,
                'pickup_schedule_status' => 'pending',
                'reserved_at' => now(),
                'notes' => $validated['notes'] ?? null,
            ]);
        });

        if ($errorMessage) {
            return $this->errorResponse($request, $errorMessage, $errorStatus);
        }

        if ($reservation) {
            $reservation->load(['user', 'food.user']);
            $foodName = $reservation->food?->food_name ?? 'Food Listing';

            ActivityLogger::log(
                actor: $user,
                logName: 'reservation',
                event: 'reservation.created',
                description: "Reserved {$reservation->quantity}x {$foodName}",
                subject: $reservation,
                attributes: [
                    'food_id' => $reservation->food_id,
                    'food_name' => $foodName,
                    'quantity' => $reservation->quantity,
                    'status' => $reservation->status,
                ],
                subjectTitle: "#{$reservation->id} — {$foodName}",
                subjectTypeLabel: 'Reservation'
            );

            app(AppNotificationService::class)->dispatch(
                recipient: $reservation->food?->user,
                type: 'reservation.created',
                title: 'New Reservation Request',
                message: "{$user->name} reserved {$reservation->quantity}x {$foodName}.",
                relatedType: 'Reservation',
                relatedId: $reservation->id,
                actionUrl: route('provider.reservations')
            );
        }

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Reservation request submitted! Waiting for provider approval.',
                'food_id' => $food->id,
                'reservation_id' => $reservation?->id,
            ]);
        }

        return redirect()->route('reservations.history_dashboard')
            ->with('success', '🎉 Reservation request submitted! Waiting for provider approval.');
    }

    /**
     * Consumer or Provider cancels an active reservation.
     * Atomically restores stock once using row-level locking.
     */
    public function cancel(Request $request, Reservation $reservation)
    {
        $user = auth()->user();

        if (!$reservation->food && !$user->isAdmin() && (int) $reservation->user_id !== (int) $user->id) {
            return $this->errorResponse($request, 'Unauthorized action.', 403);
        }

        $isOwnerConsumer = (int) $reservation->user_id === (int) $user->id;
        $isOwnerProvider = $reservation->food && (int) $reservation->food->user_id === (int) $user->id;

        if (!$isOwnerConsumer && !$isOwnerProvider && !$user->isAdmin()) {
            return $this->errorResponse($request, 'Unauthorized action.', 403);
        }

        $errorMessage = null;
        $errorStatus = 422;

        DB::transaction(function () use ($reservation, $isOwnerProvider, $user, &$errorMessage, &$errorStatus) {
            $locked = Reservation::where('id', $reservation->id)->lockForUpdate()->first();

            if (!$locked || !$locked->canBeCancelled()) {
                $errorMessage = 'This reservation cannot be cancelled. It is already ' . ($locked ? $locked->status_label : 'unavailable') . '.';
                return;
            }

            if (!$isOwnerProvider && !$user->isAdmin() && $locked->hasPickupTimePassed()) {
                $errorMessage = 'This reservation cannot be cancelled because the pickup time has already passed.';
                return;
            }

            if ($locked->stock_deducted && $locked->food_id) {
                $lockedFood = Food::where('id', $locked->food_id)->lockForUpdate()->first();
                if ($lockedFood) {
                    $lockedFood->increment('quantity', $locked->quantity);
                }
            }

            $locked->update([
                'status' => Reservation::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'stock_deducted' => false,
            ]);
        });

        if ($errorMessage) {
            return $this->errorResponse($request, $errorMessage, $errorStatus);
        }

        $freshReservation = $reservation->fresh()?->load(['user', 'food.user']);
        if ($freshReservation) {
            $foodName = $freshReservation->food?->food_name ?? 'Food Listing';
            $isProviderAction = $isOwnerProvider && !$isOwnerConsumer;

            ActivityLogger::log(
                actor: $user,
                logName: 'reservation',
                event: $isProviderAction ? 'reservation.cancelled_by_provider' : 'reservation.cancelled',
                description: ($isProviderAction ? 'Provider cancelled reservation' : 'Cancelled reservation') . " for {$foodName}",
                subject: $freshReservation,
                old: ['status' => 'active'],
                attributes: ['status' => Reservation::STATUS_CANCELLED, 'quantity' => $freshReservation->quantity],
                subjectTitle: "#{$freshReservation->id} — {$foodName}",
                subjectTypeLabel: 'Reservation'
            );

            if ($isProviderAction) {
                app(AppNotificationService::class)->dispatch(
                    recipient: $freshReservation->user,
                    type: 'reservation.cancelled',
                    title: 'Reservation Cancelled by Provider',
                    message: "Your reservation for {$freshReservation->quantity}x {$foodName} was cancelled by the provider.",
                    relatedType: 'Reservation',
                    relatedId: $freshReservation->id,
                    actionUrl: route('reservations.history_dashboard')
                );
            } else {
                app(AppNotificationService::class)->dispatch(
                    recipient: $freshReservation->food?->user,
                    type: 'reservation.cancelled',
                    title: 'Reservation Cancelled',
                    message: "{$user->name} cancelled their reservation for {$freshReservation->quantity}x {$foodName}.",
                    relatedType: 'Reservation',
                    relatedId: $freshReservation->id,
                    actionUrl: route('provider.reservations')
                );
            }
        }

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Reservation cancelled successfully. The food item is now available again.',
                'reservation_id' => $reservation->id,
            ]);
        }

        return back()->with('success', 'Reservation cancelled successfully. The food item is now available again.');
    }

    /**
     * Provider approves a pending reservation.
     */
    public function approve(Request $request, Reservation $reservation)
    {
        $user = auth()->user();

        if (!$reservation->food || ((int) $reservation->food->user_id !== (int) $user->id && !$user->isAdmin())) {
            return $this->errorResponse($request, 'Unauthorized action.', 403);
        }

        $errorMessage = null;

        DB::transaction(function () use ($reservation, &$errorMessage) {
            $locked = Reservation::where('id', $reservation->id)->lockForUpdate()->first();

            if (!$locked || !$locked->canBeApproved()) {
                if ($locked && $locked->isAwaitingCustomerScheduleApproval()) {
                    $errorMessage = 'You proposed a new meetup time. Please wait for the customer to approve the meetup time first.';
                } else {
                    $errorMessage = 'This reservation cannot be approved in its current state (' . ($locked ? $locked->status_label : 'unknown') . ').';
                }
                return;
            }

            if ($locked->payment_status === 'failed' && !$locked->stock_deducted) {
                $errorMessage = 'Cannot approve this reservation because its stock hold was released.';
                return;
            }

            $locked->update([
                'status' => Reservation::STATUS_APPROVED,
                'approved_at' => now(),
                'approved_pickup_date' => $locked->preferred_pickup_date,
                'approved_pickup_time' => $locked->preferred_pickup_time,
                'pickup_schedule_status' => 'approved',
            ]);
        });

        if ($errorMessage) {
            return $this->errorResponse($request, $errorMessage);
        }

        $freshReservation = $reservation->fresh()?->load(['user', 'food']);
        if ($freshReservation) {
            $foodName = $freshReservation->food?->food_name ?? 'Food Listing';

            ActivityLogger::log(
                actor: $user,
                logName: 'reservation',
                event: 'reservation.approved',
                description: "Approved reservation #{$freshReservation->id} for {$foodName}",
                subject: $freshReservation,
                old: ['status' => Reservation::STATUS_PENDING_APPROVAL],
                attributes: ['status' => Reservation::STATUS_APPROVED, 'quantity' => $freshReservation->quantity],
                subjectTitle: "#{$freshReservation->id} — {$foodName}",
                subjectTypeLabel: 'Reservation'
            );

            app(AppNotificationService::class)->dispatch(
                recipient: $freshReservation->user,
                type: 'reservation.approved',
                title: 'Reservation Approved',
                message: "Your reservation for {$freshReservation->quantity}x {$foodName} has been approved.",
                relatedType: 'Reservation',
                relatedId: $freshReservation->id,
                actionUrl: route('reservations.history_dashboard')
            );
        }

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Reservation approved successfully!',
                'reservation_id' => $reservation->id,
                'status' => Reservation::STATUS_APPROVED,
            ]);
        }

        return back()->with('success', '✅ Reservation approved successfully!');
    }

    /**
     * Provider rejects an incoming reservation and safely restores stock once.
     */
    public function reject(Request $request, Reservation $reservation)
    {
        $user = auth()->user();

        if (!$reservation->food || ((int) $reservation->food->user_id !== (int) $user->id && !$user->isAdmin())) {
            return $this->errorResponse($request, 'Unauthorized action.', 403);
        }

        $errorMessage = null;

        DB::transaction(function () use ($reservation, &$errorMessage) {
            $locked = Reservation::where('id', $reservation->id)->lockForUpdate()->first();

            if (!$locked || !$locked->canBeRejected()) {
                $errorMessage = 'This reservation cannot be rejected in its current state (' . ($locked ? $locked->status_label : 'unknown') . ').';
                return;
            }

            if ($locked->stock_deducted && $locked->food_id) {
                $lockedFood = Food::where('id', $locked->food_id)->lockForUpdate()->first();
                if ($lockedFood) {
                    $lockedFood->increment('quantity', $locked->quantity);
                }
            }

            $locked->update([
                'status' => Reservation::STATUS_REJECTED,
                'rejected_at' => now(),
                'stock_deducted' => false,
            ]);
        });

        if ($errorMessage) {
            return $this->errorResponse($request, $errorMessage);
        }

        $freshReservation = $reservation->fresh()?->load(['user', 'food']);
        if ($freshReservation) {
            $foodName = $freshReservation->food?->food_name ?? 'Food Listing';

            ActivityLogger::log(
                actor: $user,
                logName: 'reservation',
                event: 'reservation.rejected',
                description: "Rejected reservation #{$freshReservation->id} for {$foodName}",
                subject: $freshReservation,
                old: ['status' => Reservation::STATUS_PENDING_APPROVAL],
                attributes: ['status' => Reservation::STATUS_REJECTED, 'quantity' => $freshReservation->quantity],
                subjectTitle: "#{$freshReservation->id} — {$foodName}",
                subjectTypeLabel: 'Reservation'
            );

            app(AppNotificationService::class)->dispatch(
                recipient: $freshReservation->user,
                type: 'reservation.rejected',
                title: 'Reservation Rejected',
                message: "Your reservation for {$freshReservation->quantity}x {$foodName} was rejected.",
                relatedType: 'Reservation',
                relatedId: $freshReservation->id,
                actionUrl: route('reservations.history_dashboard')
            );
        }

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Reservation rejected and stock restored.',
                'reservation_id' => $reservation->id,
                'status' => Reservation::STATUS_REJECTED,
            ]);
        }

        return back()->with('success', 'Reservation rejected and stock restored.');
    }

    /**
     * Provider marks an approved reservation as Ready for Pickup.
     */
    public function markReadyForPickup(Request $request, Reservation $reservation)
    {
        $user = auth()->user();

        if (!$reservation->food || ((int) $reservation->food->user_id !== (int) $user->id && !$user->isAdmin())) {
            return $this->errorResponse($request, 'Unauthorized action.', 403);
        }

        $errorMessage = null;

        DB::transaction(function () use ($reservation, &$errorMessage) {
            $locked = Reservation::where('id', $reservation->id)->lockForUpdate()->first();

            if (!$locked || !$locked->canBeMarkedReadyForPickup()) {
                $errorMessage = 'Only approved reservations can be marked as Ready for Pickup.';
                return;
            }

            $locked->update([
                'status' => Reservation::STATUS_READY_FOR_PICKUP,
                'ready_at' => now(),
            ]);
        });

        if ($errorMessage) {
            return $this->errorResponse($request, $errorMessage);
        }

        $freshReservation = $reservation->fresh()?->load(['user', 'food']);
        if ($freshReservation) {
            $foodName = $freshReservation->food?->food_name ?? 'Food Listing';

            ActivityLogger::log(
                actor: $user,
                logName: 'reservation',
                event: 'reservation.ready_for_pickup',
                description: "Marked reservation #{$freshReservation->id} ({$foodName}) ready for pickup",
                subject: $freshReservation,
                old: ['status' => Reservation::STATUS_APPROVED],
                attributes: ['status' => Reservation::STATUS_READY_FOR_PICKUP],
                subjectTitle: "#{$freshReservation->id} — {$foodName}",
                subjectTypeLabel: 'Reservation'
            );

            app(AppNotificationService::class)->dispatch(
                recipient: $freshReservation->user,
                type: 'reservation.ready_for_pickup',
                title: 'Ready for Pickup',
                message: "Your {$foodName} order is ready for pickup!",
                relatedType: 'Reservation',
                relatedId: $freshReservation->id,
                actionUrl: route('reservations.history_dashboard')
            );
        }

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Reservation marked as Ready for Pickup!',
                'reservation_id' => $reservation->id,
                'status' => Reservation::STATUS_READY_FOR_PICKUP,
            ]);
        }

        return back()->with('success', '📦 Reservation marked as Ready for Pickup!');
    }

    /**
     * Provider marks an approved reservation as completed (pickup confirmed).
     * Enforces payment condition: online paid OR Cash on Delivery OR free donation.
     * Does NOT alter food stock.
     */
    public function complete(Request $request, Reservation $reservation)
    {
        $user = auth()->user();

        if (!$reservation->food || ((int) $reservation->food->user_id !== (int) $user->id && !$user->isAdmin())) {
            return $this->errorResponse($request, 'Unauthorized action.', 403);
        }

        $errorMessage = null;

        DB::transaction(function () use ($reservation, &$errorMessage) {
            $locked = Reservation::where('id', $reservation->id)->lockForUpdate()->first();

            if (!$locked || !$locked->canBeCompleted()) {
                $errorMessage = 'This reservation cannot be completed. Current status: ' . ($locked ? $locked->status_label : 'unknown') . '.';
                return;
            }

            $food = $locked->food_id ? Food::where('id', $locked->food_id)->first() : null;
            if (!$locked->hasSatisfiedPaymentCondition($food)) {
                $errorMessage = 'Cannot mark as completed until the customer completes online payment or selects Cash on Delivery.';
                return;
            }

            $locked->update([
                'status' => Reservation::STATUS_COMPLETED,
                'completed_at' => now(),
            ]);
        });

        if ($errorMessage) {
            return $this->errorResponse($request, $errorMessage);
        }

        $freshReservation = $reservation->fresh()?->load(['user', 'food']);
        if ($freshReservation) {
            $foodName = $freshReservation->food?->food_name ?? 'Food Listing';

            ActivityLogger::log(
                actor: $user,
                logName: 'reservation',
                event: 'reservation.completed',
                description: "Completed pickup for reservation #{$freshReservation->id} ({$foodName})",
                subject: $freshReservation,
                attributes: ['status' => Reservation::STATUS_COMPLETED, 'quantity' => $freshReservation->quantity],
                subjectTitle: "#{$freshReservation->id} — {$foodName}",
                subjectTypeLabel: 'Reservation'
            );

            app(AppNotificationService::class)->dispatch(
                recipient: $freshReservation->user,
                type: 'reservation.completed',
                title: 'Reservation Completed',
                message: "Your pickup of {$freshReservation->quantity}x {$foodName} has been confirmed completed.",
                relatedType: 'Reservation',
                relatedId: $freshReservation->id,
                actionUrl: route('reservations.history_dashboard')
            );
        }

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Reservation marked as completed. Pickup confirmed!',
                'reservation_id' => $reservation->id,
                'status' => Reservation::STATUS_COMPLETED,
            ]);
        }

        return back()->with('success', '✅ Reservation marked as completed. Pickup confirmed!');
    }

    /**
     * Provider approves requested pickup schedule (equivalent to approving a pending reservation).
     */
    public function approveSchedule(Request $request, Reservation $reservation)
    {
        return $this->approve($request, $reservation);
    }

    /**
     * Provider proposes a different meetup date/time BEFORE approval.
     * Moves reservation to awaiting_customer_schedule_approval and blocks immediate provider approval.
     */
    public function adjustSchedule(Request $request, Reservation $reservation)
    {
        $user = auth()->user();

        if (!$reservation->food || ((int) $reservation->food->user_id !== (int) $user->id && !$user->isAdmin())) {
            return $this->errorResponse($request, 'Unauthorized action.', 403);
        }

        $validated = $request->validate([
            'adjusted_pickup_date' => 'required|date|after_or_equal:today',
            'adjusted_pickup_time' => 'required|string',
        ]);

        $food = $reservation->food;

        if ($food->pickup_start_time && $food->pickup_end_time) {
            if (!$this->isTimeWithinWindow($validated['adjusted_pickup_time'], $food->pickup_start_time, $food->pickup_end_time)) {
                return $this->errorResponse($request, "Proposed meetup time must fall within the food listing's pickup window ({$food->pickup_window}).");
            }
        }

        $errorMessage = null;

        DB::transaction(function () use ($reservation, $validated, &$errorMessage) {
            $locked = Reservation::where('id', $reservation->id)->lockForUpdate()->first();

            if (!$locked || !$locked->canProposeScheduleChange()) {
                $errorMessage = 'Meetup time cannot be changed after the reservation has already been approved or finalized.';
                return;
            }

            $locked->update([
                'status' => Reservation::STATUS_AWAITING_CUSTOMER_SCHEDULE_APPROVAL,
                'proposed_pickup_date' => $validated['adjusted_pickup_date'],
                'proposed_pickup_time' => $validated['adjusted_pickup_time'],
                'approved_pickup_date' => null,
                'approved_pickup_time' => null,
                'pickup_schedule_status' => 'adjusted',
                'schedule_proposed_at' => now(),
            ]);
        });

        if ($errorMessage) {
            return $this->errorResponse($request, $errorMessage);
        }

        $freshReservation = $reservation->fresh()?->load(['user', 'food']);
        if ($freshReservation) {
            $foodName = $freshReservation->food?->food_name ?? 'Food Listing';

            ActivityLogger::log(
                actor: $user,
                logName: 'reservation',
                event: 'reservation.schedule_adjusted',
                description: "Proposed new meetup schedule for reservation #{$freshReservation->id} ({$foodName})",
                subject: $freshReservation,
                old: [
                    'pickup_date' => $freshReservation->preferred_pickup_date?->format('Y-m-d'),
                    'pickup_time' => $freshReservation->preferred_pickup_time,
                ],
                attributes: [
                    'status' => Reservation::STATUS_AWAITING_CUSTOMER_SCHEDULE_APPROVAL,
                    'proposed_pickup_date' => $validated['adjusted_pickup_date'],
                    'proposed_pickup_time' => $validated['adjusted_pickup_time'],
                ],
                subjectTitle: "#{$freshReservation->id} — {$foodName}",
                subjectTypeLabel: 'Reservation'
            );

            app(AppNotificationService::class)->dispatch(
                recipient: $freshReservation->user,
                type: 'reservation.schedule_adjusted',
                title: 'New Meetup Time Proposed',
                message: "Provider proposed a new meetup time for {$foodName} ({$validated['adjusted_pickup_date']} at {$validated['adjusted_pickup_time']}).",
                relatedType: 'Reservation',
                relatedId: $freshReservation->id,
                actionUrl: route('reservations.history_dashboard')
            );
        }

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Proposed meetup time sent to customer for approval.',
                'status' => Reservation::STATUS_AWAITING_CUSTOMER_SCHEDULE_APPROVAL,
            ]);
        }

        return back()->with('success', '📅 Proposed meetup time sent to customer. Reservation awaits customer approval.');
    }

    /**
     * Consumer accepts the provider's latest proposed meetup time, moving reservation to approved.
     */
    public function acceptSchedule(Request $request, Reservation $reservation)
    {
        $user = auth()->user();

        if ((int) $reservation->user_id !== (int) $user->id) {
            return $this->errorResponse($request, 'Only the assigned customer can approve a proposed meetup time.', 403);
        }

        $errorMessage = null;

        DB::transaction(function () use ($reservation, $request, &$errorMessage) {
            $locked = Reservation::where('id', $reservation->id)->lockForUpdate()->first();

            if (!$locked || !$locked->isAwaitingCustomerScheduleApproval()) {
                $errorMessage = 'There is no proposed meetup schedule currently awaiting your approval.';
                return;
            }

            if (!$locked->isScheduleAdjusted() || !$locked->proposed_pickup_date) {
                $errorMessage = 'Proposed meetup time details are missing or invalid.';
                return;
            }

            if ($request->filled('schedule_proposed_at') && $locked->schedule_proposal_token !== (string) $request->input('schedule_proposed_at')) {
                $errorMessage = 'This meetup time proposal is outdated or has been replaced by a newer proposal.';
                return;
            }

            $locked->update([
                'status' => Reservation::STATUS_APPROVED,
                'approved_at' => now(),
                'approved_pickup_date' => $locked->proposed_pickup_date,
                'approved_pickup_time' => $locked->proposed_pickup_time,
                'pickup_schedule_status' => 'approved',
            ]);
        });

        if ($errorMessage) {
            return $this->errorResponse($request, $errorMessage);
        }

        $freshReservation = $reservation->fresh()?->load(['user', 'food.user']);
        if ($freshReservation) {
            $foodName = $freshReservation->food?->food_name ?? 'Food Listing';

            ActivityLogger::log(
                actor: $user,
                logName: 'reservation',
                event: 'reservation.schedule_accepted',
                description: "Accepted proposed meetup time for reservation #{$freshReservation->id} ({$foodName})",
                subject: $freshReservation,
                old: ['status' => Reservation::STATUS_AWAITING_CUSTOMER_SCHEDULE_APPROVAL],
                attributes: [
                    'status' => Reservation::STATUS_APPROVED,
                    'approved_pickup_date' => $freshReservation->approved_pickup_date?->format('Y-m-d'),
                    'approved_pickup_time' => $freshReservation->approved_pickup_time,
                ],
                subjectTitle: "#{$freshReservation->id} — {$foodName}",
                subjectTypeLabel: 'Reservation'
            );

            app(AppNotificationService::class)->dispatch(
                recipient: $freshReservation->food?->user,
                type: 'reservation.schedule_accepted',
                title: 'Meetup Schedule Accepted',
                message: "{$user->name} accepted the proposed meetup time for {$foodName}.",
                relatedType: 'Reservation',
                relatedId: $freshReservation->id,
                actionUrl: route('provider.reservations')
            );
        }

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Meetup time approved! Your reservation is now approved.',
                'status' => Reservation::STATUS_APPROVED,
            ]);
        }

        return back()->with('success', '✅ Meetup time approved! Your reservation is now approved. Please choose a payment method if required.');
    }

    /**
     * Consumer chooses Cash on Delivery after provider approval.
     */
    public function selectCashOnDelivery(Request $request, Reservation $reservation)
    {
        $user = auth()->user();

        if ((int) $reservation->user_id !== (int) $user->id) {
            return $this->errorResponse($request, 'Only the assigned customer can select a payment method.', 403);
        }

        $errorMessage = null;

        DB::transaction(function () use ($reservation, &$errorMessage) {
            $locked = Reservation::where('id', $reservation->id)->lockForUpdate()->first();

            if (!$locked || !in_array($locked->status, [Reservation::STATUS_APPROVED, Reservation::STATUS_READY_FOR_PICKUP], true)) {
                $errorMessage = 'Payment method can only be selected after the reservation has been approved.';
                return;
            }

            $food = $locked->food_id ? Food::where('id', $locked->food_id)->first() : null;
            if (!$food || $food->donation_status || (float) $food->price <= 0) {
                $errorMessage = 'Free donation items do not require payment selection.';
                return;
            }

            if ($locked->payment_status === 'paid') {
                $errorMessage = 'This reservation has already been paid online.';
                return;
            }

            // Cancel any abandoned/unvalidated pending online payment attempts without touching food stock
            \App\Models\Payment::where('reservation_id', $locked->id)
                ->where('status', \App\Models\Payment::STATUS_PENDING)
                ->update([
                    'status' => \App\Models\Payment::STATUS_CANCELLED,
                ]);

            $locked->update([
                'payment_method' => Reservation::PAYMENT_METHOD_COD,
                'payment_status' => 'unpaid',
            ]);
        });

        if ($errorMessage) {
            return $this->errorResponse($request, $errorMessage);
        }

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Cash on Delivery selected. Payment is due at pickup.',
                'payment_method' => Reservation::PAYMENT_METHOD_COD,
            ]);
        }

        return back()->with('success', '💵 Cash on Delivery selected! Payment is due on pickup.');
    }

    /**
     * Consumer views their reservation history (all statuses).
     */
    public function consumerHistory()
    {
        $user = auth()->user();

        $reservations = Reservation::where('user_id', $user->id)
            ->with(['food.user', 'payment', 'review'])
            ->latest('reserved_at')
            ->get();

        $stats = [
            'total' => $reservations->count(),
            'active' => $reservations->filter(fn($r) => $r->isActive())->count(),
            'pending_approval' => $reservations->where('status', Reservation::STATUS_PENDING_APPROVAL)->count(),
            'awaiting_schedule' => $reservations->where('status', Reservation::STATUS_AWAITING_CUSTOMER_SCHEDULE_APPROVAL)->count(),
            'approved' => $reservations->where('status', Reservation::STATUS_APPROVED)->count(),
            'ready_for_pickup' => $reservations->where('status', Reservation::STATUS_READY_FOR_PICKUP)->count(),
            'completed' => $reservations->where('status', Reservation::STATUS_COMPLETED)->count(),
            'cancelled' => $reservations->whereIn('status', [Reservation::STATUS_CANCELLED, Reservation::STATUS_REJECTED])->count(),
        ];

        return view('reservations.index', compact('reservations', 'stats'));
    }

    /**
     * Provider views incoming reservations on their food items.
     */
    public function providerReservations()
    {
        $user = auth()->user();

        $foodIds = Food::where('user_id', $user->id)->pluck('id');

        $reservations = Reservation::whereIn('food_id', $foodIds)
            ->with(['user', 'food', 'payment'])
            ->latest('reserved_at')
            ->get();

        $stats = [
            'total' => Reservation::whereIn('food_id', $foodIds)->count(),
            'active' => Reservation::whereIn('food_id', $foodIds)
                ->whereIn('status', Reservation::ACTIVE_STATUSES)
                ->count(),
            'completed' => Reservation::whereIn('food_id', $foodIds)
                ->where('status', Reservation::STATUS_COMPLETED)
                ->count(),
            'cancelled' => Reservation::whereIn('food_id', $foodIds)
                ->whereIn('status', [Reservation::STATUS_CANCELLED, Reservation::STATUS_REJECTED])
                ->count(),
        ];

        $ngoRequests = FoodRequest::whereIn('food_id', $foodIds)
            ->with(['food', 'user'])
            ->latest()
            ->get();

        $ngoStats = [
            'total' => FoodRequest::whereIn('food_id', $foodIds)->count(),
            'active' => FoodRequest::whereIn('food_id', $foodIds)
                ->whereIn('status', FoodRequest::ACTIVE_STATUSES)
                ->count(),
            'pending' => FoodRequest::whereIn('food_id', $foodIds)
                ->where('status', FoodRequest::STATUS_PENDING)
                ->count(),
            'awaiting_schedule' => FoodRequest::whereIn('food_id', $foodIds)
                ->where('status', FoodRequest::STATUS_AWAITING_NGO_SCHEDULE_APPROVAL)
                ->count(),
            'approved' => FoodRequest::whereIn('food_id', $foodIds)
                ->where('status', FoodRequest::STATUS_APPROVED)
                ->count(),
            'ready_for_pickup' => FoodRequest::whereIn('food_id', $foodIds)
                ->where('status', FoodRequest::STATUS_READY_FOR_PICKUP)
                ->count(),
            'completed' => FoodRequest::whereIn('food_id', $foodIds)
                ->where('status', FoodRequest::STATUS_COMPLETED)
                ->count(),
            'cancelled' => FoodRequest::whereIn('food_id', $foodIds)
                ->whereIn('status', [FoodRequest::STATUS_REJECTED, FoodRequest::STATUS_CANCELLED])
                ->count(),
        ];

        return view('reservations.provider', compact('reservations', 'stats', 'ngoRequests', 'ngoStats'));
    }

    /**
     * Provider cancels an incoming reservation on their food listing.
     */
    public function providerCancel(Request $request, Reservation $reservation)
    {
        return $this->cancel($request, $reservation);
    }

    /**
     * Private helper to check if selected time is within start and end time window.
     */
    private function isTimeWithinWindow(string $selectedTime, string $startTime, string $endTime): bool
    {
        $selected = \Carbon\Carbon::parse($selectedTime)->format('H:i');
        $start = \Carbon\Carbon::parse($startTime)->format('H:i');
        $end = \Carbon\Carbon::parse($endTime)->format('H:i');

        return $selected >= $start && $selected <= $end;
    }
}
