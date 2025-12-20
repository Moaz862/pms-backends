<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ChequeVoucher extends Model
{
    use HasFactory;

    protected $fillable = [
        'cheque_id',
        'voucher_number',
        'amount',
        'debit_account',
        'credit_account',
        'description',
        'posting_date',
        'is_reversed'
    ];

    protected $casts = [
        'posting_date' => 'date',
        'amount' => 'decimal:2',
        'is_reversed' => 'boolean'
    ];

    /**
     * Get the cheque that owns the voucher
     */
    public function cheque()
    {
        return $this->belongsTo(Cheque::class);
    }
}