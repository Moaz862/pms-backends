<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Cheque extends Model
{
    use HasFactory;

    protected $fillable = [
        'cheque_number',
        'amount',
        'currency',
        'method',
        'issue_date',
        'issued_date',
        'due_date',
        'submission_date',
        'deposit_date',
        'clearance_date',
        'bounce_date',
        'return_date',
        'status_date',
        'bank_name',
        'account_number',
        'status',
        'receipt',
        'received_from',
        'fee_item',
        'pay_to',
        'replaced',
        'contract_id',
        'contract_unit_id',
        'contract_reference',
        'property_id',
        'property_name',
        'unit_id',
        'unit_number',
        'tenant_id',
        'tenant_name',
        'payment_plan_id',
        'replaced_by_cheque_id',
        'replacement_status',
        'partial_paid_amount',
        'notes',
        'metadata',
        'voucher_number',
        'processing_days',
        'is_on_hold',
        'hold_reason',
        'cancel_reason',
        'return_reason',
        'reverse_reason',
        'bounce_reason',
        'tenant_status',
        // New status transition fields
        'submitted_to_bank',
        'handed_over_to',
        'hold_date',
        'hold_notes',
        'cancel_notes',
        'status_updated_by',
        'status_updated_at',
        'cheque_type', // 'issued' for issued cheques, null for regular cheques
        'invoice_number',
        'debit_account_id',
        'credit_account_id'
    ];

    protected $casts = [
        'issue_date' => 'date',
        'issued_date' => 'date', 
        'due_date' => 'date',
        'submission_date' => 'date',
        'deposit_date' => 'date',
        'clearance_date' => 'date',
        'bounce_date' => 'date',
        'return_date' => 'date',
        'hold_date' => 'date',
        'status_date' => 'datetime',
        'status_updated_at' => 'datetime',
        'amount' => 'decimal:2',
        'partial_paid_amount' => 'decimal:2',
        'is_on_hold' => 'boolean',
        'metadata' => 'json'
    ];

    // Status constants
    const STATUS_NEW = 'new';
    const STATUS_SUBMITTED = 'submitted';
    const STATUS_CLEARED = 'cleared';
    const STATUS_BOUNCED = 'bounced';
    const STATUS_ON_HOLD = 'on_hold';
    const STATUS_CANCELLED = 'cancelled';
    
    // Legacy statuses (for backward compatibility)
    const STATUS_PENDING = 'pending';
    const STATUS_RETURNED = 'returned';
    const STATUS_DEPOSITED = 'deposited';
    const STATUS_REPLACED = 'replaced';

    // Replacement statuses
    const REPLACEMENT_PENDING = 'pending';
    const REPLACEMENT_PARTIAL = 'partial';
    const REPLACEMENT_REPLACED = 'replaced';

    // Event types
    const EVENT_HOLD = 'hold';
    const EVENT_UNHOLD = 'unhold';
    const EVENT_BOUNCE = 'bounce';
    const EVENT_REVERSE_CLEAR = 'reverse_clear';
    const EVENT_SUBMIT = 'submit';
    const EVENT_CLEAR = 'clear';
    const EVENT_RETURN = 'return';
    const EVENT_CANCEL = 'cancel';
    const EVENT_REPLACE = 'replace';
    const EVENT_PARTIAL_PAYMENT = 'partial_payment';

    /**
     * Boot method for model events
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($cheque) {
            // Set status_date when creating
            $cheque->status_date = now();
        });

        static::updating(function ($cheque) {
            // Update status_date when status changes
            if ($cheque->isDirty('status')) {
                $cheque->status_date = now();
            }
        });

        static::created(function ($cheque) {
            self::dispatchChequeSummaryJob();
        });

        static::updated(function ($cheque) {
            if ($cheque->isDirty('status') || $cheque->isDirty('due_date') || $cheque->isDirty('amount')) {
                self::dispatchChequeSummaryJob();
            }
        });

        static::deleted(function ($cheque) {
            self::dispatchChequeSummaryJob();
        });
    }

    protected static function dispatchChequeSummaryJob(): void
    {
        \App\Jobs\RecalculateChequeSummaries::dispatch(null);
    }

    // ========================================
    // RELATIONSHIPS
    // ========================================

    /**
     * Get the contract associated with the cheque
     */
    public function contract()
    {
        return $this->belongsTo(Contract::class, 'contract_id');
    }

    /**
     * Get the property associated with the cheque
     */
    public function property()
    {
        return $this->belongsTo(Property::class, 'property_id');
    }

    /**
     * Get the unit associated with the cheque
     */
    public function unit()
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    /**
     * Get the tenant associated with the cheque
     */
    public function tenant()
    {
        return $this->belongsTo(Contact::class, 'tenant_id');
    }

    /**
     * Get the payment plan associated with the cheque
     */
    public function paymentPlan()
    {
        return $this->belongsTo(PaymentPlan::class, 'payment_plan_id');
    }

    /**
     * Get the cheque that replaced this one
     */
    public function replacedBy()
    {
        return $this->belongsTo(Cheque::class, 'replaced_by_cheque_id');
    }

    /**
     * Get cheques that this one replaced
     */
    public function replacements()
    {
        return $this->hasMany(Cheque::class, 'replaced_by_cheque_id');
    }

    /**
     * Get all events for this cheque
     */
    public function events()
    {
        return $this->hasMany(ChequeEvent::class, 'cheque_id');
    }

    /**
     * Get all vouchers for this cheque
     */
    public function vouchers()
    {
        return $this->hasMany(ChequeVoucher::class, 'cheque_id');
    }

    /**
     * Get the primary voucher for this cheque (singular)
     * This is an alias for the first voucher in the vouchers relationship
     */
    public function voucher()
    {
        return $this->hasOne(ChequeVoucher::class, 'cheque_id');
    }

    /**
     * Get all files for this cheque
     */
    public function files()
    {
        return $this->hasMany(ChequeFile::class, 'cheque_id');
    }

    // ========================================
    // ACCESSOR & MUTATOR METHODS
    // ========================================

    /**
     * Get normalized status (legacy compatibility)
     */
    public function getNormalizedStatusAttribute()
    {
        return match($this->status) {
            self::STATUS_PENDING => self::STATUS_SUBMITTED,
            self::STATUS_RETURNED => self::STATUS_BOUNCED,
            default => $this->status
        };
    }

    /**
     * Check if cheque is overdue
     */
    public function getIsOverdueAttribute()
    {
        return $this->due_date < now() && !in_array($this->status, [
            self::STATUS_CLEARED, 
            self::STATUS_CANCELLED
        ]);
    }

    /**
     * Get days until due date
     */
    public function getDaysUntilDueAttribute()
    {
        if ($this->due_date >= now()) {
            return now()->diffInDays($this->due_date);
        }
        return 0;
    }

    /**
     * Get days overdue
     */
    public function getDaysOverdueAttribute()
    {
        if ($this->due_date < now()) {
            return $this->due_date->diffInDays(now());
        }
        return 0;
    }

    /**
     * Format amount with currency
     */
    public function getFormattedAmountAttribute()
    {
        return ($this->currency ?? 'AED') . ' ' . number_format($this->amount, 2);
    }

    /**
     * Get owner name from property relationship
     */
    public function getOwnerNameAttribute()
    {
        return $this->property && $this->property->owner 
            ? $this->property->owner->name 
            : null;
    }

    // ========================================
    // SCOPE METHODS
    // ========================================

    /**
     * Scope for filtering by status
     */
    public function scopeByStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope for pending cheques
     */
    public function scopePending($query)
    {
        return $query->whereIn('status', [self::STATUS_NEW, self::STATUS_SUBMITTED, self::STATUS_PENDING]);
    }

    /**
     * Scope for cleared cheques
     */
    public function scopeCleared($query)
    {
        return $query->where('status', self::STATUS_CLEARED);
    }

    /**
     * Scope for bounced cheques
     */
    public function scopeBounced($query)
    {
        return $query->where('status', self::STATUS_BOUNCED);
    }

    /**
     * Scope for overdue cheques
     */
    public function scopeOverdue($query)
    {
        return $query->where('due_date', '<', now())
                    ->whereNotIn('status', [self::STATUS_CLEARED, self::STATUS_CANCELLED]);
    }

    /**
     * Scope for due today
     */
    public function scopeDueToday($query)
    {
        return $query->whereDate('due_date', now()->toDateString())
                    ->whereIn('status', [self::STATUS_NEW, self::STATUS_SUBMITTED, self::STATUS_PENDING]);
    }

    /**
     * Scope for on hold cheques
     */
    public function scopeOnHold($query)
    {
        return $query->where('is_on_hold', true);
    }

    /**
     * Scope for contract cheques
     */
    public function scopeForContract($query, $contractId)
    {
        return $query->where('contract_id', $contractId);
    }

    // ========================================
    // STATUS MANAGEMENT METHODS
    // ========================================

    /**
     * Get allowed status transitions from current status
     */
    public function getAllowedTransitions()
    {
        return match($this->status) {
            self::STATUS_NEW => [self::STATUS_SUBMITTED, self::STATUS_ON_HOLD, self::STATUS_CANCELLED],
            self::STATUS_SUBMITTED => [self::STATUS_CLEARED, self::STATUS_BOUNCED, self::STATUS_ON_HOLD, self::STATUS_CANCELLED],
            self::STATUS_ON_HOLD => [self::STATUS_SUBMITTED, self::STATUS_CANCELLED],
            self::STATUS_BOUNCED => [self::STATUS_SUBMITTED, self::STATUS_CANCELLED, self::STATUS_REPLACED],
            self::STATUS_CLEARED => [], // Terminal state
            self::STATUS_CANCELLED => [], // Terminal state
            default => []
        };
    }

    /**
     * Check if status transition is allowed
     */
    public function canTransitionTo($newStatus)
    {
        return in_array($newStatus, $this->getAllowedTransitions());
    }

    /**
     * Validate and transition status
     */
    public function transitionTo($newStatus, $userId, $userName, $data = [])
    {
        if (!$this->canTransitionTo($newStatus)) {
            throw new \Exception("Cannot transition from {$this->status} to {$newStatus}");
        }

        $oldStatus = $this->status;
        
        // Update status and related fields
        $updateData = [
            'status' => $newStatus,
            'status_date' => now(),
            'status_updated_by' => $userId,
            'status_updated_at' => now()
        ];

        // Add specific fields based on new status
        switch ($newStatus) {
            case self::STATUS_SUBMITTED:
                $updateData['submission_date'] = $data['date'] ?? now();
                $updateData['submitted_to_bank'] = $data['submitted_to_bank'] ?? null;
                $updateData['handed_over_to'] = $data['handed_over_to'] ?? null;
                break;
                
            case self::STATUS_ON_HOLD:
                $updateData['is_on_hold'] = true;
                $updateData['hold_date'] = $data['hold_date'] ?? now();
                $updateData['hold_reason'] = $data['reason'] ?? null;
                $updateData['hold_notes'] = $data['notes'] ?? null;
                break;
                
            case self::STATUS_CANCELLED:
                $updateData['cancel_reason'] = $data['reason'] ?? null;
                $updateData['cancel_notes'] = $data['notes'] ?? null;
                $updateData['is_on_hold'] = false; // Clear hold status
                break;
                
            case self::STATUS_CLEARED:
                $updateData['clearance_date'] = $data['date'] ?? now();
                $updateData['voucher_number'] = $data['voucher_number'] ?? null;
                $updateData['is_on_hold'] = false; // Clear hold status
                break;
                
            case self::STATUS_BOUNCED:
                $updateData['bounce_date'] = $data['date'] ?? now();
                $updateData['bounce_reason'] = $data['reason'] ?? null;
                $updateData['is_on_hold'] = false; // Clear hold status
                break;
        }

        $this->update($updateData);

        // Log the status change event
        $eventType = match($newStatus) {
            self::STATUS_SUBMITTED => self::EVENT_SUBMIT,
            self::STATUS_ON_HOLD => self::EVENT_HOLD,
            self::STATUS_CANCELLED => self::EVENT_CANCEL,
            self::STATUS_CLEARED => self::EVENT_CLEAR,
            self::STATUS_BOUNCED => self::EVENT_BOUNCE,
            default => 'status_change'
        };

        $remarks = "Status changed from {$oldStatus} to {$newStatus}";
        if (isset($data['remarks'])) {
            $remarks .= ": " . $data['remarks'];
        }

        $this->logEvent($eventType, $userId, $userName, $remarks);

        return $this;
    }

    /**
     * Submit cheque for processing
     */
    public function submit($userId, $userName, $remarks = null)
    {
        $this->update([
            'status' => self::STATUS_SUBMITTED,
            'submission_date' => now(),
            'status_date' => now()
        ]);

        return $this->logEvent(self::EVENT_SUBMIT, $userId, $userName, $remarks);
    }

    /**
     * Clear the cheque
     */
    public function clear($userId, $userName, $voucherNumber = null, $remarks = null)
    {
        $this->update([
            'status' => self::STATUS_CLEARED,
            'clearance_date' => now(),
            'voucher_number' => $voucherNumber,
            'status_date' => now()
        ]);

        return $this->logEvent(self::EVENT_CLEAR, $userId, $userName, $remarks);
    }

    /**
     * Bounce the cheque
     */
    public function bounce($userId, $userName, $reason = null)
    {
        $this->update([
            'status' => self::STATUS_BOUNCED,
            'bounce_date' => now(),
            'bounce_reason' => $reason,
            'status_date' => now()
        ]);

        return $this->logEvent(self::EVENT_BOUNCE, $userId, $userName, $reason);
    }

    /**
     * Put cheque on hold
     */
    public function hold($userId, $userName, $reason = null)
    {
        $this->update([
            'is_on_hold' => true,
            'hold_reason' => $reason,
            'status_date' => now()
        ]);

        return $this->logEvent(self::EVENT_HOLD, $userId, $userName, $reason);
    }

    /**
     * Remove cheque from hold
     */
    public function unhold($userId, $userName, $remarks = null)
    {
        $this->update([
            'is_on_hold' => false,
            'hold_reason' => null,
            'status_date' => now()
        ]);

        return $this->logEvent(self::EVENT_UNHOLD, $userId, $userName, $remarks);
    }

    /**
     * Cancel the cheque
     */
    public function cancel($userId, $userName, $reason = null)
    {
        $this->update([
            'status' => self::STATUS_CANCELLED,
            'cancel_reason' => $reason,
            'status_date' => now()
        ]);

        return $this->logEvent(self::EVENT_CANCEL, $userId, $userName, $reason);
    }

    /**
     * Log an event for this cheque
     */
    public function logEvent($eventType, $userId, $userName, $remarks = null)
    {
        return $this->events()->create([
            'event_type' => $eventType,
            'timestamp' => now(),
            'user_id' => $userId,
            'user_name' => $userName,
            'remarks' => $remarks
        ]);
    }

    // ========================================
    // UTILITY METHODS
    // ========================================

    /**
     * Get status display name
     */
    public function getStatusDisplayAttribute()
    {
        return match($this->status) {
            self::STATUS_NEW => 'New',
            self::STATUS_SUBMITTED => 'Submitted',
            self::STATUS_CLEARED => 'Cleared',
            self::STATUS_BOUNCED => 'Bounced',
            self::STATUS_ON_HOLD => 'On Hold',
            self::STATUS_CANCELLED => 'Cancelled',
            self::STATUS_PENDING => 'Pending', // Legacy
            self::STATUS_RETURNED => 'Returned', // Legacy
            default => ucfirst($this->status)
        };
    }

    /**
     * Get status color for UI
     */
    public function getStatusColorAttribute()
    {
        return match($this->status) {
            self::STATUS_NEW => 'blue',
            self::STATUS_SUBMITTED => 'yellow',
            self::STATUS_CLEARED => 'green',
            self::STATUS_BOUNCED => 'red',
            self::STATUS_ON_HOLD => 'orange',
            self::STATUS_CANCELLED => 'gray',
            default => 'gray'
        };
    }

    /**
     * Get replaced display text with partial payment info
     */
    public function getReplacedDisplayAttribute()
    {
        // If fully replaced by another cheque
        if ($this->replaced_by_cheque_id && $this->replacement_status === self::REPLACEMENT_REPLACED) {
            $replacementCheque = Cheque::find($this->replaced_by_cheque_id);
            return $replacementCheque ? "Replaced by: {$replacementCheque->cheque_number}" : "Replaced";
        }
        
        // If partially paid - show only the paid amount as number
        if ($this->partial_paid_amount > 0) {
            if ($this->replacement_status === self::REPLACEMENT_PARTIAL) {
                return number_format($this->partial_paid_amount, 2);
            }
            if ($this->replacement_status === self::REPLACEMENT_REPLACED) {
                return number_format($this->partial_paid_amount, 2);
            }
        }
        
        // Legacy replaced field (could be a number for cash replacement or other values)
        return $this->replaced ?? 'No';
    }
}