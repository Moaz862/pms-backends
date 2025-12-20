<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use HasFactory;

    protected $fillable = [
        'contract_id',
        'contract_reference',
        'receipt_number',
        'fee_item',
        'tenant_id',
        'tenant_name',
        'property_id',
        'property_name',
        'unit_id',
        'unit_number',
        'due_date',
        'payment_date',
        'amount',
        'paid_amount',
        'balance_amount',
        'payment_method',
        'status',
        'notes',
    ];

    protected $casts = [
        'due_date' => 'date',
        'payment_date' => 'date',
        'amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'balance_amount' => 'decimal:2',
    ];

    /**
     * Get the contract that owns the payment
     */
    public function contract()
    {
        return $this->belongsTo(Contract::class);
    }

    /**
     * Get the tenant that owns the payment
     */
    public function tenant()
    {
        return $this->belongsTo(Contact::class, 'tenant_id');
    }

    /**
     * Get the property associated with the payment
     */
    public function property()
    {
        return $this->belongsTo(Property::class);
    }
}
