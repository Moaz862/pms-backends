<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractInstallment extends Model
{
    use HasFactory;

    protected $fillable = [
        'contract_id',
        'serial_no',
        'fee_item',
        'due_date',
        'amount',
        'vat_amount',
        'period_from',
        'period_to',
        'status',
        'last_updated',
        'updated_by',
    ];

    protected $casts = [
        'due_date' => 'date',
        'period_from' => 'date',
        'period_to' => 'date',
        'last_updated' => 'date',
        'amount' => 'decimal:2',
        'vat_amount' => 'decimal:2',
    ];

    /**
     * Get the contract that owns the installment.
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }
}
