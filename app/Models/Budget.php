<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Budget extends Model
{
    use HasFactory;

    protected $fillable = [
        'budget_name',
        'budget_type',
        'period_type',
        'fiscal_year',
        'period_number',
        'start_date',
        'end_date',
        'account_id',
        'branch_id',
        'budgeted_amount',
        'notes',
        'status',
        'approved_by',
        'approved_at',
        'created_by',
    ];

    protected $casts = [
        'fiscal_year' => 'integer',
        'period_number' => 'integer',
        'start_date' => 'date',
        'end_date' => 'date',
        'budgeted_amount' => 'decimal:2',
        'approved_at' => 'datetime',
    ];

    /**
     * Append period_name to model
     */
    protected $appends = ['period_name'];

    // Relationships
    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'account_id');
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function createdByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    // Scopes
    public function scopeActive($query)
    {
        return $query->where('status', 'ACTIVE');
    }

    public function scopeApproved($query)
    {
        return $query->where('status', 'APPROVED');
    }

    public function scopeForFiscalYear($query, $year)
    {
        return $query->where('fiscal_year', $year);
    }

    public function scopeForPeriod($query, $periodType, $periodNumber = null)
    {
        $query->where('period_type', $periodType);
        if ($periodNumber !== null) {
            $query->where('period_number', $periodNumber);
        }
        return $query;
    }

    public function scopeForBranch($query, $branchId)
    {
        return $query->where('branch_id', $branchId);
    }

    // Helper methods
    public function isActive(): bool
    {
        return $this->status === 'ACTIVE';
    }

    public function isApproved(): bool
    {
        return in_array($this->status, ['APPROVED', 'ACTIVE']);
    }

    /**
     * Get period name
     */
    public function getPeriodNameAttribute(): string
    {
        if ($this->period_type === 'YEAR') {
            return (string) $this->fiscal_year;
        } elseif ($this->period_type === 'QUARTER') {
            return "Q{$this->period_number} {$this->fiscal_year}";
        } else {
            $monthNames = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            return ($monthNames[$this->period_number] ?? 'Month ' . $this->period_number) . ' ' . $this->fiscal_year;
        }
    }

    /**
     * Calculate actual amount for this budget period
     */
    public function getActualAmount(): float
    {
        if (!$this->account_id) {
            // General budget - calculate from all transactions in period based on budget type
            if ($this->budget_type === 'INCOME') {
                // Sum all income transactions
                return \App\Models\FinancialVoucher::where('voucher_type', 'RECEIPT')
                    ->whereBetween('voucher_date', [$this->start_date, $this->end_date])
                    ->where('status', 'POSTED')
                    ->when($this->branch_id, function($q) {
                        $q->where('branch_id', $this->branch_id);
                    })
                    ->sum('amount');
            } elseif ($this->budget_type === 'EXPENSE') {
                // Sum all expense transactions
                return \App\Models\Payable::where('status', 'PAID')
                    ->whereBetween('payment_date', [$this->start_date, $this->end_date])
                    ->when($this->branch_id, function($q) {
                        $q->where('branch_id', $this->branch_id);
                    })
                    ->sum('amount');
            }
            return 0;
        }

        // Calculate from journal entries for this account in this period
        $debits = \App\Models\JournalEntryLine::where('account_id', $this->account_id)
            ->whereHas('journalEntry', function($q) {
                $q->whereBetween('entry_date', [$this->start_date, $this->end_date])
                  ->where('is_posted', true)
                  ->when($this->branch_id, function($q2) {
                      $q2->where('branch_id', $this->branch_id);
                  });
            })
            ->sum('debit_amount');

        $credits = \App\Models\JournalEntryLine::where('account_id', $this->account_id)
            ->whereHas('journalEntry', function($q) {
                $q->whereBetween('entry_date', [$this->start_date, $this->end_date])
                  ->where('is_posted', true)
                  ->when($this->branch_id, function($q2) {
                      $q2->where('branch_id', $this->branch_id);
                  });
            })
            ->sum('credit_amount');

        // For expense accounts: actual = debits - credits
        // For income accounts: actual = credits - debits
        $account = $this->account;
        if ($account && in_array($account->account_type, ['expense', 'asset'])) {
            return $debits - $credits;
        } else {
            return $credits - $debits;
        }
    }

    /**
     * Calculate variance (actual - budgeted)
     */
    public function getVariance(): float
    {
        return $this->getActualAmount() - $this->budgeted_amount;
    }

    /**
     * Calculate variance percentage
     */
    public function getVariancePercentage(): float
    {
        if ($this->budgeted_amount == 0) {
            return 0;
        }
        return ($this->getVariance() / $this->budgeted_amount) * 100;
    }
}
