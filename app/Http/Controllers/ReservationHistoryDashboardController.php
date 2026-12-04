<?php

namespace App\Http\Controllers;

use App\Models\Reservation;
use Illuminate\Http\Request;

class ReservationHistoryDashboardController extends Controller
{
    /**
     * Display the Dedicated Consumer Reservation History Dashboard.
     */
    public function index(Request $request)
    {
        $user = auth()->user();

        // Query all reservations for current consumer with relationships including payment
        $query = Reservation::where('user_id', $user->id)
            ->with(['food.user', 'review', 'payment'])
            ->latest('reserved_at');

        $allReservations = $query->get();

        // Overall Stats & Financial Metrics (only genuinely verified paid orders count toward totalSpent)
        $completedPaidReservations = $allReservations->filter(function ($res) {
            return ($res->payment_status === 'paid' || ($res->payment && $res->payment->isValidated()))
                && $res->food && !$res->food->donation_status && $res->food->price > 0;
        });

        $totalSpent = $completedPaidReservations->sum(function ($res) {
            return $res->payment ? (float) $res->payment->amount : ($res->quantity * ($res->food->price ?? 0));
        });

        $totalReservations = $allReservations->count();
        $completedCount = $allReservations->where('status', Reservation::STATUS_COMPLETED)->count();
        $cancelledCount = $allReservations->whereIn('status', [Reservation::STATUS_CANCELLED, Reservation::STATUS_REJECTED])->count();
        $activeCount = $allReservations->filter(fn($res) => $res->isActive())->count();

        $totalRescuedItems = $allReservations->where('status', Reservation::STATUS_COMPLETED)->sum('quantity');

        $freeDonationPickups = $allReservations->filter(function ($res) {
            return $res->status === Reservation::STATUS_COMPLETED && $res->food && $res->food->donation_status;
        })->count();

        $sslCommerzPaidCount = $allReservations->filter(function ($res) {
            return $res->payment_status === 'paid';
        })->count();

        // Payment Records Collection (Formatted for Payment History Tab)
        $paymentRecords = $allReservations->map(function ($res) {
            $unitPrice = ($res->food && !$res->food->donation_status) ? (float) $res->food->price : 0.00;
            $totalAmount = $res->payment ? (float) $res->payment->amount : ($unitPrice * $res->quantity);
            $isFree = $res->food ? (bool) $res->food->donation_status : false;
            $paymentModel = $res->payment;

            $paymentStatus = 'N/A';
            if ($isFree) {
                $paymentStatus = 'Free Donation';
            } elseif ($res->payment_status === 'paid' || ($paymentModel && $paymentModel->isValidated())) {
                $paymentStatus = ($paymentModel && $paymentModel->payment_method === 'SSLCommerz-Mock')
                    ? 'Paid (Mock Gateway)'
                    : 'Paid via SSLCommerz';
            } elseif ($res->isCancelled() || $res->isRejected()) {
                $paymentStatus = $res->payment_status === 'failed' ? 'Payment Failed' : 'Cancelled / No Charge';
            } elseif ($res->isCashOnDelivery()) {
                $paymentStatus = $res->status === Reservation::STATUS_COMPLETED
                    ? 'Paid on Pickup (Cash)'
                    : 'Payment Due on Pickup';
            } elseif ($res->payment_status === 'failed' || ($paymentModel && $paymentModel->status === \App\Models\Payment::STATUS_FAILED)) {
                $paymentStatus = 'Payment Failed';
            } elseif ($res->payment_status === 'cancelled' || ($paymentModel && $paymentModel->status === \App\Models\Payment::STATUS_CANCELLED)) {
                $paymentStatus = 'Payment Cancelled';
            } elseif ($res->payment_status === 'pending') {
                $paymentStatus = 'Pending Online Payment';
            } elseif ($res->isPendingApproval() || $res->isAwaitingCustomerScheduleApproval()) {
                $paymentStatus = 'Awaiting Approval';
            } elseif ($res->isApproved() || $res->isReadyForPickup()) {
                $paymentStatus = 'Payment Required';
            } elseif ($res->status === Reservation::STATUS_COMPLETED) {
                $paymentStatus = 'Unpaid (Completed Offline)';
            } else {
                $paymentStatus = 'Pending Payment';
            }

            $transactionDate = null;
            if ($paymentModel) {
                $transactionDate = ($paymentModel->pay_time ?? $paymentModel->created_at)?->format('M d, Y h:i A');
            }

            $paymentMethod = $paymentModel && $res->payment_method !== Reservation::PAYMENT_METHOD_COD
                ? ($paymentModel->card_type ?? $paymentModel->payment_method)
                : ($isFree
                    ? 'Free Donation'
                    : ($res->isCashOnDelivery() ? 'Cash on Delivery' : 'Not Selected'));

            return [
                'id' => $res->id,
                'reservation_code' => 'RES-' . str_pad($res->id, 6, '0', STR_PAD_LEFT),
                'transaction_ref' => $paymentModel ? $paymentModel->tran_id : ('TXN-' . strtoupper(substr(md5($res->id . $res->created_at), 0, 10))),
                'val_id' => $paymentModel ? $paymentModel->val_id : null,
                'gateway_card_type' => $paymentMethod,
                'payment_date' => $transactionDate,
                'food_title' => $res->food ? $res->food->food_name : 'Surplus Food Item',
                'provider_name' => ($res->food && $res->food->user) ? $res->food->user->name : 'Food Provider',
                'category' => $res->food ? $res->food->category : 'General',
                'quantity' => $res->quantity,
                'unit_price' => $unitPrice,
                'total_amount' => $totalAmount,
                'is_free' => $isFree,
                'is_online_paid' => $res->payment_status === 'paid',
                'payment_status' => $paymentStatus,
                'reservation_status' => $res->status,
                'reservation_status_label' => $res->status_label,
                'reserved_at' => $res->reserved_at,
                'completed_at' => $res->completed_at,
                'cancelled_at' => $res->cancelled_at,
                'rejected_at' => $res->rejected_at,
                'pickup_window' => $res->food ? $res->food->pickup_window : 'Flexible',
            ];
        });

        $stats = [
            'total' => $totalReservations,
            'completed' => $completedCount,
            'cancelled' => $cancelledCount,
            'active' => $activeCount,
            'total_spent' => $totalSpent,
            'total_rescued_items' => $totalRescuedItems,
            'free_pickups' => $freeDonationPickups,
            'ssl_paid_count' => $sslCommerzPaidCount,
        ];

        return view('reservations.history_dashboard', compact('allReservations', 'paymentRecords', 'stats'));
    }
}
