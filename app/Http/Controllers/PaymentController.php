<?php

namespace App\Http\Controllers;

use App\Models\Food;
use App\Models\Payment;
use App\Models\Reservation;
use App\Services\SSLCommerzService;
use App\Services\TwilioSmsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentController extends Controller
{
    protected SSLCommerzService $sslCommerzService;

    public function __construct(SSLCommerzService $sslCommerzService)
    {
        $this->sslCommerzService = $sslCommerzService;
    }

    /**
     * Initiate online food purchase payment via SSLCommerz.
     * Strictly requires an existing provider-approved reservation (never allows paying before approval).
     */
    public function initiate(Request $request)
    {
        $user = auth()->user();

        if (!$request->filled('reservation_id')) {
            $message = 'Please submit a reservation request first. Payment becomes available once the provider approves your reservation.';
            if ($request->wantsJson()) {
                return response()->json(['message' => $message], 422);
            }
            return back()->with('error', $message);
        }

        $validated = $request->validate([
            'reservation_id' => 'required|integer|exists:reservations,id',
        ]);

        $reservation = Reservation::findOrFail($validated['reservation_id']);

        if ((int) $reservation->user_id !== (int) $user->id) {
            if ($request->wantsJson()) {
                return response()->json(['message' => 'Unauthorized action.'], 403);
            }
            abort(403, 'Only the assigned customer can pay for this reservation.');
        }

        return $this->payReservation($request, $reservation);
    }

    /**
     * Pay or retry payment for an existing approved reservation via SSLCommerz.
     */
    public function payReservation(Request $request, Reservation $reservation)
    {
        $user = auth()->user();

        if ((int) $reservation->user_id !== (int) $user->id) {
            if ($request->wantsJson()) {
                return response()->json(['message' => 'Unauthorized action.'], 403);
            }
            abort(403, 'Only the assigned customer can pay for this reservation.');
        }

        $tranId = 'TXN_' . strtoupper(Str::random(10));
        $payment = null;
        $errorMessage = null;
        $infoMessage = null;

        DB::transaction(function () use ($reservation, $tranId, &$payment, &$errorMessage, &$infoMessage) {
            $lockedRes = Reservation::where('id', $reservation->id)->lockForUpdate()->first();

            if (!$lockedRes || !in_array($lockedRes->status, [Reservation::STATUS_APPROVED, Reservation::STATUS_READY_FOR_PICKUP], true)) {
                $errorMessage = 'Payment can only be initiated after the provider has approved your reservation.';
                return;
            }

            if ($lockedRes->payment_status === 'paid') {
                $infoMessage = 'This reservation is already paid.';
                return;
            }

            $existingPending = Payment::where('reservation_id', $lockedRes->id)
                ->where('status', Payment::STATUS_PENDING)
                ->lockForUpdate()
                ->first();

            if ($existingPending) {
                if ($existingPending->created_at && $existingPending->created_at->gt(now()->subSeconds(10))) {
                    $errorMessage = 'A payment request is already in progress. Please wait a moment before trying again.';
                    return;
                }

                $existingPending->update([
                    'status' => Payment::STATUS_CANCELLED,
                    'raw_response' => array_merge($existingPending->raw_response ?? [], ['superseded' => true]),
                ]);
            }

            $lockedFood = $lockedRes->food_id ? Food::where('id', $lockedRes->food_id)->lockForUpdate()->first() : null;
            $unitPrice = $lockedFood && !$lockedFood->donation_status ? (float) $lockedFood->price : 0.00;
            $totalAmount = $unitPrice * $lockedRes->quantity;

            if ($totalAmount <= 0) {
                $infoMessage = 'No payment required for free donation items.';
                return;
            }

            if (!$lockedRes->stock_deducted) {
                if (!$lockedFood || ($lockedFood->expiration_time && $lockedFood->expiration_time <= now())) {
                    $errorMessage = 'This food item has expired and can no longer be paid for.';
                    return;
                }
                if ($lockedFood->quantity < $lockedRes->quantity) {
                    $errorMessage = 'Insufficient remaining stock (' . $lockedFood->quantity . ' available) to continue.';
                    return;
                }
                $lockedFood->decrement('quantity', $lockedRes->quantity);
                $lockedRes->stock_deducted = true;
            }

            $payment = Payment::create([
                'user_id' => $lockedRes->user_id,
                'food_id' => $lockedFood?->id,
                'reservation_id' => $lockedRes->id,
                'tran_id' => $tranId,
                'amount' => $totalAmount,
                'currency' => 'BDT',
                'status' => Payment::STATUS_PENDING,
                'payment_method' => 'SSLCommerz',
            ]);

            $lockedRes->update([
                'payment_id' => $payment->id,
                'payment_method' => Reservation::PAYMENT_METHOD_SSLCOMMERZ,
                'payment_status' => 'pending',
                'stock_deducted' => true,
            ]);
        });

        if ($infoMessage) {
            return back()->with('info', $infoMessage);
        }
        if ($errorMessage) {
            if ($request->wantsJson()) {
                return response()->json(['message' => $errorMessage], 422);
            }
            return back()->with('error', $errorMessage);
        }

        $initResult = $this->sslCommerzService->initiatePayment($payment, [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone ?? '01700000000',
        ]);

        if ($initResult['status'] === 'SUCCESS' && !empty($initResult['gateway_url'])) {
            if (!empty($initResult['is_mock'])) {
                $payment->update([
                    'payment_method' => 'SSLCommerz-Mock',
                    'raw_response' => ['is_mock' => true, 'sessionkey' => $initResult['sessionkey'] ?? null],
                ]);
            }
            return redirect()->away($initResult['gateway_url']);
        }

        $this->releaseFailedInitiation($payment, $reservation, $initResult);

        return back()->with('error', 'Unable to initialize SSLCommerz gateway.');
    }

    /**
     * SSLCommerz Success Callback.
     */
    public function success(Request $request)
    {
        $result = $this->processValidatedCallback($request, true);

        return match ($result['outcome']) {
            'not_found' => redirect()->route('reservations.history_dashboard')
                ->with('error', 'Transaction record not found.'),
            'already_validated' => redirect()->route('reservations.history_dashboard')
                ->with('info', 'Payment was already verified and processed for Transaction ID: ' . $result['payment']->tran_id),
            'not_pending' => redirect()->route('reservations.history_dashboard')
                ->with('error', 'This payment session is no longer pending and cannot be completed.'),
            'validated' => $this->notifyAndRedirectSuccess($result['payment'], $result['reservation'] ?? null),
            default => redirect()->route('reservations.history_dashboard')
                ->with('error', $result['message'] ?? 'Payment validation failed. Transaction was not marked as paid.'),
        };
    }

    /**
     * SSLCommerz Failure Callback.
     */
    public function fail(Request $request)
    {
        $tranId = (string) $request->input('tran_id', '');

        DB::transaction(function () use ($tranId, $request) {
            $lockedPayment = Payment::where('tran_id', $tranId)->lockForUpdate()->first();
            if (!$lockedPayment || !$lockedPayment->isPending()) {
                return;
            }

            $lockedPayment->update([
                'status' => Payment::STATUS_FAILED,
                'raw_response' => array_merge($lockedPayment->raw_response ?? [], ['fail_callback' => $request->all()]),
            ]);

            if ($lockedPayment->reservation_id) {
                $lockedRes = Reservation::where('id', $lockedPayment->reservation_id)
                    ->where('user_id', $lockedPayment->user_id)
                    ->lockForUpdate()
                    ->first();

                if ($lockedRes) {
                    $lockedRes->update([
                        'payment_status' => 'failed',
                    ]);
                }
            }
        });

        return redirect()->route('reservations.history_dashboard')
            ->with('error', '❌ SSLCommerz Payment Failed. Your approved reservation remains active—you can retry payment, switch to Cash on Delivery, or cancel.');
    }

    /**
     * SSLCommerz Cancel Callback.
     */
    public function cancel(Request $request)
    {
        $tranId = (string) $request->input('tran_id', '');

        DB::transaction(function () use ($tranId, $request) {
            $lockedPayment = Payment::where('tran_id', $tranId)->lockForUpdate()->first();
            if (!$lockedPayment || !$lockedPayment->isPending()) {
                return;
            }

            $lockedPayment->update([
                'status' => Payment::STATUS_CANCELLED,
                'raw_response' => array_merge($lockedPayment->raw_response ?? [], ['cancel_callback' => $request->all()]),
            ]);

            if ($lockedPayment->reservation_id) {
                $lockedRes = Reservation::where('id', $lockedPayment->reservation_id)
                    ->where('user_id', $lockedPayment->user_id)
                    ->lockForUpdate()
                    ->first();

                if ($lockedRes) {
                    $lockedRes->update([
                        'payment_status' => 'cancelled',
                    ]);
                }
            }
        });

        return redirect()->route('reservations.history_dashboard')
            ->with('info', '⚠️ Online payment was cancelled. You can retry Pay Now, choose Cash on Delivery, or cancel the reservation.');
    }

    /**
     * SSLCommerz IPN (Instant Payment Notification) Webhook Callback.
     * Always enforces live SSLCommerz server-to-server validation (mock tokens never accepted on IPN).
     */
    public function ipn(Request $request)
    {
        $result = $this->processValidatedCallback($request, false);

        return response()->json([
            'status' => $result['outcome'],
        ], $result['outcome'] === 'not_found' ? 404 : 200);
    }

    /**
     * Simulated SSLCommerz Sandbox Gateway interface strictly for explicit non-production mock mode.
     */
    public function mockGateway(Request $request, string $tranId)
    {
        if (!config('sslcommerz.mock_enabled', false) || app()->environment('production')) {
            abort(404);
        }

        $payment = Payment::where('tran_id', $tranId)
            ->where('payment_method', 'SSLCommerz-Mock')
            ->with(['food', 'user'])
            ->firstOrFail();

        if (!$payment->isPending()) {
            return redirect()->route('reservations.history_dashboard')
                ->with('info', 'This payment session has already been finalized.');
        }

        return view('payments.mock_gateway', compact('payment'));
    }

    private function processValidatedCallback(Request $request, bool $allowMock): array
    {
        $tranId = (string) $request->input('tran_id', '');
        $valId = (string) $request->input('val_id', '');

        if (empty($tranId)) {
            return ['outcome' => 'not_found', 'message' => 'Missing transaction ID.'];
        }

        $payment = Payment::where('tran_id', $tranId)->first();
        if (!$payment) {
            return ['outcome' => 'not_found', 'message' => 'Transaction record not found.'];
        }

        if ($payment->isValidated()) {
            return ['outcome' => 'already_validated', 'payment' => $payment];
        }

        if (!$payment->isPending()) {
            return ['outcome' => 'not_pending', 'payment' => $payment];
        }

        if (empty($valId)) {
            $this->markCallbackValidationFailed($payment, 'Missing SSLCommerz validation ID (val_id).');
            return ['outcome' => 'validation_failed', 'payment' => $payment, 'message' => 'Missing payment validation identifier.'];
        }

        if ($request->filled('amount') && abs((float) $request->input('amount') - (float) $payment->amount) > 0.01) {
            $this->markCallbackValidationFailed($payment, 'Transaction amount mismatch.');
            return ['outcome' => 'validation_failed', 'payment' => $payment, 'message' => 'Transaction amount did not match expected total.'];
        }

        $isAuthorizedMock = $allowMock
            && $payment->payment_method === 'SSLCommerz-Mock'
            && !empty($payment->raw_response['is_mock'])
            && $this->sslCommerzService->verifyMockToken($tranId, $request->input('mock_token'));

        if ($isAuthorizedMock) {
            $validation = [
                'is_valid' => true,
                'is_mock' => true,
                'card_type' => $request->input('card_type', 'SSLCOMMERZ-MOCK'),
                'card_no' => $request->input('card_no'),
                'bank_tran_id' => $request->input('bank_tran_id'),
            ];
        } else {
            $validation = $this->sslCommerzService->validatePayment(
                $valId,
                $tranId,
                (float) $payment->amount,
                (string) $payment->currency
            );
        }

        $outcome = 'validation_failed';
        $message = $validation['reason'] ?? 'Payment validation failed.';
        $lockedRes = null;
        $lockedPayment = $payment;

        DB::transaction(function () use ($payment, $validation, $valId, $request, &$outcome, &$message, &$lockedRes, &$lockedPayment) {
            $lockedPayment = Payment::where('id', $payment->id)->lockForUpdate()->first();

            if (!$lockedPayment || $lockedPayment->isValidated()) {
                $outcome = 'already_validated';
                return;
            }

            if (!$lockedPayment->isPending()) {
                $outcome = 'not_pending';
                return;
            }

            if ($lockedPayment->reservation_id) {
                $lockedRes = Reservation::where('id', $lockedPayment->reservation_id)
                    ->where('user_id', $lockedPayment->user_id)
                    ->lockForUpdate()
                    ->first();
            }

            if (!empty($validation['is_valid'])) {
                // Rule 11: A payment callback must never approve or pay an unapproved/inactive reservation.
                if ($lockedRes && !in_array($lockedRes->status, [Reservation::STATUS_APPROVED, Reservation::STATUS_READY_FOR_PICKUP, Reservation::STATUS_RESERVED], true)) {
                    $lockedPayment->update([
                        'status' => Payment::STATUS_FAILED,
                        'raw_response' => array_merge($lockedPayment->raw_response ?? [], [
                            'error' => 'Reservation is not in an approved state for payment completion.',
                            'reservation_status' => $lockedRes->status,
                        ]),
                    ]);
                    if ($lockedRes->payment_status === 'pending') {
                        $lockedRes->update(['payment_status' => 'failed']);
                    }
                    $outcome = 'validation_failed';
                    $message = 'Payment rejected because the reservation has not been approved yet.';
                    return;
                }

                if ($lockedRes && !$lockedRes->stock_deducted && $lockedRes->food_id) {
                    $lockedFood = Food::where('id', $lockedRes->food_id)->lockForUpdate()->first();
                    if (!$lockedFood || $lockedFood->quantity < $lockedRes->quantity) {
                        $lockedPayment->update([
                            'status' => Payment::STATUS_FAILED,
                            'raw_response' => array_merge($lockedPayment->raw_response ?? [], ['error' => 'Insufficient stock during validation.']),
                        ]);
                        $lockedRes->update(['payment_status' => 'failed']);
                        $outcome = 'validation_failed';
                        $message = 'Insufficient remaining stock to complete this reservation.';
                        return;
                    }
                    $lockedFood->decrement('quantity', $lockedRes->quantity);
                }

                $lockedPayment->update([
                    'val_id' => $valId,
                    'status' => Payment::STATUS_VALIDATED,
                    'card_type' => $validation['card_type'] ?? $request->input('card_type', 'SSLCOMMERZ-ONLINE'),
                    'card_no' => $validation['card_no'] ?? $request->input('card_no'),
                    'bank_tran_id' => $validation['bank_tran_id'] ?? $request->input('bank_tran_id'),
                    'pay_time' => now(),
                    'raw_response' => array_merge($lockedPayment->raw_response ?? [], ['callback' => $request->except('mock_token')]),
                ]);

                if ($lockedRes) {
                    $lockedRes->update([
                        'payment_status' => 'paid',
                        'payment_method' => Reservation::PAYMENT_METHOD_SSLCOMMERZ,
                        'payment_id' => $lockedPayment->id,
                        'stock_deducted' => true,
                    ]);
                }

                $outcome = 'validated';
            } else {
                $lockedPayment->update([
                    'status' => Payment::STATUS_FAILED,
                    'raw_response' => array_merge($lockedPayment->raw_response ?? [], ['validation_error' => $message]),
                ]);

                if ($lockedRes) {
                    $lockedRes->update([
                        'payment_status' => 'failed',
                    ]);
                }

                $outcome = 'validation_failed';
            }
        });

        return [
            'outcome' => $outcome,
            'payment' => $lockedPayment,
            'reservation' => $lockedRes,
            'message' => $message,
        ];
    }

    private function markCallbackValidationFailed(Payment $payment, string $reason): void
    {
        DB::transaction(function () use ($payment, $reason) {
            $lockedPayment = Payment::where('id', $payment->id)->lockForUpdate()->first();
            if (!$lockedPayment || !$lockedPayment->isPending()) {
                return;
            }

            $lockedPayment->update([
                'status' => Payment::STATUS_FAILED,
                'raw_response' => array_merge($lockedPayment->raw_response ?? [], ['validation_error' => $reason]),
            ]);

            if ($lockedPayment->reservation_id) {
                $lockedRes = Reservation::where('id', $lockedPayment->reservation_id)
                    ->where('user_id', $lockedPayment->user_id)
                    ->lockForUpdate()
                    ->first();

                if ($lockedRes) {
                    $lockedRes->update([
                        'payment_status' => 'failed',
                    ]);
                }
            }
        });
    }

    private function releaseFailedInitiation(?Payment $payment, ?Reservation $reservation, array $initResult): void
    {
        DB::transaction(function () use ($payment, $reservation, $initResult) {
            if ($payment) {
                $lockedPayment = Payment::where('id', $payment->id)->lockForUpdate()->first();
                if ($lockedPayment && $lockedPayment->isPending()) {
                    $lockedPayment->update([
                        'status' => Payment::STATUS_FAILED,
                        'raw_response' => ['initiation_error' => $initResult['message'] ?? 'Gateway unavailable'],
                    ]);
                }
            }

            if ($reservation) {
                $lockedRes = Reservation::where('id', $reservation->id)->lockForUpdate()->first();
                if ($lockedRes) {
                    $lockedRes->update([
                        'payment_status' => 'failed',
                    ]);
                }
            }
        });
    }

    private function notifyAndRedirectSuccess(Payment $payment, ?Reservation $reservation)
    {
        try {
            if ($reservation) {
                app(TwilioSmsService::class)->sendReservationConfirmation($reservation->load(['user', 'food']));
            }
        } catch (\Exception $e) {
            // SMS failure non-blocking
        }

        $label = $payment->payment_method === 'SSLCommerz-Mock'
            ? '⚠️ Simulated Mock Payment Completed (Demo Mode). Transaction ID: ' . $payment->tran_id
            : '🎉 SSLCommerz Payment Successful! Transaction ID: ' . $payment->tran_id;

        return redirect()->route('reservations.history_dashboard')
            ->with('success', $label);
    }

    private function isTimeWithinWindow(string $selectedTime, string $startTime, string $endTime): bool
    {
        $selected = \Carbon\Carbon::parse($selectedTime)->format('H:i');
        $start = \Carbon\Carbon::parse($startTime)->format('H:i');
        $end = \Carbon\Carbon::parse($endTime)->format('H:i');

        return $selected >= $start && $selected <= $end;
    }
}
