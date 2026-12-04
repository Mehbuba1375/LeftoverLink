<?php

namespace App\Http\Controllers;

use App\Models\Food;
use App\Models\FoodRequest;
use App\Services\TwilioSmsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FoodRequestController extends Controller
{
    private function errorResponse(Request $request, string $message, int $status = 422)
    {
        if ($request->wantsJson()) {
            return response()->json(['message' => $message], $status);
        }

        if ($status === 403) {
            abort(403, $message);
        }

        $redirect = back()->with('error', $message);
        if ($request->input('redirect_tab') === 'ngo') {
            $redirect->with('provider_reservations_tab', 'ngo');
        }

        return $redirect;
    }

    private function providerBackWithSuccess(Request $request, string $message)
    {
        $redirect = back()->with('success', $message);
        if ($request->input('redirect_tab') === 'ngo' || $request->routeIs('food-requests.approve', 'food-requests.adjust-schedule', 'food-requests.ready', 'food-requests.complete', 'food-requests.reject')) {
            $redirect->with('provider_reservations_tab', 'ngo');
        }

        return $redirect;
    }

    /**
     * NGO submits a food collection request for a donated food listing.
     */
    public function store(Request $request, Food $food)
    {
        $user = auth()->user();

        if (!$user->isNgo()) {
            if ($request->wantsJson()) {
                return response()->json(['message' => 'Only NGOs can submit collection requests.'], 403);
            }
            return back()->with('error', 'Only NGOs can submit collection requests.');
        }

        if (!$food->donation_status) {
            return $this->errorResponse($request, 'Collection requests can only be submitted for donated food listings.');
        }

        if ($food->expiration_time <= now()) {
            return $this->errorResponse($request, 'This donated food item has expired.');
        }

        if ($food->quantity <= 0) {
            return $this->errorResponse($request, 'This donated food item is out of stock.');
        }

        $validated = $request->validate([
            'quantity' => 'required|integer|min:1|max:' . $food->quantity,
            'preferred_pickup_date' => 'nullable|date|after_or_equal:today',
            'preferred_pickup_time' => 'nullable|string',
            'notes' => 'nullable|string|max:500',
        ]);

        if (!empty($validated['preferred_pickup_time']) && $food->pickup_start_time && $food->pickup_end_time) {
            if (!$this->isTimeWithinWindow($validated['preferred_pickup_time'], $food->pickup_start_time, $food->pickup_end_time)) {
                return $this->errorResponse($request, "Selected pickup time must fall within the food listing's pickup window ({$food->pickup_window}).");
            }
        }

        $errorMessage = null;

        DB::transaction(function () use ($food, $user, $validated, &$errorMessage) {
            $lockedFood = Food::where('id', $food->id)->lockForUpdate()->first();

            if (!$lockedFood || $lockedFood->expiration_time <= now()) {
                $errorMessage = 'This donated food item has expired.';
                return;
            }

            if ($lockedFood->quantity <= 0 || $validated['quantity'] > $lockedFood->quantity) {
                $errorMessage = 'Requested quantity exceeds remaining available stock.';
                return;
            }

            $existingRequest = FoodRequest::where('user_id', $user->id)
                ->where('food_id', $lockedFood->id)
                ->whereIn('status', [FoodRequest::STATUS_PENDING, FoodRequest::STATUS_AWAITING_NGO_SCHEDULE_APPROVAL])
                ->lockForUpdate()
                ->first();

            if ($existingRequest) {
                $errorMessage = 'You already have a pending collection request for this donated food listing.';
                return;
            }

            FoodRequest::create([
                'user_id' => $user->id,
                'food_id' => $lockedFood->id,
                'quantity' => $validated['quantity'],
                'stock_deducted' => false,
                'status' => FoodRequest::STATUS_PENDING,
                'pending_lock_key' => $user->id . ':' . $lockedFood->id,
                'preferred_pickup_date' => $validated['preferred_pickup_date'] ?? null,
                'preferred_pickup_time' => $validated['preferred_pickup_time'] ?? null,
                'pickup_schedule_status' => 'pending',
                'notes' => $validated['notes'] ?? null,
            ]);
        });

        if ($errorMessage) {
            return $this->errorResponse($request, $errorMessage);
        }

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Food collection request submitted successfully! The provider will review your request.',
                'food_id' => $food->id,
            ]);
        }

        return redirect()->route('food-requests.index')
            ->with('success', '🎉 Food collection request submitted successfully! The provider will review your request.');
    }

    /**
     * NGO views their submitted food collection requests and rescued impact.
     */
    public function index()
    {
        $user = auth()->user();

        $requests = FoodRequest::where('user_id', $user->id)
            ->with(['food.user'])
            ->latest()
            ->get();

        $itemsRescued = (int) FoodRequest::where('user_id', $user->id)
            ->where('status', FoodRequest::STATUS_COMPLETED)
            ->sum('quantity');

        $stats = [
            'total' => $requests->count(),
            'pending' => $requests->where('status', FoodRequest::STATUS_PENDING)->count(),
            'awaiting_schedule' => $requests->where('status', FoodRequest::STATUS_AWAITING_NGO_SCHEDULE_APPROVAL)->count(),
            'approved' => $requests->whereIn('status', [FoodRequest::STATUS_APPROVED, FoodRequest::STATUS_READY_FOR_PICKUP])->count(),
            'completed' => $requests->where('status', FoodRequest::STATUS_COMPLETED)->count(),
            'rejected' => $requests->whereIn('status', [FoodRequest::STATUS_REJECTED, FoodRequest::STATUS_CANCELLED])->count(),
            'items_rescued' => $itemsRescued,
        ];

        return view('food-requests.index', compact('requests', 'stats'));
    }

    /**
     * Food Provider directly approves an NGO collection request (accepting the NGO's preferred schedule).
     */
    public function approve(Request $request, FoodRequest $foodRequest)
    {
        $user = auth()->user();

        if (!$foodRequest->food || ((int) $foodRequest->food->user_id !== (int) $user->id && !$user->isAdmin())) {
            if ($request->wantsJson()) {
                return response()->json(['message' => 'Unauthorized action.'], 403);
            }
            return back()->with('error', 'Unauthorized action.');
        }

        $errorMessage = null;

        DB::transaction(function () use ($foodRequest, &$errorMessage) {
            $lockedRequest = FoodRequest::where('id', $foodRequest->id)->lockForUpdate()->first();

            if (!$lockedRequest || !$lockedRequest->canBeApproved()) {
                $errorMessage = 'This request cannot be directly approved in its current state (' . ($lockedRequest ? $lockedRequest->status_label : 'unknown') . ').';
                return;
            }

            $lockedFood = $lockedRequest->food_id ? Food::where('id', $lockedRequest->food_id)->lockForUpdate()->first() : null;

            if (!$lockedFood || $lockedFood->quantity <= 0) {
                $errorMessage = 'Cannot approve request: no remaining stock is available for this food item.';
                return;
            }

            if ($lockedFood->quantity < $lockedRequest->quantity) {
                $errorMessage = 'Cannot approve request: requested quantity (' . $lockedRequest->quantity . ') exceeds available stock (' . $lockedFood->quantity . ').';
                return;
            }

            $lockedFood->decrement('quantity', $lockedRequest->quantity);

            $lockedRequest->update([
                'status' => FoodRequest::STATUS_APPROVED,
                'pending_lock_key' => null,
                'stock_deducted' => true,
                'approved_at' => now(),
                'approved_pickup_date' => $lockedRequest->preferred_pickup_date,
                'approved_pickup_time' => $lockedRequest->preferred_pickup_time,
                'pickup_schedule_status' => 'approved',
            ]);
        });

        if ($errorMessage) {
            return $this->errorResponse($request, $errorMessage);
        }

        try {
            app(TwilioSmsService::class)->sendNgoRequestApproved($foodRequest->fresh()->load(['user', 'food']));
        } catch (\Exception $e) {
            // Non-blocking
        }

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'NGO food collection request approved successfully!',
                'request_id' => $foodRequest->id,
                'status' => FoodRequest::STATUS_APPROVED,
            ]);
        }

        return $this->providerBackWithSuccess($request, '✅ NGO food collection request approved successfully!');
    }

    /**
     * Food Provider proposes a different pickup date/time BEFORE final approval.
     * Moves request to awaiting_ngo_schedule_approval until confirmed by the NGO.
     */
    public function adjustSchedule(Request $request, FoodRequest $foodRequest)
    {
        $user = auth()->user();

        if (!$foodRequest->food || ((int) $foodRequest->food->user_id !== (int) $user->id && !$user->isAdmin())) {
            return $this->errorResponse($request, 'Unauthorized action.', 403);
        }

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'adjusted_pickup_date' => 'required|date|after_or_equal:today',
            'adjusted_pickup_time' => 'required|string',
        ]);

        if ($validator->fails()) {
            if ($request->wantsJson()) {
                return response()->json([
                    'message' => $validator->errors()->first(),
                    'errors' => $validator->errors(),
                ], 422);
            }
            return back()->withErrors($validator)->withInput()->with('provider_reservations_tab', 'ngo');
        }

        $validated = $validator->validated();

        $food = $foodRequest->food;

        if ($food->pickup_start_time && $food->pickup_end_time) {
            if (!$this->isTimeWithinWindow($validated['adjusted_pickup_time'], $food->pickup_start_time, $food->pickup_end_time)) {
                return $this->errorResponse($request, "Proposed pickup time must fall within the food listing's pickup window ({$food->pickup_window}).");
            }
        }

        $errorMessage = null;

        DB::transaction(function () use ($foodRequest, $validated, &$errorMessage) {
            $lockedRequest = FoodRequest::where('id', $foodRequest->id)->lockForUpdate()->first();

            if (!$lockedRequest || !$lockedRequest->canProposeScheduleChange()) {
                $errorMessage = 'Pickup time cannot be changed after the NGO collection request has already been approved or finalized.';
                return;
            }

            $lockedRequest->update([
                'status' => FoodRequest::STATUS_AWAITING_NGO_SCHEDULE_APPROVAL,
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

        try {
            app(TwilioSmsService::class)->sendNgoScheduleAdjusted($foodRequest->fresh()->load(['user', 'food']));
        } catch (\Exception $e) {
            // Non-blocking
        }

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Proposed pickup time sent to NGO for confirmation.',
                'status' => FoodRequest::STATUS_AWAITING_NGO_SCHEDULE_APPROVAL,
            ]);
        }

        return $this->providerBackWithSuccess($request, '📅 Proposed pickup time sent to partner NGO. Request awaits NGO confirmation.');
    }

    /**
     * Partner NGO accepts the Food Provider's latest proposed pickup time, moving the request to approved.
     */
    public function acceptSchedule(Request $request, FoodRequest $foodRequest)
    {
        $user = auth()->user();

        if (!$user->isNgo() || (int) $foodRequest->user_id !== (int) $user->id) {
            return $this->errorResponse($request, 'Only the submitting NGO can confirm this proposed pickup schedule.', 403);
        }

        $errorMessage = null;

        DB::transaction(function () use ($foodRequest, $request, &$errorMessage) {
            $lockedRequest = FoodRequest::where('id', $foodRequest->id)->lockForUpdate()->first();

            if (!$lockedRequest || !$lockedRequest->isAwaitingNgoScheduleApproval()) {
                $errorMessage = 'There is no proposed pickup schedule currently awaiting your confirmation.';
                return;
            }

            if (!$lockedRequest->isScheduleAdjusted() || !$lockedRequest->proposed_pickup_date) {
                $errorMessage = 'Proposed pickup schedule details are missing or invalid.';
                return;
            }

            if ($request->filled('schedule_proposed_at') && $lockedRequest->schedule_proposal_token !== (string) $request->input('schedule_proposed_at')) {
                $errorMessage = 'This pickup time proposal is outdated or has been replaced by a newer proposal.';
                return;
            }

            $lockedFood = $lockedRequest->food_id ? Food::where('id', $lockedRequest->food_id)->lockForUpdate()->first() : null;

            if (!$lockedFood || $lockedFood->quantity <= 0) {
                $errorMessage = 'Cannot confirm schedule: no remaining stock is available for this food item.';
                return;
            }

            if ($lockedFood->quantity < $lockedRequest->quantity) {
                $errorMessage = 'Cannot confirm schedule: requested quantity (' . $lockedRequest->quantity . ') exceeds remaining available stock (' . $lockedFood->quantity . ').';
                return;
            }

            $lockedFood->decrement('quantity', $lockedRequest->quantity);

            $lockedRequest->update([
                'status' => FoodRequest::STATUS_APPROVED,
                'pending_lock_key' => null,
                'stock_deducted' => true,
                'approved_at' => now(),
                'approved_pickup_date' => $lockedRequest->proposed_pickup_date,
                'approved_pickup_time' => $lockedRequest->proposed_pickup_time,
                'pickup_schedule_status' => 'approved',
            ]);
        });

        if ($errorMessage) {
            return $this->errorResponse($request, $errorMessage);
        }

        try {
            app(TwilioSmsService::class)->sendNgoScheduleAcceptedToProvider($foodRequest->fresh()->load(['user', 'food.user']));
        } catch (\Exception $e) {
            // Non-blocking
        }

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'Changed pickup time confirmed! Collection request is now approved.',
                'status' => FoodRequest::STATUS_APPROVED,
            ]);
        }

        return back()->with('success', '✅ Changed pickup time approved! Your NGO collection request is now approved.');
    }

    /**
     * Food Provider marks an approved NGO collection request as Ready for Pickup.
     */
    public function markReadyForPickup(Request $request, FoodRequest $foodRequest)
    {
        $user = auth()->user();

        if (!$foodRequest->food || ((int) $foodRequest->food->user_id !== (int) $user->id && !$user->isAdmin())) {
            return $this->errorResponse($request, 'Unauthorized action.', 403);
        }

        $errorMessage = null;

        DB::transaction(function () use ($foodRequest, &$errorMessage) {
            $lockedRequest = FoodRequest::where('id', $foodRequest->id)->lockForUpdate()->first();

            if (!$lockedRequest || !$lockedRequest->canBeMarkedReadyForPickup()) {
                $errorMessage = 'Only approved NGO collection requests can be marked Ready for Pickup.';
                return;
            }

            $lockedRequest->update([
                'status' => FoodRequest::STATUS_READY_FOR_PICKUP,
                'ready_at' => now(),
            ]);
        });

        if ($errorMessage) {
            return $this->errorResponse($request, $errorMessage);
        }

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'NGO collection request marked as Ready for Pickup!',
                'request_id' => $foodRequest->id,
                'status' => FoodRequest::STATUS_READY_FOR_PICKUP,
            ]);
        }

        return $this->providerBackWithSuccess($request, '📦 NGO collection request marked as Ready for Pickup!');
    }

    /**
     * Food Provider marks an approved / ready-for-pickup NGO request as Completed after collection.
     */
    public function complete(Request $request, FoodRequest $foodRequest)
    {
        $user = auth()->user();

        if (!$foodRequest->food || ((int) $foodRequest->food->user_id !== (int) $user->id && !$user->isAdmin())) {
            return $this->errorResponse($request, 'Unauthorized action.', 403);
        }

        $errorMessage = null;

        DB::transaction(function () use ($foodRequest, &$errorMessage) {
            $lockedRequest = FoodRequest::where('id', $foodRequest->id)->lockForUpdate()->first();

            if (!$lockedRequest || !$lockedRequest->canBeCompleted()) {
                $errorMessage = 'This NGO collection request cannot be marked completed in its current state (' . ($lockedRequest ? $lockedRequest->status_label : 'unknown') . ').';
                return;
            }

            $lockedRequest->update([
                'status' => FoodRequest::STATUS_COMPLETED,
                'completed_at' => now(),
            ]);
        });

        if ($errorMessage) {
            return $this->errorResponse($request, $errorMessage);
        }

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'NGO food collection marked as completed!',
                'request_id' => $foodRequest->id,
                'status' => FoodRequest::STATUS_COMPLETED,
            ]);
        }

        return $this->providerBackWithSuccess($request, '✅ NGO food collection marked as completed!');
    }

    /**
     * Food Provider rejects an NGO collection request and restores stock safely if already deducted.
     */
    public function reject(Request $request, FoodRequest $foodRequest)
    {
        $user = auth()->user();

        if (!$foodRequest->food || ((int) $foodRequest->food->user_id !== (int) $user->id && !$user->isAdmin())) {
            if ($request->wantsJson()) {
                return response()->json(['message' => 'Unauthorized action.'], 403);
            }
            return back()->with('error', 'Unauthorized action.');
        }

        $errorMessage = null;

        DB::transaction(function () use ($foodRequest, &$errorMessage) {
            $lockedRequest = FoodRequest::where('id', $foodRequest->id)->lockForUpdate()->first();

            if (!$lockedRequest || !$lockedRequest->canBeRejected()) {
                $errorMessage = 'This request cannot be rejected in its current state (' . ($lockedRequest ? $lockedRequest->status_label : 'unknown') . ').';
                return;
            }

            if ($lockedRequest->stock_deducted && $lockedRequest->food_id) {
                $lockedFood = Food::where('id', $lockedRequest->food_id)->lockForUpdate()->first();
                if ($lockedFood) {
                    $lockedFood->increment('quantity', $lockedRequest->quantity);
                }
            }

            $lockedRequest->update([
                'status' => FoodRequest::STATUS_REJECTED,
                'pending_lock_key' => null,
                'stock_deducted' => false,
                'rejected_at' => now(),
            ]);
        });

        if ($errorMessage) {
            return $this->errorResponse($request, $errorMessage);
        }

        try {
            app(TwilioSmsService::class)->sendNgoRequestRejected($foodRequest->fresh()->load(['user', 'food']));
        } catch (\Exception $e) {
            // Non-blocking
        }

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'NGO food collection request rejected.',
                'request_id' => $foodRequest->id,
                'status' => FoodRequest::STATUS_REJECTED,
            ]);
        }

        return $this->providerBackWithSuccess($request, 'NGO food collection request rejected.');
    }

    /**
     * Submitting NGO cancels their active/awaiting collection request and restores stock safely if deducted.
     */
    public function cancel(Request $request, FoodRequest $foodRequest)
    {
        $user = auth()->user();

        if (!$user->isNgo() || (int) $foodRequest->user_id !== (int) $user->id) {
            return $this->errorResponse($request, 'Only the submitting NGO can cancel this collection request.', 403);
        }

        $errorMessage = null;

        DB::transaction(function () use ($foodRequest, &$errorMessage) {
            $lockedRequest = FoodRequest::where('id', $foodRequest->id)->lockForUpdate()->first();

            if (!$lockedRequest || !$lockedRequest->canBeCancelled()) {
                $errorMessage = 'This NGO collection request cannot be cancelled in its current state.';
                return;
            }

            if ($lockedRequest->stock_deducted && $lockedRequest->food_id) {
                $lockedFood = Food::where('id', $lockedRequest->food_id)->lockForUpdate()->first();
                if ($lockedFood) {
                    $lockedFood->increment('quantity', $lockedRequest->quantity);
                }
            }

            $lockedRequest->update([
                'status' => FoodRequest::STATUS_CANCELLED,
                'pending_lock_key' => null,
                'stock_deducted' => false,
                'cancelled_at' => now(),
            ]);
        });

        if ($errorMessage) {
            return $this->errorResponse($request, $errorMessage);
        }

        if ($request->wantsJson()) {
            return response()->json([
                'message' => 'NGO food collection request cancelled.',
                'request_id' => $foodRequest->id,
                'status' => FoodRequest::STATUS_CANCELLED,
            ]);
        }

        return back()->with('success', 'NGO food collection request cancelled.');
    }

    private function isTimeWithinWindow(string $selectedTime, string $startTime, string $endTime): bool
    {
        $selected = \Carbon\Carbon::parse($selectedTime)->format('H:i');
        $start = \Carbon\Carbon::parse($startTime)->format('H:i');
        $end = \Carbon\Carbon::parse($endTime)->format('H:i');

        return $selected >= $start && $selected <= $end;
    }
}
