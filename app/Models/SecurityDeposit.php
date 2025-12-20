<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SecurityDeposit extends Model
{
    use HasFactory;

    protected $fillable = [
        'deposit_number',
        'contract_id',
        'tenant_id',
        'receipt_voucher_id',
        'original_amount',
        'current_balance',
        'total_deductions',
        'refundable_amount',
        'status',
        'refund_payable_id',
        'notes',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'original_amount' => 'decimal:2',
        'current_balance' => 'decimal:2',
        'total_deductions' => 'decimal:2',
        'refundable_amount' => 'decimal:2',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    // Relationships
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'tenant_id');
    }

    public function receiptVoucher(): BelongsTo
    {
        return $this->belongsTo(FinancialVoucher::class, 'receipt_voucher_id');
    }

    public function refundPayable(): BelongsTo
    {
        return $this->belongsTo(Payable::class, 'refund_payable_id');
    }

    public function deductions(): HasMany
    {
        return $this->hasMany(SecurityDepositDeduction::class, 'deposit_id');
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
    public function scopeActive($query)
    {
        return $query->where('status', 'ACTIVE');
    }

    public function scopeRefunded($query)
    {
        return $query->where('status', 'REFUNDED');
    }

    public function scopeForfeited($query)
    {
        return $query->where('status', 'FORFEITED');
    }

    // Helper methods
    public function generateDepositNumber(): string
    {
        $year = date('Y');
        $lastDeposit = self::where('deposit_number', 'like', "SD-{$year}-%")
            ->orderBy('deposit_number', 'desc')
            ->first();
        
        if ($lastDeposit) {
            $lastNumber = (int) substr($lastDeposit->deposit_number, -3);
            $nextNumber = $lastNumber + 1;
        } else {
            $nextNumber = 1;
        }
        
        return "SD-{$year}-" . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);
    }

    public function calculateRefundableAmount(): float
    {
        return $this->original_amount - $this->total_deductions;
    }

    public function updateBalance(): void
    {
        $this->refundable_amount = $this->calculateRefundableAmount();
        $this->save();
    }

    public function addDeduction(SecurityDepositDeduction $deduction): void
    {
        if ($deduction->status === 'APPROVED') {
            $this->current_balance -= $deduction->amount;
            $this->total_deductions += $deduction->amount;
            $this->updateBalance();
        }
    }

    public function removeDeduction(SecurityDepositDeduction $deduction): void
    {
        if ($deduction->status === 'APPROVED') {
            $this->current_balance += $deduction->amount;
            $this->total_deductions -= $deduction->amount;
            $this->updateBalance();
        }
    }

    public function canBeRefunded(): bool
    {
        return $this->status === 'ACTIVE' && $this->refundable_amount > 0;
    }

    public function getFormattedAmountAttribute(): string
    {
        return number_format($this->original_amount, 2) . ' AED';
    }

    public function getFormattedBalanceAttribute(): string
    {
        return number_format($this->current_balance, 2) . ' AED';
    }

    public function getFormattedRefundableAttribute(): string
    {
        return number_format($this->refundable_amount, 2) . ' AED';
    }
}
