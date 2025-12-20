<?php

namespace App\Services;

use App\Models\Property;
use App\Models\Contact;
use App\Models\ChartOfAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OwnerAccountService
{
    /**
     * Get or create an owner payable account for a property's owner.
     * 
     * @param Property $property
     * @return ChartOfAccount|null
     */
    public function getOrCreateOwnerPayableAccount(Property $property): ?ChartOfAccount
    {
        // If property has no owner, cannot create account
        if (!$property->owner_id) {
            return null;
        }

        $owner = Contact::find($property->owner_id);
        if (!$owner) {
            return null;
        }

        // Check if owner payable account already exists for this property
        $existingAccount = $this->findExistingOwnerAccount($property, $owner);
        if ($existingAccount) {
            return $existingAccount;
        }

        // Create new owner payable account
        return $this->createOwnerPayableAccount($property, $owner);
    }

    /**
     * Find existing owner payable account for a property.
     * 
     * @param Property $property
     * @param Contact $owner
     * @return ChartOfAccount|null
     */
    private function findExistingOwnerAccount(Property $property, Contact $owner): ?ChartOfAccount
    {
        // Get the branch_id from property's city
        $branchId = $this->getBranchIdFromProperty($property);
        
        // Get the Owner Payables parent account (2030) for the correct branch
        $ownerPayablesParent = ChartOfAccount::where('account_code', '2030')
            ->when($branchId, function ($query) use ($branchId) {
                return $query->where('branch_id', $branchId);
            })
            ->first();
            
        if (!$ownerPayablesParent) {
            Log::warning('Owner Payables parent account (2030) not found for branch', [
                'branch_id' => $branchId,
                'property_id' => $property->id,
                'city' => $property->city
            ]);
            return null;
        }

        // Look for existing account with property name and owner name
        $accountName = $this->generateAccountName($property, $owner);
        
        return ChartOfAccount::where('parent_account_id', $ownerPayablesParent->id)
            ->where('account_name', $accountName)
            ->when($branchId, function ($query) use ($branchId) {
                return $query->where('branch_id', $branchId);
            })
            ->first();
    }

    /**
     * Create a new owner payable account.
     * 
     * @param Property $property
     * @param Contact $owner
     * @return ChartOfAccount|null
     */
    private function createOwnerPayableAccount(Property $property, Contact $owner): ?ChartOfAccount
    {
        // Get the branch_id from property's city (outside try block for catch block access)
        $branchId = $this->getBranchIdFromProperty($property);
        
        try {
            DB::beginTransaction();
            
            // Get the Owner Payables parent account (2030) for the correct branch
            $ownerPayablesParent = ChartOfAccount::where('account_code', '2030')
                ->when($branchId, function ($query) use ($branchId) {
                    return $query->where('branch_id', $branchId);
                })
                ->first();
                
            if (!$ownerPayablesParent) {
                Log::error('Owner Payables parent account (2030) not found for branch. Run seeders first.', [
                    'branch_id' => $branchId,
                    'property_id' => $property->id,
                    'city' => $property->city
                ]);
                return null;
            }

            // Generate account code (2031, 2032, etc.) for this branch
            $accountCode = $this->generateNextAccountCode($ownerPayablesParent, $branchId);

            // Generate account name
            $accountName = $this->generateAccountName($property, $owner);

            // Create the account
            $ownerAccount = ChartOfAccount::create([
                'account_code' => $accountCode,
                'account_name' => $accountName,
                'account_type' => 'liability',
                'parent_account_id' => $ownerPayablesParent->id,
                'branch_id' => $branchId,
                'level' => 2,
                'balance' => 0,
                'is_active' => true,
                'description' => "Owner payable account for {$property->name} - Owner: {$owner->name}",
            ]);

            DB::commit();

            Log::info('Created owner payable account', [
                'account_code' => $accountCode,
                'account_name' => $accountName,
                'property_id' => $property->id,
                'owner_id' => $owner->id,
                'branch_id' => $branchId,
                'city' => $property->city
            ]);

            return $ownerAccount;

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to create owner payable account: ' . $e->getMessage(), [
                'property_id' => $property->id,
                'owner_id' => $owner->id,
                'branch_id' => $branchId,
                'exception' => $e
            ]);
            return null;
        }
    }

    /**
     * Generate the next available account code under Owner Payables.
     * 
     * @param ChartOfAccount $parentAccount
     * @param int|null $branchId
     * @return string
     */
    private function generateNextAccountCode(ChartOfAccount $parentAccount, ?int $branchId = null): string
    {
        // Get all child accounts for this branch
        $query = ChartOfAccount::where('parent_account_id', $parentAccount->id);
        
        if ($branchId) {
            $query->where('branch_id', $branchId);
        }
        
        $lastAccount = $query->orderBy('account_code', 'desc')->first();

        if (!$lastAccount) {
            // First child account
            return '2031';
        }

        // Increment the last account code
        $lastCode = intval($lastAccount->account_code);
        return strval($lastCode + 1);
    }
    
    /**
     * Get branch_id from property's city.
     * 
     * @param Property $property
     * @return int|null
     */
    private function getBranchIdFromProperty(Property $property): ?int
    {
        if (!$property->city_id) {
            Log::warning('Property has no city_id', ['property_id' => $property->id]);
            return null;
        }
        
        $city = \App\Models\City::find($property->city_id);
        if (!$city) {
            Log::warning('City not found for property', [
                'property_id' => $property->id,
                'city_id' => $property->city_id
            ]);
            return null;
        }
        
        return $city->branch_id;
    }

    /**
     * Generate account name for owner payable account.
     * 
     * @param Property $property
     * @param Contact $owner
     * @return string
     */
    private function generateAccountName(Property $property, Contact $owner): string
    {
        $propertyName = $property->name ?: $property->building_name ?: 'Property';
        $ownerName = $owner->name;
        
        return "{$propertyName} - {$ownerName}";
    }

    /**
     * Update contracts for a property to use the owner payable account.
     * 
     * @param Property $property
     * @param ChartOfAccount $ownerAccount
     * @return int Number of contracts updated
     */
    public function updateContractsWithOwnerAccount(Property $property, ChartOfAccount $ownerAccount): int
    {
        return DB::table('contracts')
            ->where('property_id', $property->id)
            ->whereNull('owner_payable_account_id')
            ->update(['owner_payable_account_id' => $ownerAccount->id]);
    }
}

