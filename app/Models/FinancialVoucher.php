<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinancialVoucher extends Model
{
    use HasFactory;

    protected $fillable = [
        'voucher_number',
        'receipt_number',
        'voucher_type',
        'receipt_source_type',
        'voucher_date',
        'contract_id',
        'contract_unit_id',
        'is_contract_linked',
        'contract_fee_item_id',
        'tenant_id',
        'contact_id',
        'contact_type',
        'vendor_id',
        'cheque_id',
        'amount',
        'payment_method',
        'payment_reference',
        'fee_item',
        'tax_fee_item',
        'tax_amount',
        'receipt_from',
        'payment_category',
        'payment_to',
        'invoice_number',
        'property_name',
        'unit_number',
        'bank_account',
        'journal_entry_id',
        'notes',
        'status',
        'approval_status',
        'approved_by',
        'approved_at',
        'approval_remarks',
        'created_by',
        'branch_id',
    ];

    protected $casts = [
        'voucher_date' => 'date',
        'amount' => 'decimal:2',
        'is_contract_linked' => 'boolean'
    ];

    // Relationships
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class, 'contract_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function cheque(): BelongsTo
    {
        return $this->belongsTo(Cheque::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    // Scopes
    public function scopeReceipts($query)
    {
        return $query->where('voucher_type', 'RECEIPT');
    }

    public function scopePayments($query)
    {
        return $query->where('voucher_type', 'PAYMENT');
    }

    public function scopePosted($query)
    {
        return $query->where('status', 'POSTED');
    }

    public function scopeByDateRange($query, $startDate, $endDate)
    {
        return $query->whereBetween('voucher_date', [$startDate, $endDate]);
    }

    /**
     * Scope to filter vouchers by branch.
     */
    public function scopeForBranch($query, $branchId)
    {
        return $query->where('branch_id', $branchId);
    }

    /**
     * Scope to filter vouchers by multiple branches.
     */
    public function scopeForBranches($query, array $branchIds)
    {
        return $query->whereIn('branch_id', $branchIds);
    }

    /**
     * Get the branch that this voucher belongs to.
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    // Helper methods
    public function getFormattedAmountAttribute()
    {
        return number_format($this->amount, 2);
    }

    public function getVoucherTypeLabelAttribute()
    {
        return $this->voucher_type === 'RECEIPT' ? 'Receipt Voucher' : 'Payment Voucher';
    }

    public function post()
    {
        $this->update(['status' => 'POSTED']);
    }

    public function reverse()
    {
        $this->update(['status' => 'REVERSED']);
        
        if ($this->journalEntry) {
            $this->journalEntry->reverse();
        }
    }
}
