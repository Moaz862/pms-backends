<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use App\Models\Payable;
use App\Models\ChartOfAccount;
use App\Services\AccountMappingService;

return new class extends Migration
{
    /**
     * Run the migrations.
     * 
     * This migration converts existing payables with string account names to use account IDs.
     * It should be run AFTER the replace_payables_account_strings_with_foreign_keys migration
     * has added the new columns but BEFORE it drops the old string columns.
     */
    public function up(): void
    {
        // Check if old columns still exist
        if (!Schema::hasColumn('payables', 'debit_account') || !Schema::hasColumn('payables', 'credit_account')) {
            // Old columns already dropped, nothing to migrate
            return;
        }

        // Check if new columns exist
        if (!Schema::hasColumn('payables', 'debit_account_id') || !Schema::hasColumn('payables', 'credit_account_id')) {
            // New columns don't exist yet, skip migration
            return;
        }

        $accountMappingService = app(AccountMappingService::class);
        
        // Get all payables that have string accounts but no IDs
        $payables = DB::table('payables')
            ->whereNotNull('debit_account')
            ->whereNotNull('credit_account')
            ->whereNull('debit_account_id')
            ->whereNull('credit_account_id')
            ->get();

        foreach ($payables as $payable) {
            try {
                // Map payment_for enum to payment category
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
                    'CASH_TRANSFER' => 'Cash Transfer'
                ];
                
                $category = $categoryMapping[$payable->payment_for] ?? 'General';
                
                // Get debit account ID from AccountMappingService
                $debitAccountId = $accountMappingService->getDebitAccountForPaymentCategory($category);
                
                // Get credit account based on payment_type
                $defaultAccounts = config('accounting.default_accounts');
                $creditAccountCode = null;
                
                switch ($payable->payment_type) {
                    case 'CASH':
                        $creditAccountCode = $defaultAccounts['cash_account'];
                        break;
                    case 'CHEQUE':
                        $creditAccountCode = $defaultAccounts['bank_account'];
                        break;
                    default:
                        $creditAccountCode = $defaultAccounts['bank_account'];
                }
                
                $creditAccount = ChartOfAccount::where('account_code', $creditAccountCode)
                    ->where('is_active', true)
                    ->first();
                
                // Update payable with account IDs
                if ($debitAccountId && $creditAccount) {
                    DB::table('payables')
                        ->where('id', $payable->id)
                        ->update([
                            'debit_account_id' => $debitAccountId,
                            'credit_account_id' => $creditAccount->id,
                            'updated_at' => now()
                        ]);
                } else {
                    // Log warning if accounts couldn't be found
                    \Log::warning("Could not migrate payable account strings to IDs", [
                        'payable_id' => $payable->id,
                        'payment_for' => $payable->payment_for,
                        'debit_account_found' => $debitAccountId !== null,
                        'credit_account_found' => $creditAccount !== null
                    ]);
                }
            } catch (\Exception $e) {
                \Log::error("Error migrating payable account strings to IDs", [
                    'payable_id' => $payable->id,
                    'error' => $e->getMessage()
                ]);
                // Continue with next payable
            }
        }
    }

    /**
     * Reverse the migrations.
     * 
     * This will convert account IDs back to string names (if needed for rollback).
     * Note: This is a best-effort conversion and may not be 100% accurate.
     */
    public function down(): void
    {
        // Get all payables with account IDs
        $payables = DB::table('payables')
            ->whereNotNull('debit_account_id')
            ->whereNotNull('credit_account_id')
            ->whereNull('debit_account')
            ->whereNull('credit_account')
            ->get();

        foreach ($payables as $payable) {
            try {
                $debitAccount = ChartOfAccount::find($payable->debit_account_id);
                $creditAccount = ChartOfAccount::find($payable->credit_account_id);
                
                if ($debitAccount && $creditAccount) {
                    DB::table('payables')
                        ->where('id', $payable->id)
                        ->update([
                            'debit_account' => $debitAccount->account_name,
                            'credit_account' => $creditAccount->account_name,
                            'updated_at' => now()
                        ]);
                }
            } catch (\Exception $e) {
                \Log::error("Error reverting payable account IDs to strings", [
                    'payable_id' => $payable->id,
                    'error' => $e->getMessage()
                ]);
            }
        }
    }
};
