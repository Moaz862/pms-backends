<?php

namespace App\Services;

use App\Models\AccountMapping;
use App\Models\ChartOfAccount;
use Illuminate\Support\Facades\Log;

class AccountMappingService
{
    /**
     * Get credit account ID for a fee item (income account)
     * For receipts: debit is payment method account, credit is income account from fee item
     * 
     * @param string $feeItem
     * @return int|null Credit account ID (income account)
     */
    public function getCreditAccountForFeeItem(string $feeItem): ?int
    {
        // First try database lookup
        $mapping = AccountMapping::where('mapping_type', 'FEE_ITEM')
            ->where('source_value', $feeItem)
            ->where('is_active', true)
            ->first();

        if ($mapping && $mapping->credit_account_id) {
            // Validate account exists and is active
            if ($this->validateAccountsExist([$mapping->credit_account_id])) {
                return $mapping->credit_account_id;
            }
        }

        // Fallback to config
        $configMapping = config('accounting.fee_item_accounts.' . $feeItem);
        if ($configMapping) {
            $creditAccount = ChartOfAccount::where('account_code', $configMapping['account_code'])
                ->where('is_active', true)
                ->first();

            if ($creditAccount) {
                return $creditAccount->id;
            }
        }

        Log::warning("No account mapping found for fee item: {$feeItem}");
        return null;
    }

    /**
     * Get account IDs for a fee item (legacy method for backward compatibility)
     * 
     * @param string $feeItem
     * @return array ['debit_account_id' => int|null, 'credit_account_id' => int|null]
     * @deprecated Use getCreditAccountForFeeItem() instead. Debit account depends on payment method.
     */
    public function getAccountForFeeItem(string $feeItem): array
    {
        $creditAccountId = $this->getCreditAccountForFeeItem($feeItem);
        
        return [
            'debit_account_id' => null, // Will be determined by payment method
            'credit_account_id' => $creditAccountId
        ];
    }

    /**
     * Get debit account ID for a payment category (expense account)
     * For payables: debit is expense account from category, credit is payment method account
     * 
     * @param string $category
     * @return int|null Debit account ID (expense account)
     */
    public function getDebitAccountForPaymentCategory(string $category): ?int
    {
        // First try database lookup
        $mapping = AccountMapping::where('mapping_type', 'PAYMENT_CATEGORY')
            ->where('source_value', $category)
            ->where('is_active', true)
            ->first();

        if ($mapping && $mapping->debit_account_id) {
            // Validate account exists and is active
            if ($this->validateAccountsExist([$mapping->debit_account_id])) {
                return $mapping->debit_account_id;
            }
        }

        // Fallback to config
        $configMapping = config('accounting.payment_category_accounts.' . $category);
        if ($configMapping) {
            $debitAccount = ChartOfAccount::where('account_code', $configMapping['account_code'])
                ->where('is_active', true)
                ->first();

            if ($debitAccount) {
                return $debitAccount->id;
            }
        }

        Log::warning("No account mapping found for payment category: {$category}");
        return null;
    }

    /**
     * Get account IDs for a payment category (legacy method for backward compatibility)
     * 
     * @param string $category
     * @return array ['debit_account_id' => int|null, 'credit_account_id' => int|null]
     * @deprecated Use getDebitAccountForPaymentCategory() instead. Credit account depends on payment method.
     */
    public function getAccountForPaymentCategory(string $category): array
    {
        $debitAccountId = $this->getDebitAccountForPaymentCategory($category);
        
        return [
            'debit_account_id' => $debitAccountId,
            'credit_account_id' => null // Will be determined by payment method
        ];
    }

    /**
     * Validate that accounts exist and are active
     * 
     * @param array $accountIds
     * @return bool
     */
    public function validateAccountsExist(array $accountIds): bool
    {
        $count = ChartOfAccount::whereIn('id', $accountIds)
            ->where('is_active', true)
            ->count();

        return $count === count($accountIds);
    }

    /**
     * Seed default mappings from config
     */
    public function seedDefaultMappings(): void
    {
        // Seed fee item mappings
        // For receipts: debit is payment method account (determined at runtime), credit is income account from fee item
        $feeItemAccounts = config('accounting.fee_item_accounts', []);
        foreach ($feeItemAccounts as $feeItem => $accountConfig) {
            $creditAccount = ChartOfAccount::where('account_code', $accountConfig['account_code'])
                ->first();

            if ($creditAccount) {
                AccountMapping::updateOrCreate(
                    [
                        'mapping_type' => 'FEE_ITEM',
                        'source_value' => $feeItem
                    ],
                    [
                        'debit_account_id' => null, // Will be determined by payment method at runtime
                        'credit_account_id' => $creditAccount->id,
                        'is_active' => true
                    ]
                );
            }
        }

        // Seed payment category mappings
        // For payables: debit is expense account from category, credit is payment method account (determined at runtime)
        $paymentCategoryAccounts = config('accounting.payment_category_accounts', []);
        foreach ($paymentCategoryAccounts as $category => $accountConfig) {
            $debitAccount = ChartOfAccount::where('account_code', $accountConfig['account_code'])
                ->first();

            if ($debitAccount) {
                AccountMapping::updateOrCreate(
                    [
                        'mapping_type' => 'PAYMENT_CATEGORY',
                        'source_value' => $category
                    ],
                    [
                        'debit_account_id' => $debitAccount->id,
                        'credit_account_id' => null, // Will be determined by payment method at runtime
                        'is_active' => true
                    ]
                );
            }
        }
    }
}

