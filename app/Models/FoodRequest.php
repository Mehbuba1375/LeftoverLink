<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FoodRequest extends Model
{
    use HasFactory;

    protected $table = 'food_requests';

    const STATUS_PENDING = 'pending';
    const STATUS_AWAITING_NGO_SCHEDULE_APPROVAL = 'awaiting_ngo_schedule_approval';
    const STATUS_APPROVED = 'approved';
    const STATUS_READY_FOR_PICKUP = 'ready_for_pickup';
    const STATUS_COMPLETED = 'completed';
    const STATUS_REJECTED = 'rejected';
    const STATUS_CANCELLED = 'cancelled';

    const ACTIVE_STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_AWAITING_NGO_SCHEDULE_APPROVAL,
        self::STATUS_APPROVED,
        self::STATUS_READY_FOR_PICKUP,
    ];

    protected $fillable = [
        'user_id',
        'food_id',
        'quantity',
        'stock_deducted',
        'status',
        'pending_lock_key',
        'notes',
        'preferred_pickup_date',
        'preferred_pickup_time',
        'proposed_pickup_date',
        'proposed_pickup_time',
        'approved_pickup_date',
        'approved_pickup_time',
        'pickup_schedule_status',
        'schedule_proposed_at',
        'approved_at',
        'ready_at',
        'completed_at',
        'rejected_at',
        'cancelled_at',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'stock_deducted' => 'boolean',
        'preferred_pickup_date' => 'date',
        'proposed_pickup_date' => 'date',
        'approved_pickup_date' => 'date',
        'schedule_proposed_at' => 'datetime',
        'approved_at' => 'datetime',
        'ready_at' => 'datetime',
        'completed_at' => 'datetime',
        'rejected_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    // ─── Relationships ───────────────────────────────────────

    /**
     * The NGO user who created the request.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The donated food item requested.
     */
    public function food()
    {
        return $this->belongsTo(Food::class);
    }

    // ─── Helper Methods ──────────────────────────────────────

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isAwaitingNgoScheduleApproval(): bool
    {
        return $this->status === self::STATUS_AWAITING_NGO_SCHEDULE_APPROVAL;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isReadyForPickup(): bool
    {
        return $this->status === self::STATUS_READY_FOR_PICKUP;
    }

    public function isCompleted(): bool
    {
        return $this->status === self::STATUS_COMPLETED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public function getStatusLabelAttribute(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Pending Review',
            self::STATUS_AWAITING_NGO_SCHEDULE_APPROVAL => 'Awaiting NGO Schedule Approval',
            self::STATUS_APPROVED => 'Approved',
            self::STATUS_READY_FOR_PICKUP => 'Ready for Pickup',
            self::STATUS_COMPLETED => 'Completed',
            self::STATUS_REJECTED => 'Rejected',
            self::STATUS_CANCELLED => 'Cancelled',
            default => ucfirst(str_replace('_', ' ', (string) $this->status)),
        };
    }

    public function canBeApproved(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function canProposeScheduleChange(): bool
    {
        return in_array($this->status, [
            self::STATUS_PENDING,
            self::STATUS_AWAITING_NGO_SCHEDULE_APPROVAL,
        ], true);
    }

    public function canBeMarkedReadyForPickup(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function canBeCompleted(): bool
    {
        return in_array($this->status, [
            self::STATUS_APPROVED,
            self::STATUS_READY_FOR_PICKUP,
        ], true);
    }

    public function canBeRejected(): bool
    {
        return in_array($this->status, [
            self::STATUS_PENDING,
            self::STATUS_AWAITING_NGO_SCHEDULE_APPROVAL,
            self::STATUS_APPROVED,
        ], true);
    }

    public function canBeCancelled(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public function isScheduleAdjusted(): bool
    {
        return $this->pickup_schedule_status === 'adjusted';
    }

    public function isScheduleApproved(): bool
    {
        return $this->pickup_schedule_status === 'approved';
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
        if (!$this->proposed_pickup_date) {
            return null;
        }
        $dateStr = $this->proposed_pickup_date->format('M d, Y');
        $timeStr = $this->proposed_pickup_time ? \Carbon\Carbon::parse($this->proposed_pickup_time)->format('g:i A') : '';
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
