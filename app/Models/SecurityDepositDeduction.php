<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SecurityDepositDeduction extends Model
{
    use HasFactory;

    protected $fillable = [
        'deposit_id',
        'deduction_number',
        'deduction_type',
        'amount',
        'reason',
        'maintenance_request_id',
        'related_payable_id',
        'status',
        'approved_by',
        'approved_at',
        'approval_notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'approved_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    // Relationships
    public function deposit(): BelongsTo
    {
        return $this->belongsTo(SecurityDeposit::class, 'deposit_id');
    }

    public function maintenanceRequest(): BelongsTo
    {
        return $this->belongsTo(MaintenanceRequest::class);
    }

    public function relatedPayable(): BelongsTo
    {
        return $this->belongsTo(Payable::class, 'related_payable_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    // Scopes
    public function scopePending($query)
    {
        return $query->where('status', 'PENDING');
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'APPROVED');
    }

    public function scopeRejected($query)
    {
        return $query->where('status', 'REJECTED');
    }

    public function scopeByType($query, string $type)
    {
        return $query->where('deduction_type', $type);
    }

    // Helper methods
    public function generateDeductionNumber(): string
    {
        $year = date('Y');
        $lastDeduction = self::where('deduction_number', 'like', "DED-{$year}-%")
            ->orderBy('deduction_number', 'desc')
            ->first();
        
        if ($lastDeduction) {
            $lastNumber = (int) substr($lastDeduction->deduction_number, -3);
            $nextNumber = $lastNumber + 1;
        } else {
            $nextNumber = 1;
        }
        
        return "DED-{$year}-" . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);
    }

    public function approve(User $approver, ?string $notes = null): void
    {
        $this->status = 'APPROVED';
        $this->approved_by = $approver->id;
        $this->approved_at = now();
        $this->approval_notes = $notes;
        $this->save();

        // Update the security deposit balance
        $this->deposit->addDeduction($this);
    }

    public function reject(User $rejector, ?string $notes = null): void
    {
        $this->status = 'REJECTED';
        $this->approved_by = $rejector->id;
        $this->approved_at = now();
        $this->approval_notes = $notes;
        $this->save();
    }

    public function canBeApproved(): bool
    {
        return $this->status === 'PENDING';
    }

    public function canBeRejected(): bool
    {
        return $this->status === 'PENDING';
    }

    public function getFormattedAmountAttribute(): string
    {
        return number_format($this->amount, 2) . ' AED';
    }

    public function getStatusBadgeAttribute(): string
    {
        return match($this->status) {
            'PENDING' => 'warning',
            'APPROVED' => 'success',
            'REJECTED' => 'danger',
            default => 'secondary'
        };
    }

    public function getDeductionTypeLabelAttribute(): string
    {
        return match($this->deduction_type) {
            'MAINTENANCE' => 'Maintenance',
            'DAMAGE' => 'Damage',
            'CLEANING' => 'Cleaning',
            'UNPAID_RENT' => 'Unpaid Rent',
            'PENALTY' => 'Penalty',
            'UTILITIES' => 'Utilities',
            'OTHER' => 'Other',
            default => $this->deduction_type
        };
    }
}
