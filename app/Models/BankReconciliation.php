<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BankReconciliation extends Model
{
    use HasFactory;

    protected $fillable = [
        'reconciliation_number',
        'account_id',
        'reconciliation_date',
        'book_balance',
        'bank_statement_balance',
        'adjusted_balance',
        'difference',
        'status',
        'notes',
        'reconciled_by',
        'reconciled_at',
        'branch_id',
    ];

    protected $casts = [
        'reconciliation_date' => 'date',
        'book_balance' => 'decimal:2',
        'bank_statement_balance' => 'decimal:2',
        'adjusted_balance' => 'decimal:2',
        'difference' => 'decimal:2',
        'reconciled_at' => 'datetime',
    ];

    // Relationships
    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'account_id');
    }

    public function reconciledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reconciled_by');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(BankReconciliationItem::class, 'reconciliation_id');
    }

    // Scopes
    public function scopeReconciled($query)
    {
        return $query->where('status', 'RECONCILED');
    }

    public function scopeDraft($query)
    {
        return $query->where('status', 'DRAFT');
    }

    // Helper methods
    public function isReconciled(): bool
    {
        return $this->status === 'RECONCILED';
    }

    public function isBalanced(): bool
    {
        return abs($this->difference) < 0.01;
    }

    /**
     * Generate unique reconciliation number
     */
    public static function generateReconciliationNumber(): string
    {
        $year = date('Y');
        $lastReconciliation = self::where('reconciliation_number', 'like', "REC-{$year}-%")
            ->orderBy('reconciliation_number', 'desc')
            ->first();
        
        if ($lastReconciliation) {
            $lastNumber = (int) substr($lastReconciliation->reconciliation_number, -4);
            $nextNumber = $lastNumber + 1;
        } else {
            $nextNumber = 1;
        }
        
        return "REC-{$year}-" . str_pad($nextNumber, 4, '0', STR_PAD_LEFT);
    }
}
