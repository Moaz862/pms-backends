<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeeItemAccountMapping extends Model
{
    use HasFactory;

    protected $fillable = [
        'fee_item',
        'account_code',
        'chart_of_account_id',
        'branch_id',
        'description',
        'is_active',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Common fee items that can be mapped
     */
    const FEE_ITEMS = [
        '1st Installment',
        '2nd Installment',
        '3rd Installment',
        '4th Installment',
        '5th Installment',
        '6th Installment',
        '7th Installment',
        '8th Installment',
        '9th Installment',
        '10th Installment',
        '11th Installment',
        '12th Installment',
        'Rent',
        'Administration Fees',
        'Commission Fees',
        'Security Deposit',
        'Parking Fees',
        'Maintenance Fees',
        'VAT',
        'Ejari Fees',
        'Tenancy Attestation Fees',
        'Termination Fees',
        'Cheque Return Fine',
        'Late Payment Penalty',
        'Other Revenue',
    ];

    /**
     * Get the chart of account for this mapping
     */
    public function chartOfAccount(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class);
    }

    /**
     * Get the branch for this mapping
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Get the user who created this mapping
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last updated this mapping
     */
    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Scope to get active mappings only
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope to filter by branch
     */
    public function scopeForBranch($query, $branchId)
    {
        return $query->where('branch_id', $branchId);
    }

    /**
     * Get the account code for a specific fee item and branch
     */
    public static function getAccountCode(string $feeItem, ?int $branchId = null): ?string
    {
        $query = static::active()->where('fee_item', $feeItem);
        
        if ($branchId) {
            $query->where('branch_id', $branchId);
        }
        
        $mapping = $query->first();
        
        return $mapping?->account_code;
    }
}
