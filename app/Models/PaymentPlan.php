<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PaymentPlan extends Model
{
    use HasFactory;

    protected $fillable = [
        'type',
        'contract_id',
        'contract_reference',
        'total_amount',
        'start_date',
        'end_date',
        'number_of_cheques',
        'notes'
    ];

    protected $casts = [
        'start_date' => 'date',
        'end_date' => 'date',
        'total_amount' => 'decimal:2'
    ];

    // Payment plan types
    const TYPE_CASH = 'cash';
    const TYPE_ONE_CHEQUE = 'one_cheque';
    const TYPE_THREE_CHEQUES = 'three_cheques';
    const TYPE_FOUR_CHEQUES = 'four_cheques';
    const TYPE_SIX_CHEQUES = 'six_cheques';
    const TYPE_TWELVE_CHEQUES = 'twelve_cheques';
    const TYPE_CUSTOM = 'custom';

    /**
     * Get the contract that owns the payment plan
     */
    public function contract()
    {
        return $this->belongsTo(Contract::class);
    }

    /**
     * Get all cheques for this payment plan
     */
    public function cheques()
    {
        return $this->hasMany(Cheque::class);
    }

    /**
     * Get pending cheques
     */
    public function pendingCheques()
    {
        return $this->cheques()->pending();
    }

    /**
     * Get cleared cheques
     */
    public function clearedCheques()
    {
        return $this->cheques()->cleared();
    }

    /**
     * Calculate total pending amount
     */
    public function getPendingAmountAttribute()
    {
        return $this->pendingCheques()->sum('amount');
    }

    /**
     * Calculate total cleared amount
     */
    public function getClearedAmountAttribute()
    {
        return $this->clearedCheques()->sum('amount');
    }
}