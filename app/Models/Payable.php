<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Branch;

class Payable extends Model
{
    use HasFactory;

    protected $fillable = [
        'voucher_number',
        'receipt_number',
        'contractor_id',
        'vendor_payable_account_id',
        'payment_date',
        'amount',
        'payment_type',
        'cheque_number',
        'payment_for',
        'property_id',
        'unit_id',
        'bank_account',
        'remarks',
        'handed_over_to',
        'status',
        'debit_account_id',
        'credit_account_id',
        'debit_amount',
        'credit_amount',
        'journal_entry_id',
        'pay_to',
        'cheque_id',
        'created_by',
        'updated_by',
        'branch_id',
        // Approval workflow fields
        'approval_status',
        'approved_by',
        'approved_at',
        'approval_remarks',
        // Invoice/Contract linking
        'invoice_id',
        'invoice_number',
        'contract_id',
        'is_multi_unit',
        'tax_fee_item',
        'tax_amount',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'amount' => 'decimal:2',
        'debit_amount' => 'decimal:2',
        'credit_amount' => 'decimal:2',
        'approved_at' => 'datetime',
        'is_multi_unit' => 'boolean',
    ];

    /**
     * Get the contractor (contact) that this payable belongs to
     */
    public function contractor(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contractor_id');
    }

    /**
     * Get the property that this payable is for
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * Get the unit that this payable is for
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * Get the cheque associated with this payable
     */
    public function cheque(): BelongsTo
    {
        return $this->belongsTo(Cheque::class);
    }

    /**
     * Get the user who created this payable
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Get the user who last updated this payable
     */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /**
     * Get the user who approved this payable
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Get the linked contract
     */
    public function linkedContract(): BelongsTo
    {
        return $this->belongsTo(Contract::class, 'contract_id');
    }

    /**
     * Get the line items for multi-unit payments
     */
    public function items(): HasMany
    {
        return $this->hasMany(PayableItem::class)->orderBy('sequence');
    }

    /**
     * Submit for approval
     */
    public function submitForApproval(): bool
    {
        if ($this->approval_status !== 'DRAFT') {
            return false;
        }
        $this->approval_status = 'PENDING_APPROVAL';
        return $this->save();
    }

    /**
     * Approve the payment
     * Can be approved from DRAFT or PENDING_APPROVAL status
     */
    public function approve(int $userId, ?string $remarks = null): bool
    {
        if (!in_array($this->approval_status, ['DRAFT', 'PENDING_APPROVAL'])) {
            return false;
        }
        $this->approval_status = 'APPROVED';
        $this->approved_by = $userId;
        $this->approved_at = now();
        $this->approval_remarks = $remarks;
        return $this->save();
    }

    /**
     * Reject the payment
     */
    public function reject(int $userId, ?string $remarks = null): bool
    {
        if ($this->approval_status !== 'PENDING_APPROVAL') {
            return false;
        }
        $this->approval_status = 'REJECTED';
        $this->approved_by = $userId;
        $this->approved_at = now();
        $this->approval_remarks = $remarks;
        return $this->save();
    }

    /**
     * Check if payment can be edited
     */
    public function canEdit(): bool
    {
        return in_array($this->approval_status, ['DRAFT', 'REJECTED']);
    }

    /**
     * Check if payment is approved
     */
    public function isApproved(): bool
    {
        return $this->approval_status === 'APPROVED';
    }

    /**
     * Calculate total from line items
     */
    public function calculateItemsTotal(): float
    {
        return $this->items()->sum('amount');
    }

    /**
     * Sync amount with items total (for multi-unit payments)
     */
    public function syncAmountWithItems(): void
    {
        if ($this->is_multi_unit && $this->items()->count() > 0) {
            $this->amount = $this->calculateItemsTotal();
            $this->save();
        }
    }

