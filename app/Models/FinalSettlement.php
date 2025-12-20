<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class FinalSettlement extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'settlement_number',
        'contract_id',
        'contract_reference',
        'tenant_contact_id',
        'tenant_name',
        'property_id',
        'property_name',
        'unit_id',
        'unit_number',
        'lease_start_date',
        'lease_end_date',
        'actual_move_out_date',
        'settlement_type',
        'monthly_rent',
        'total_contract_rent',
        'rent_paid',
        'rent_due',
        'days_occupied',
        'prorated_rent',
        'early_termination_penalty',
        'early_termination_months',
        'days_early',
        'days_overstay',
        'overstay_daily_rate',
        'overstay_charges',
        'security_deposit_held',
        'damage_deductions',
        'cleaning_charges',
        'inspection_deductions',
        'other_deductions',
        'deduction_notes',
        'utility_charges',
        'maintenance_charges',
        'bounced_cheque_penalties',
        'late_payment_penalties',
        'other_charges',
        'other_charges_notes',
        'prepaid_rent',
        'total_charges',
        'total_deductions',
        'total_credits',
        'net_amount',
        'security_deposit_refund',
        'status',
        'payment_status',
        'calculation_notes',
        'internal_notes',
        'created_by',
        'approved_by',
        'approved_at',
        'sent_by',
        'sent_at',
        'acknowledged_at',
        'settled_at',
    ];

    protected $casts = [
        'lease_start_date' => 'date',
        'lease_end_date' => 'date',
        'actual_move_out_date' => 'date',
        'approved_at' => 'datetime',
        'sent_at' => 'datetime',
        'acknowledged_at' => 'datetime',
        'settled_at' => 'datetime',
        'monthly_rent' => 'decimal:2',
        'total_contract_rent' => 'decimal:2',
        'rent_paid' => 'decimal:2',
        'rent_due' => 'decimal:2',
        'prorated_rent' => 'decimal:2',
        'early_termination_penalty' => 'decimal:2',
        'overstay_daily_rate' => 'decimal:2',
        'overstay_charges' => 'decimal:2',
        'security_deposit_held' => 'decimal:2',
        'damage_deductions' => 'decimal:2',
        'cleaning_charges' => 'decimal:2',
        'inspection_deductions' => 'decimal:2',
        'other_deductions' => 'decimal:2',
        'utility_charges' => 'decimal:2',
        'maintenance_charges' => 'decimal:2',
        'bounced_cheque_penalties' => 'decimal:2',
        'late_payment_penalties' => 'decimal:2',
        'other_charges' => 'decimal:2',
        'prepaid_rent' => 'decimal:2',
        'total_charges' => 'decimal:2',
        'total_deductions' => 'decimal:2',
        'total_credits' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'security_deposit_refund' => 'decimal:2',
    ];

    // Relationships
    public function contract()
    {
        return $this->belongsTo(Contract::class);
    }

    public function tenant()
    {
        return $this->belongsTo(Contact::class, 'tenant_contact_id');
    }

    public function property()
    {
        return $this->belongsTo(Property::class);
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    /**
     * Generate unique settlement number
     */
    public static function generateSettlementNumber(): string
    {
        $year = date('Y');
        $prefix = "FS-{$year}-";
        
        $lastSettlement = self::where('settlement_number', 'LIKE', "{$prefix}%")
            ->orderBy('settlement_number', 'desc')
            ->first();
        
        if ($lastSettlement) {
            $lastNumber = (int) substr($lastSettlement->settlement_number, -3);
            $newNumber = $lastNumber + 1;
        } else {
            $newNumber = 1;
        }
        
        return $prefix . str_pad($newNumber, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Boot method to auto-generate settlement number
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($settlement) {
            if (empty($settlement->settlement_number)) {
                $settlement->settlement_number = self::generateSettlementNumber();
            }
        });
    }

    /**
     * Scope for filtering by status
     */
    public function scopeStatus($query, $status)
    {
        return $query->where('status', $status);
    }

    /**
     * Scope for filtering by settlement type
     */
    public function scopeType($query, $type)
    {
        return $query->where('settlement_type', $type);
    }

    /**
     * Scope for filtering by payment status
     */
    public function scopePaymentStatus($query, $paymentStatus)
    {
        return $query->where('payment_status', $paymentStatus);
    }

    /**
     * Check if settlement is approved
     */
    public function isApproved(): bool
    {
        return in_array($this->status, ['APPROVED', 'SENT', 'ACKNOWLEDGED', 'PAID']);
    }

    /**
     * Check if settlement is finalized
     */
    public function isFinalized(): bool
    {
        return $this->status !== 'DRAFT';
    }

    /**
     * Check if tenant owes money
     */
    public function tenantOwesMoney(): bool
    {
        return $this->net_amount > 0;
    }

    /**
     * Check if refund is due to tenant
     */
    public function refundDue(): bool
    {
        return $this->net_amount < 0;
    }

    /**
     * Get absolute net amount
     */
    public function getAbsoluteNetAmount(): float
    {
        return abs($this->net_amount);
    }
}

