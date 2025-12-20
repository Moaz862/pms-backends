<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayableItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'payable_id',
        'account_id',
        'account_code',
        'account_name',
        'amount',
        'property_id',
        'unit_id',
        'invoice_number',
        'contract_id',
        'receipt_number',
        'fee_item',
        'description',
        'sequence',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'sequence' => 'integer',
    ];

    /**
     * Get the parent payable
     */
    public function payable(): BelongsTo
    {
        return $this->belongsTo(Payable::class);
    }

    /**
     * Get the account for this line item
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'account_id');
    }

    /**
     * Get the property for this line item
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * Get the unit for this line item
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * Get the contract for this line item
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /**
     * Get formatted property/unit display
     */
    public function getPropertyCenterAttribute(): string
    {
        $parts = [];
        if ($this->property) {
            $parts[] = $this->property->name;
        }
        if ($this->unit) {
            $parts[] = $this->unit->unit_number;
        }
        return implode(' / ', $parts) ?: 'N/A';
    }
}
