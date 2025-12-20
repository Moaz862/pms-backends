<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FeeItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'account_code',
        'account_name',
        'account_role_id',
        'belongs_to',
        'default_account_role',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'belongs_to' => 'string',
    ];

    /**
     * Get the account role associated with this fee item.
     * Used for dynamic account mapping via Role Mappings.
     */
    public function accountRole(): BelongsTo
    {
        return $this->belongsTo(AccountRole::class);
    }

    /**
     * Get the mapped Chart of Account for a specific branch.
     * Falls back to hardcoded account_code if no role mapping exists.
     */
    public function getMappedAccount(?int $branchId = null): ?ChartOfAccount
    {
        // Try dynamic mapping via Account Role first
        if ($this->account_role_id && $this->accountRole) {
            $account = $this->accountRole->getMappedAccount($branchId);
            if ($account) {
                return $account;
            }
        }

        // Fallback to hardcoded account_code
        if ($this->account_code) {
            return ChartOfAccount::where('account_code', $this->account_code)
                ->where(function($q) use ($branchId) {
                    if ($branchId) {
                        $q->where('branch_id', $branchId)->orWhereNull('branch_id');
                    }
                })
                ->orderByRaw('branch_id IS NULL')
                ->first();
        }

        return null;
    }

    /**
     * Scope for active fee items
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