    /**
     * Generate the next receipt number
     * Checks both Payables and FinancialVoucher tables to ensure sequential numbering
     */
    public static function generateReceiptNumber(): string
    {
        // Get last receipt number from Payables table
        $lastPayable = self::whereNotNull('receipt_number')
            ->where('receipt_number', '!=', '')
            ->orderByRaw('CAST(receipt_number AS UNSIGNED) DESC')
            ->first();
        
        // Get last receipt number from FinancialVoucher table (for payment vouchers)
        $lastVoucher = \App\Models\FinancialVoucher::whereNotNull('receipt_number')
            ->where('receipt_number', '!=', '')
            ->where('voucher_type', 'PAYMENT')
            ->orderByRaw('CAST(receipt_number AS UNSIGNED) DESC')
            ->first();
        
        // Find the highest receipt number from both tables
        $lastPayableNumber = $lastPayable && is_numeric($lastPayable->receipt_number) 
            ? (int) $lastPayable->receipt_number 
            : 0;
        
        $lastVoucherNumber = $lastVoucher && is_numeric($lastVoucher->receipt_number) 
            ? (int) $lastVoucher->receipt_number 
            : 0;
        
        // Get the maximum and increment
        $maxNumber = max($lastPayableNumber, $lastVoucherNumber);
        $nextNumber = $maxNumber + 1;
        
        return str_pad($nextNumber, 5, '0', STR_PAD_LEFT);
    }

    /**
     * Generate the next voucher number
     */
    public static function generateVoucherNumber(): string
    {
        $year = date('Y');
        $lastVoucher = self::where('voucher_number', 'like', "PV-{$year}-%")
            ->orderBy('voucher_number', 'desc')
            ->first();
        
        if ($lastVoucher) {
            $lastNumber = (int) substr($lastVoucher->voucher_number, -3);
            $nextNumber = $lastNumber + 1;
        } else {
            $nextNumber = 1;
        }
        
        return "PV-{$year}-" . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Account mapping for automatic debit/credit assignment
     * @deprecated This method is kept for backward compatibility only.
     * Use config('accounting.payment_category_accounts') instead.
     * The assignAccounts() method now uses config directly.
     */
    public static function getAccountMapping(): array
    {
        // Return mapping based on config to ensure COA alignment
        $paymentCategoryAccounts = config('accounting.payment_category_accounts', []);
        $defaultAccounts = config('accounting.default_accounts', []);
        
        $mapping = [];
        $categoryToEnum = [
            'General' => 'GENERAL',
            'Building Expenses' => 'BUILDING_EXPENSES',
            'Office Expenses' => 'OFFICE_EXPENSES',
            'Advance Payment' => 'ADVANCE_PAYMENT',
            'Bank Deposit' => 'BANK_DEPOSIT',
            'Owner Payments' => 'OWNER_PAYMENTS',
            'Petty Cash Feeding' => 'PETTY_CASH_FEEDING',
            'Refund to Customer' => 'REFUND_TO_CUSTOMER',
            'Debt Note Adjustment' => 'DEBT_NOTE_ADJUSTMENT',
            'Adjustment' => 'ADJUSTMENT',
            'Supplier Payments' => 'SUPPLIER_PAYMENTS',
            'Cash Feeding' => 'CASH_FEEDING',
            'Cash Transfer' => 'CASH_TRANSFER',
        ];
        
        foreach ($paymentCategoryAccounts as $category => $accountConfig) {
            $enum = $categoryToEnum[$category] ?? null;
            if ($enum) {
                $mapping[$enum] = [
                    'debit' => $accountConfig['account_name'],
                    'credit' => 'Bank Account' // Will be determined by payment type at runtime
                ];
            }
        }
        
        return $mapping;
    }

    /**
     * Automatically assign debit/credit accounts based on payment_for
     * Uses config/accounting.php instead of hardcoded names to ensure COA alignment
     */
    public function assignAccounts(): void
    {
        // Use config instead of hardcoded mapping
        $paymentCategoryAccounts = config('accounting.payment_category_accounts', []);
        
        // Map payment_for enum to config category name
        $categoryMapping = [
            'GENERAL' => 'General',
            'BUILDING_EXPENSES' => 'Building Expenses',
            'OFFICE_EXPENSES' => 'Office Expenses',
            'ADVANCE_PAYMENT' => 'Advance Payment',
            'BANK_DEPOSIT' => 'Bank Deposit',
            'OWNER_PAYMENTS' => 'Owner Payments',
            'PETTY_CASH_FEEDING' => 'Petty Cash Feeding',
            'REFUND_TO_CUSTOMER' => 'Refund to Customer',
            'DEBT_NOTE_ADJUSTMENT' => 'Debt Note Adjustment',
            'ADJUSTMENT' => 'Adjustment',
            'SUPPLIER_PAYMENTS' => 'Supplier Payments',
            'CASH_FEEDING' => 'Cash Feeding',
            'CASH_TRANSFER' => 'Cash Transfer',
        ];
        
        $category = $categoryMapping[$this->payment_for] ?? null;
        
        if ($category && isset($paymentCategoryAccounts[$category])) {
            // Get debit account from config (expense account)
            $debitAccountConfig = $paymentCategoryAccounts[$category];
            $debitAccount = \App\Models\ChartOfAccount::where('account_code', $debitAccountConfig['account_code'])->first();
            
            if ($debitAccount) {
                $this->debit_account_id = $debitAccount->id;
            }
            
            // Get credit account based on payment type (CASH or CHEQUE)
            $defaultAccounts = config('accounting.default_accounts');
            $creditAccountCode = ($this->payment_type === 'CASH') 
                ? $defaultAccounts['cash_account'] 
                : $defaultAccounts['bank_account'];
            
            $creditAccount = \App\Models\ChartOfAccount::where('account_code', $creditAccountCode)->first();
            
            if ($creditAccount) {
                $this->credit_account_id = $creditAccount->id;
            }
            
            // Set amounts
            $this->debit_amount = $this->amount;
            $this->credit_amount = $this->amount;
        }
    }

    /**
     * Boot method to automatically assign accounts when creating/updating
     */
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($payable) {
            // Auto-link vendor payable account if contractor is vendor type
            if ($payable->contractor_id && !$payable->vendor_payable_account_id) {
                $contractor = Contact::find($payable->contractor_id);
                if ($contractor) {
                    $vendorAccount = app(\App\Services\VendorAccountService::class)
                        ->getOrCreateVendorPayableAccount($contractor);
                    if ($vendorAccount) {
                        $payable->vendor_payable_account_id = $vendorAccount->id;
                    }
                }
            }
            $payable->assignAccounts();
        });

