<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PettyCashFund extends Model
{
    use HasFactory;

    protected $fillable = [
        'fund_name',
        'custodian_id',
        'gl_account_id',
        'fund_code',
        'location',
        'current_balance',
        'initial_amount',
        'max_limit',
        'status',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'current_balance' => 'decimal:2',
        'initial_amount' => 'decimal:2',
        'max_limit' => 'decimal:2',
    ];

    /**
     * Get the custodian (employee) who manages this fund
     */
    public function custodian(): BelongsTo
    {
        return $this->belongsTo(User::class, 'custodian_id');
    }

    /**
     * Get the GL account linked to this fund
     */
    public function glAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'gl_account_id');
    }

    /**
     * Get the expenses for this fund
     */
    public function expenses(): HasMany
    {
        return $this->hasMany(PettyCashExpense::class, 'fund_id');
    }

    /**
     * Get the replenishments for this fund
     */
    public function replenishments(): HasMany
    {
        return $this->hasMany(PettyCashReplenishment::class, 'fund_id');
    }

    /**
     * Get the user who created this fund
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last updated this fund
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Update the fund balance
     */
    public function updateBalance(float $amount, string $type = 'expense'): void
    {
        if ($type === 'expense') {
            $this->current_balance -= $amount;
        } else {
            $this->current_balance += $amount;
        }
        $this->save();
    }

    /**
     * Check if fund has sufficient balance
     */
    public function hasSufficientBalance(float $amount): bool
    {
        return $this->current_balance >= $amount;
    }

    /**
     * Get formatted balance
     */
    public function getFormattedBalanceAttribute(): string
    {
        return number_format($this->current_balance, 2) . ' AED';
    }

    /**
     * Get balance status
     */
    public function getBalanceStatusAttribute(): string
    {
        if ($this->current_balance <= 0) {
            return 'EMPTY';
        } elseif ($this->current_balance < 100) {
            return 'LOW';
        } else {
            return 'GOOD';
        }
    }
}