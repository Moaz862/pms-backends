<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JournalEntry extends Model
{
    use HasFactory;

    protected $fillable = [
        'entry_number',
        'entry_date',
        'description',
        'source_type',
        'source_id',
        'total_debit',
        'total_credit',
        'is_posted',
        'posted_by',
        'posted_date',
        'created_by',
        'updated_by',
        'notes',
        'branch_id',
    ];

    protected $casts = [
        'entry_date' => 'date',
        'total_debit' => 'decimal:2',
        'total_credit' => 'decimal:2',
        'is_posted' => 'boolean',
        'posted_date' => 'datetime'
    ];

    // Relationships
    public function lines(): HasMany
    {
        return $this->hasMany(JournalEntryLine::class);
    }

    public function financialVouchers(): HasMany
    {
        return $this->hasMany(FinancialVoucher::class);
    }

    public function postedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    // Scopes
    public function scopePosted($query)
    {
        return $query->where('is_posted', true);
    }

    public function scopeDraft($query)
    {
        return $query->where('is_posted', false);
    }

    public function scopeBySource($query, $sourceType, $sourceId = null)
    {
        $query = $query->where('source_type', $sourceType);
        if ($sourceId) {
            $query->where('source_id', $sourceId);
        }
        return $query;
    }

    /**
     * Scope to filter entries by branch.
     */
    public function scopeForBranch($query, $branchId)
    {
        return $query->where('branch_id', $branchId);
    }

    /**
     * Scope to filter entries by multiple branches.
     */
    public function scopeForBranches($query, array $branchIds)
    {
        return $query->whereIn('branch_id', $branchIds);
    }

    /**
     * Get the branch that this entry belongs to.
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    // Helper methods
    public function isBalanced()
    {
        return $this->total_debit == $this->total_credit;
    }

    public function post()
    {
        if (!$this->isBalanced()) {
            throw new \Exception('Journal entry is not balanced');
        }

        $this->update([
            'is_posted' => true,
            'posted_by' => auth()->id(),
            'posted_date' => now()
        ]);

        // Update account balances
        foreach ($this->lines as $line) {
            $account = ChartOfAccount::find($line->account_id);
            if ($account) {
                if ($line->debit_amount > 0) {
                    $account->updateBalance($line->debit_amount);
                } else {
                    $account->updateBalance(-$line->credit_amount);
                }
            }
        }
        
        // Create audit log
        try {
            \App\Models\FinanceAuditLog::create([
                'transaction_type' => 'JOURNAL_ENTRY',
                'transaction_id' => (string) $this->id,
                'action' => 'POST',
                'user_id' => auth()->id(),
                'user_name' => auth()->user() ? auth()->user()->name : 'System',
                'user_role' => auth()->user() ? (auth()->user()->role ?? 'User') : 'System',
                'details' => [
                    'entry_number' => $this->entry_number,
                    'description' => $this->description,
                    'source_type' => $this->source_type,
                    'source_id' => $this->source_id,
                    'total_debit' => $this->total_debit,
                    'total_credit' => $this->total_credit,
                    'lines_count' => $this->lines()->count()
                ],
                'amount' => $this->total_debit, // Use debit amount as representative
                'ip_address' => request()->ip(),
                'branch_id' => $this->branch_id
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error("Failed to create audit log for journal entry post", [
                'journal_entry_id' => $this->id,
                'error' => $e->getMessage()
            ]);
        }
    }

    public function reverse()
    {
        $this->update(['is_posted' => false]);

        // Create reversal entry
        $reversal = $this->replicate();
        $reversal->entry_number = $this->entry_number . '-R';
        $reversal->is_posted = false;
        $reversal->description = 'Reversal of ' . $this->description;
        $reversal->save();

        // Create reversal lines with opposite amounts
        foreach ($this->lines as $line) {
            $reversalLine = $line->replicate();
            $reversalLine->journal_entry_id = $reversal->id;
            $reversalLine->debit_amount = $line->credit_amount;
            $reversalLine->credit_amount = $line->debit_amount;
            $reversalLine->save();
        }

        $reversal->post();
        
        // Create audit log for reversal
        try {
            \App\Models\FinanceAuditLog::create([
                'transaction_type' => 'JOURNAL_ENTRY',
                'transaction_id' => (string) $this->id,
                'action' => 'REVERSE',
                'user_id' => auth()->id(),
                'user_name' => auth()->user() ? auth()->user()->name : 'System',
                'user_role' => auth()->user() ? (auth()->user()->role ?? 'User') : 'System',
                'details' => [
                    'original_entry_number' => $this->entry_number,
                    'reversal_entry_number' => $reversal->entry_number,
                    'description' => $this->description,
                    'reason' => 'Reversal of posted entry'
                ],
                'amount' => $this->total_debit,
                'ip_address' => request()->ip(),
                'branch_id' => $this->branch_id
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error("Failed to create audit log for journal entry reversal", [
                'journal_entry_id' => $this->id,
                'error' => $e->getMessage()
            ]);
        }
    }

    /**
     * Generate unique entry number
     */
    public static function generateEntryNumber(): string
    {
        $year = date('Y');
        $lastEntry = self::where('entry_number', 'like', "JE-{$year}-%")
            ->orderBy('entry_number', 'desc')
            ->first();
        
        if ($lastEntry) {
            $lastNumber = (int) substr($lastEntry->entry_number, -4);
            $nextNumber = $lastNumber + 1;
        } else {
            $nextNumber = 1;
        }
        
        return "JE-{$year}-" . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
    }
}
