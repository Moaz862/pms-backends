<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PettyCashReplenishment extends Model
{
    use HasFactory;

    protected $fillable = [
        'fund_id',
        'replenishment_number',
        'request_date',
        'amount',
        'reason',
        'status',
        'payable_id',
        'receipt_voucher_id',
        'approved_by',
        'approved_at',
        'processed_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'request_date' => 'date',
        'amount' => 'decimal:2',
        'approved_at' => 'datetime',
        'processed_at' => 'datetime',
    ];

    /**
     * Get the fund that this replenishment belongs to
     */
    public function fund(): BelongsTo
    {
        return $this->belongsTo(PettyCashFund::class, 'fund_id');
    }

    /**
     * Get the payable associated with this replenishment
     */
    public function payable(): BelongsTo
    {
        return $this->belongsTo(Payable::class, 'payable_id');
    }

    /**
     * Get the user who approved this replenishment
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Get the user who created this replenishment
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last updated this replenishment
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Generate unique replenishment number
     */
    public static function generateReplenishmentNumber(): string
    {
        $year = date('Y');
        $lastReplenishment = self::where('replenishment_number', 'like', "PCR-{$year}-%")
            ->orderBy('replenishment_number', 'desc')
            ->first();
        
        if ($lastReplenishment) {
            $lastNumber = (int) substr($lastReplenishment->replenishment_number, -3);
            $nextNumber = $lastNumber + 1;
        } else {
            $nextNumber = 1;
        }
        
        return "PCR-{$year}-" . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Approve the replenishment
     */
    public function approve(User $approver): void
    {
        $this->update([
            'status' => 'APPROVED',
            'approved_by' => $approver->id,
            'approved_at' => now(),
        ]);
    }

    /**
     * Reject the replenishment
     */
    public function reject(): void
    {
        $this->update([
            'status' => 'REJECTED',
        ]);
    }

    /**
     * Process the replenishment (link to payable)
     */
    public function process(Payable $payable): void
    {
        $this->update([
            'status' => 'PROCESSED',
            'payable_id' => $payable->id,
            'receipt_voucher_id' => $payable->receipt_number,
            'processed_at' => now(),
        ]);

        // Update fund balance
        $this->fund->updateBalance($this->amount, 'replenishment');
    }

    /**
     * Check if replenishment can be approved
     */
    public function canBeApproved(): bool
    {
        return $this->status === 'PENDING';
    }

    /**
     * Check if replenishment can be rejected
     */
    public function canBeRejected(): bool
    {
        return $this->status === 'PENDING';
    }

    /**
     * Check if replenishment can be processed
     */
    public function canBeProcessed(): bool
    {
        return $this->status === 'APPROVED';
    }

    /**
     * Get formatted amount
     */
    public function getFormattedAmountAttribute(): string
    {
        return number_format($this->amount, 2) . ' AED';
    }

    /**
     * Get status badge color
     */
    public function getStatusBadgeColorAttribute(): string
    {
        return match($this->status) {
            'PENDING' => 'secondary',
            'APPROVED' => 'default',
            'REJECTED' => 'destructive',
            'PROCESSED' => 'success',
            default => 'secondary'
        };
    }
}