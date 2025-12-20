<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\ChartOfAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class VendorAccountService
{
    /**
     * Get or create a vendor payable account for a contact.
     * 
     * @param Contact $contact
     * @return ChartOfAccount|null
     */
    public function getOrCreateVendorPayableAccount(Contact $contact): ?ChartOfAccount
    {
        // Check if contact type is vendor-related
        if (!$contact->contact_type_id) {
            return null;
        }

        $contactType = $contact->contactType;
        if (!$contactType || !$contactType->is_vendor_type) {
            return null;
        }

        // Check if vendor payable account already exists for this contact
        $existingAccount = $this->findExistingVendorAccount($contact);
        if ($existingAccount) {
            return $existingAccount;
        }

        // Create new vendor payable account
        return $this->createVendorPayableAccount($contact);
    }

    /**
     * Find existing vendor payable account for a contact.
     * 
     * @param Contact $contact
     * @return ChartOfAccount|null
     */
    private function findExistingVendorAccount(Contact $contact): ?ChartOfAccount
    {
        // Get the Accounts Payable parent account (2010)
        $accountsPayableParent = ChartOfAccount::where('account_code', '2010')->first();
        if (!$accountsPayableParent) {
            Log::warning('Accounts Payable parent account (2010) not found');
            return null;
        }

        // Look for existing account with contact name
        $accountName = $this->generateAccountName($contact);
        
        return ChartOfAccount::where('parent_account_id', $accountsPayableParent->id)
            ->where('account_name', $accountName)
            ->first();
    }

    /**
     * Create a new vendor payable account.
     * 
     * @param Contact $contact
     * @return ChartOfAccount|null
     */
    private function createVendorPayableAccount(Contact $contact): ?ChartOfAccount
    {
        try {
            DB::beginTransaction();

            // Get the Accounts Payable parent account (2010)
            $accountsPayableParent = ChartOfAccount::where('account_code', '2010')->first();
            if (!$accountsPayableParent) {
                Log::error('Accounts Payable parent account (2010) not found. Run seeders first.');
                return null;
            }

            // Generate account code (2011, 2012, etc.)
            $accountCode = $this->generateNextAccountCode($accountsPayableParent);

            // Generate account name
            $accountName = $this->generateAccountName($contact);

            // Get branch_id from the parent account or use null for global
            $branchId = $accountsPayableParent->branch_id;

            // Create the account
            $vendorAccount = ChartOfAccount::create([
                'account_code' => $accountCode,
                'account_name' => $accountName,
                'account_type' => 'liability',
                'parent_account_id' => $accountsPayableParent->id,
                'level' => 2,
                'balance' => 0,
                'is_active' => true,
                'branch_id' => $branchId,
                'description' => "Vendor payable account for {$contact->name}",
            ]);

            // Update contact with vendor account reference (if contact table has this column)
            // For now, we'll link it via payables table

            DB::commit();

            Log::info('Created vendor payable account', [
                'account_code' => $accountCode,
                'account_name' => $accountName,
                'contact_id' => $contact->id,
                'contact_name' => $contact->name,
            ]);

            return $vendorAccount;

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to create vendor payable account: ' . $e->getMessage(), [
                'contact_id' => $contact->id,
                'contact_name' => $contact->name,
                'exception' => $e
            ]);
            return null;
        }
    }

    /**
     * Generate the next available account code under Accounts Payable.
     * 
     * @param ChartOfAccount $parentAccount
     * @return string
     */
    private function generateNextAccountCode(ChartOfAccount $parentAccount): string
    {
        // Get all child accounts under the same parent
        $lastAccount = ChartOfAccount::where('parent_account_id', $parentAccount->id)
            ->where('account_code', '>=', '2011')
            ->where('account_code', '<', '2030') // Don't overlap with owner payables
            ->orderBy('account_code', 'desc')
            ->first();

        if (!$lastAccount) {
            // First child account
            return '2011';
        }

        // Increment the last account code
        $lastCode = intval($lastAccount->account_code);
        $nextCode = $lastCode + 1;
        
        // Ensure we don't go beyond 2029 (before owner payables at 2030)
        if ($nextCode >= 2030) {
            Log::warning('Account code would exceed 2029, finding next available slot');
            // Find next available slot between 2011 and 2029
            for ($code = 2011; $code < 2030; $code++) {
                $exists = ChartOfAccount::where('account_code', (string)$code)->exists();
                if (!$exists) {
                    return (string)$code;
                }
            }
            throw new \Exception('No available account codes between 2011 and 2029');
        }
        
        return strval($nextCode);
    }

    /**
     * Generate account name for vendor payable account.
     * 
     * @param Contact $contact
     * @return string
     */
    private function generateAccountName(Contact $contact): string
    {
        $contactName = $contact->name;
        return "{$contactName} - Payable Account";
    }

    /**
     * Update payables for a contact to use the vendor payable account.
     * 
     * @param Contact $contact
     * @param ChartOfAccount $vendorAccount
     * @return int Number of payables updated
     */
    public function updatePayablesWithVendorAccount(Contact $contact, ChartOfAccount $vendorAccount): int
    {
        return DB::table('payables')
            ->where('contractor_id', $contact->id)
            ->whereNull('vendor_payable_account_id')
            ->update(['vendor_payable_account_id' => $vendorAccount->id]);
    }
}

