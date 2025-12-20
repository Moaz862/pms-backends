<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PettyCashExpense extends Model
{
    use HasFactory;

    protected $fillable = [
        'fund_id',
        'expense_date',
        'amount',
        'category',
        'description',
        'receipt_number',
        'receipt_file',
        'status',
        'approved_by',
        'approved_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'expense_date' => 'date',
        'amount' => 'decimal:2',
        'approved_at' => 'datetime',
    ];

    /**
     * Get the fund that this expense belongs to
     */
    public function fund(): BelongsTo
    {
        return $this->belongsTo(PettyCashFund::class, 'fund_id');
    }

    /**
     * Get the user who approved this expense
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Get the user who created this expense
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last updated this expense
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Generate unique expense number
     */
    public static function generateExpenseNumber(): string
    {
        $year = date('Y');
        $lastExpense = self::where('expense_number', 'like', "PCE-{$year}-%")
            ->orderBy('expense_number', 'desc')
            ->first();
        
        if ($lastExpense) {
            $lastNumber = (int) substr($lastExpense->expense_number, -3);
            $nextNumber = $lastNumber + 1;
        } else {
            $nextNumber = 1;
        }
        
        return "PCE-{$year}-" . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Approve the expense
     */
    public function approve(User $approver): void
    {
        $this->update([
            'status' => 'APPROVED',
            'approved_by' => $approver->id,
            'approved_at' => now(),
        ]);

        // Update fund balance
        $this->fund->updateBalance($this->amount, 'expense');
    }

    /**
     * Reject the expense
     */
    public function reject(): void
    {
        $this->update([
            'status' => 'REJECTED',
        ]);
    }

    /**
     * Check if expense can be approved
     */
    public function canBeApproved(): bool
    {
        return $this->status === 'PENDING' && $this->fund->hasSufficientBalance($this->amount);
    }

    /**
     * Check if expense can be rejected
     */
    public function canBeRejected(): bool
    {
        return $this->status === 'PENDING';
    }

    /**
     * Get formatted amount
     */
    public function getFormattedAmountAttribute(): string
    {
        return number_format($this->amount, 2) . ' AED';
    }

    /**
     * Get category label
     */
    public function getCategoryLabelAttribute(): string
    {
        $labels = [
            'OFFICE_SUPPLIES' => 'Office Supplies',
            'MEALS' => 'Meals',
            'TRANSPORT' => 'Transport',
            'UTILITIES' => 'Utilities',
            'MAINTENANCE' => 'Maintenance',
            'OTHER' => 'Other',
        ];

        return $labels[$this->category] ?? $this->category;
    }
}