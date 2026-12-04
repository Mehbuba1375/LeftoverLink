<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Reservation extends Model
{
    use HasFactory;

    /**
     * Reservation status constants.
     * Legacy STATUS_RESERVED is retained for backward compatibility with historical records.
     */
    const STATUS_PENDING_APPROVAL = 'pending_approval';
    const STATUS_AWAITING_CUSTOMER_SCHEDULE_APPROVAL = 'awaiting_customer_schedule_approval';
    const STATUS_APPROVED = 'approved';
    const STATUS_READY_FOR_PICKUP = 'ready_for_pickup';
    const STATUS_COMPLETED = 'completed';
    const STATUS_CANCELLED = 'cancelled';
    const STATUS_REJECTED = 'rejected';
    const STATUS_RESERVED = 'reserved';

    const PAYMENT_METHOD_SSLCOMMERZ = 'sslcommerz';
    const PAYMENT_METHOD_COD = 'cod';
    const PAYMENT_METHOD_FREE = 'free';

    const ACTIVE_STATUSES = [
        self::STATUS_PENDING_APPROVAL,
        self::STATUS_AWAITING_CUSTOMER_SCHEDULE_APPROVAL,
        self::STATUS_APPROVED,
        self::STATUS_READY_FOR_PICKUP,
        self::STATUS_RESERVED,
    ];

    protected $fillable = [
        'user_id',
        'food_id',
        'quantity',
        'stock_deducted',
        'status',
        'payment_status',
        'payment_method',
        'payment_id',
        'preferred_pickup_date',
        'preferred_pickup_time',
        'proposed_pickup_date',
        'proposed_pickup_time',
        'approved_pickup_date',
        'approved_pickup_time',
        'pickup_schedule_status',
        'schedule_proposed_at',
        'reserved_at',
        'approved_at',
        'ready_at',
        'completed_at',
        'cancelled_at',
        'rejected_at',
        'notes',
    ];

    protected $casts = [
        'reserved_at' => 'datetime',
        'approved_at' => 'datetime',
        'ready_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'rejected_at' => 'datetime',
        'schedule_proposed_at' => 'datetime',
        'preferred_pickup_date' => 'date',
        'proposed_pickup_date' => 'date',
        'approved_pickup_date' => 'date',
        'quantity' => 'integer',
        'stock_deducted' => 'boolean',
    ];

    // ─── Relationships ───────────────────────────────────────

    /**
     * The consumer who made the reservation.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The food item that was reserved.
     */
    public function food()
    {
        return $this->belongsTo(Food::class);
    }

    /**
     * Payment record for this reservation.
     */
    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * Review associated with this reservation.
     */
    public function review()
    {
        return $this->hasOne(Review::class, 'reservation_id');
    }

    public function isReviewed(): bool
    {
        return $this->review()->exists();
    }

    // ─── Scopes ──────────────────────────────────────────────

    /**
     * Scope to only active reservations across the lifecycle.
     */
    public function scopeActive($query)
    {
        return $query->whereIn('status', self::ACTIVE_STATUSES);
    }

    /**
     * Scope to filter by a specific status.
     */
    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    // ─── Status Helpers ──────────────────────────────────────

    public function isPendingApproval(): bool
    {
        return $this->status === self::STATUS_PENDING_APPROVAL;
    }

    public function isAwaitingCustomerScheduleApproval(): bool
    {
        return $this->status === self::STATUS_AWAITING_CUSTOMER_SCHEDULE_APPROVAL;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isReadyForPickup(): bool
    {
        return $this->status === self::STATUS_READY_FOR_PICKUP;
    }

    public function isReserved(): bool
    {
        return $this->status === self::STATUS_RESERVED;
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING_APPROVAL => 'Pending Provider Approval',
            self::STATUS_AWAITING_CUSTOMER_SCHEDULE_APPROVAL => 'Awaiting Your Meetup Time Approval',
            self::STATUS_APPROVED => 'Approved',
            self::STATUS_READY_FOR_PICKUP => 'Ready for Pickup',
            self::STATUS_COMPLETED => 'Completed',
            self::STATUS_CANCELLED => 'Cancelled',
            self::STATUS_REJECTED => 'Rejected',
            self::STATUS_RESERVED => 'Reserved',
            default => ucfirst(str_replace('_', ' ', (string) $this->status)),
        };
    }

    public function canProposeScheduleChange(): bool
    {
        return in_array($this->status, [
            self::STATUS_PENDING_APPROVAL,
            self::STATUS_AWAITING_CUSTOMER_SCHEDULE_APPROVAL,
            self::STATUS_RESERVED,
        ], true);
    }

    public function canBeApproved(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING_APPROVAL, self::STATUS_RESERVED], true);
    }

    public function canBeRejected(): bool
    {
        return in_array($this->status, [
            self::STATUS_PENDING_APPROVAL,
            self::STATUS_AWAITING_CUSTOMER_SCHEDULE_APPROVAL,
            self::STATUS_APPROVED,
            self::STATUS_RESERVED,
        ], true);
    }

    public function canBeMarkedReadyForPickup(): bool
    {
        return in_array($this->status, [self::STATUS_APPROVED, self::STATUS_RESERVED], true);
    }

    /**
     * Payment method helpers (kept separate from reservation lifecycle status).
     */
    public function isCashOnDelivery(): bool
    {
        return $this->payment_method === self::PAYMENT_METHOD_COD;
    }

    public function canCustomerChoosePayment(?Food $food = null): bool
    {
        $food = $food ?? $this->food;
        if (!$food || $food->donation_status || (float) $food->price <= 0) {
            return false;
        }

        if (!in_array($this->status, [self::STATUS_APPROVED, self::STATUS_READY_FOR_PICKUP], true)) {
            return false;
        }

        return $this->payment_status !== 'paid';
    }

    public function hasSatisfiedPaymentCondition(?Food $food = null): bool
    {
        $food = $food ?? $this->food;
        if (!$food || $food->donation_status || (float) $food->price <= 0 || $this->payment_status === 'not_required') {
            return true;
        }

        if ($this->payment_status === 'paid') {
            return true;
        }

        if ($this->isCashOnDelivery()) {
            return true;
        }

        return false;
    }

    /**
     * A reservation can only be cancelled if it is currently active.
     */
    public function canBeCancelled(): bool
    {
        return $this->isActive();
    }

    /**
     * Check whether the scheduled pickup date & time has already passed.
     */
    public function hasPickupTimePassed(): bool
    {
        $date = $this->approved_pickup_date ?? $this->proposed_pickup_date ?? $this->preferred_pickup_date;
        $time = $this->approved_pickup_time ?? $this->proposed_pickup_time ?? $this->preferred_pickup_time;

        if (!$date) {
            return false;
        }

        try {
            $dateTimeStr = $date->format('Y-m-d') . ' ' . ($time ?: '23:59:59');
            return \Carbon\Carbon::parse($dateTimeStr)->isPast();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * A reservation can only be completed once approved (or ready/reserved) AND payment condition is satisfied.
     */
    public function canBeCompleted(): bool
    {
        return in_array($this->status, [self::STATUS_APPROVED, self::STATUS_READY_FOR_PICKUP, self::STATUS_RESERVED], true);
    }

    // ─── Pickup Schedule Helpers ─────────────────────────────

    public function isSchedulePending(): bool
    {
        return $this->pickup_schedule_status === 'pending' || empty($this->pickup_schedule_status);
    }

    public function isScheduleApproved(): bool
    {
        return $this->pickup_schedule_status === 'approved';
    }

    public function isScheduleAdjusted(): bool
    {
        return $this->pickup_schedule_status === 'adjusted';
    }

    public function getFormattedPreferredScheduleAttribute(): ?string
    {
        if (!$this->preferred_pickup_date) {
            return null;
        }
        $dateStr = $this->preferred_pickup_date->format('M d, Y');
        $timeStr = $this->preferred_pickup_time ? \Carbon\Carbon::parse($this->preferred_pickup_time)->format('g:i A') : '';
        return trim("{$dateStr} {$timeStr}");
    }

    public function getFormattedProposedScheduleAttribute(): ?string
    {
        $date = $this->proposed_pickup_date ?? ($this->isScheduleAdjusted() ? $this->approved_pickup_date : null);
        $time = $this->proposed_pickup_time ?? ($this->isScheduleAdjusted() ? $this->approved_pickup_time : null);

        if (!$date) {
            return null;
        }
        $dateStr = $date->format('M d, Y');
        $timeStr = $time ? \Carbon\Carbon::parse($time)->format('g:i A') : '';
        return trim("{$dateStr} {$timeStr}");
    }

    public function getFormattedApprovedScheduleAttribute(): ?string
    {
        if (!$this->approved_pickup_date) {
            return null;
        }
        $dateStr = $this->approved_pickup_date->format('M d, Y');
        $timeStr = $this->approved_pickup_time ? \Carbon\Carbon::parse($this->approved_pickup_time)->format('g:i A') : '';
        return trim("{$dateStr} {$timeStr}");
    }

    public function getScheduleProposalTokenAttribute(): ?string
    {
        return $this->schedule_proposed_at?->format('Y-m-d H:i:s');
    }
}