        static::updating(function ($payable) {
            // Auto-link vendor payable account if contractor changed and is vendor type
            if ($payable->isDirty('contractor_id') && $payable->contractor_id) {
                $contractor = Contact::find($payable->contractor_id);
                if ($contractor) {
                    $vendorAccount = app(\App\Services\VendorAccountService::class)
                        ->getOrCreateVendorPayableAccount($contractor);
                    if ($vendorAccount) {
                        $payable->vendor_payable_account_id = $vendorAccount->id;
                    }
                }
            }
            $payable->assignAccounts();
        });
    }

    /**
     * Get formatted debit account
     */
    public function getFormattedDebitAccountAttribute(): string
    {
        return $this->debitAccount?->account_name ?? 'Not Assigned';
    }

    /**
     * Get formatted credit account
     */
    public function getFormattedCreditAccountAttribute(): string
    {
        return $this->creditAccount?->account_name ?? 'Not Assigned';
    }
    
    /**
     * Get the debit account relationship
     */
    public function debitAccount(): BelongsTo
    {
        return $this->belongsTo(\App\Models\ChartOfAccount::class, 'debit_account_id');
    }
    
    /**
     * Get the credit account relationship
     */
    public function creditAccount(): BelongsTo
    {
        return $this->belongsTo(\App\Models\ChartOfAccount::class, 'credit_account_id');
    }

    /**
     * Get the vendor payable account relationship
     */
    public function vendorPayableAccount(): BelongsTo
    {
        return $this->belongsTo(\App\Models\ChartOfAccount::class, 'vendor_payable_account_id');
    }

    /**
     * Check if accounts are properly assigned
     */
    public function hasValidAccounts(): bool
    {
        return !empty($this->debit_account_id) && !empty($this->credit_account_id) && 
               $this->debit_amount > 0 && $this->credit_amount > 0;
    }

    /**
     * Get the branch that this payable belongs to.
     */
    public function branch(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * Scope to filter payables by branch.
     */
    public function scopeForBranch($query, $branchId)
    {
        return $query->where('branch_id', $branchId);
    }

    /**
     * Scope to filter payables by multiple branches.
     */
    public function scopeForBranches($query, array $branchIds)
    {
        return $query->whereIn('branch_id', $branchIds);
    }

    /**
     * Get the journal entry associated with this payable
     */
    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

}