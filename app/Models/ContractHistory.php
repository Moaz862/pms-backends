<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContractHistory extends Model
{
    use HasFactory;

    protected $table = 'contract_history';

    protected $fillable = [
        'contract_id',
        'type',
        'reference_number',
        'cheque_number',
        'amount',
        'transaction_date',
        'note',
        'user_name',
        'url',
    ];

    protected $casts = [
        'transaction_date' => 'date',
        'amount' => 'decimal:2',
    ];

    /**
     * Get the contract that owns the history entry.
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }
}
