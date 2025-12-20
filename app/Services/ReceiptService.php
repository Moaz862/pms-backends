<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\Contract;
use App\Models\FinancialVoucher;
use App\Models\Property;
use App\Models\Unit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ReceiptService
{
    protected $contractService;
    protected $accountingService;
    
    public function __construct(ContractService $contractService, AccountingService $accountingService)
    {
        $this->contractService = $contractService;
        $this->accountingService = $accountingService;
    }
    
    /**
     * Create a receipt voucher with flexible source types
     * 
     * @param array $data Receipt data
     * @return FinancialVoucher
     */
    public function createReceipt(array $data): FinancialVoucher
    {
        DB::beginTransaction();
        
        try {
            // Validate receipt source type
            $this->validateReceiptSource($data);
            
            // Get contact if provided
            $contact = null;
            if (isset($data['contact_id'])) {
                $contact = Contact::findOrFail($data['contact_id']);
            }
            
            // Get contract if provided
            $contract = null;
            if (isset($data['contract_id']) && $data['contract_id']) {
                try {
                    $contract = Contract::findOrFail($data['contract_id']);
                } catch (\Exception $e) {
                    Log::warning("Contract not found for receipt", [
                        'contract_id' => $data['contract_id'],
                        'error' => $e->getMessage()
                    ]);
                    // If link_to_contract is true but contract not found, throw error
                    if (isset($data['link_to_contract']) && $data['link_to_contract']) {
                        throw new \Exception("Contract not found. Cannot link receipt to contract.");
                    }
                }
            }
            
            // Determine branch_id
            $branchId = $this->determineBranchId($data, $contract, $contact);
            
            // Generate voucher number
            $voucherNumber = $this->accountingService->generateVoucherNumber();
            
            // Prepare voucher data
            // Note: contact_id column is integer, but contacts use UUID strings
            // So we set contact_id to null and use tenant_id/vendor_id instead
            $isUuid = $contact && !is_numeric($contact->id);
            $voucherData = [
                'voucher_number' => $voucherNumber,
                'voucher_type' => 'RECEIPT',
                'receipt_source_type' => $data['receipt_source_type'] ?? 'OTHER',
                'voucher_date' => $data['voucher_date'] ?? now()->toDateString(),
                'contract_id' => $contract?->id,
                'is_contract_linked' => isset($data['link_to_contract']) && $data['link_to_contract'] && $contract,
                'contract_fee_item_id' => $data['contract_fee_item_id'] ?? null,
                'contact_id' => ($contact && !$isUuid) ? $contact->id : null, // Only set if numeric ID
                'contact_type' => $contact?->type ?? null,
                'tenant_id' => ($contact && $contact->type === 'tenant') ? $contact->id : null,
                'vendor_id' => ($contact && $contact->type === 'vendor') ? $contact->id : null,
                'amount' => $data['amount'],
                'payment_method' => $data['payment_method'],
                'payment_reference' => $data['payment_reference'] ?? null,
                'fee_item' => $data['fee_item'],
                'receipt_from' => $data['receipt_from'] ?? $contact?->name ?? 'Unknown',
                'property_name' => $data['property_name'] ?? $contract?->property_name ?? null,
                'unit_number' => $data['unit_number'] ?? $contract?->unit_number ?? null,
                'bank_account' => $data['bank_account'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => 'DRAFT',
                'approval_status' => in_array(strtoupper($data['payment_method']), ['CASH', 'BANK_TRANSFER']) ? 'PENDING' : 'DRAFT',
                'created_by' => auth()->id() ?? 1,
                'branch_id' => $branchId,
            ];
            
            // Create voucher
            $voucher = FinancialVoucher::create($voucherData);
            
            // Link to contract and update payment status if requested
            if (isset($data['link_to_contract']) && $data['link_to_contract'] && $contract && isset($data['fee_item']) && $data['fee_item']) {
                try {
                    $this->linkToContract($voucher, $contract, $data['fee_item'], $data['amount']);
                } catch (\Exception $e) {
                    Log::warning("Failed to link receipt to contract, but receipt was created", [
                        'voucher_id' => $voucher->id,
                        'contract_id' => $contract->id,
                        'error' => $e->getMessage()
                    ]);
                    // Don't fail the receipt creation if linking fails
                }
            }
            
            DB::commit();
            
            Log::info("Receipt created successfully", [
                'voucher_id' => $voucher->id,
                'receipt_source_type' => $voucher->receipt_source_type,
                'contact_id' => $voucher->contact_id,
                'contract_id' => $voucher->contract_id
            ]);
            
            return $voucher->load(['contact', 'contract', 'journalEntry']);
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Failed to create receipt", [
                'data' => $data,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Link receipt to contract and update payment status
     * 
     * @param FinancialVoucher $voucher
     * @param Contract $contract
     * @param string $feeItemName
     * @param float $amount
     * @return bool
     */
    public function linkToContract(FinancialVoucher $voucher, Contract $contract, string $feeItemName, float $amount): bool
    {
        try {
            // Validate that contact matches contract tenant
            if ($voucher->contact_id && $contract->tenant_id) {
                if ($voucher->contact_id != $contract->tenant_id) {
                    throw new \Exception("Contact does not match contract tenant");
                }
            }
            
            // Mark fee item as paid
            $this->contractService->markFeeItemAsPaid(
                $contract->id,
                $feeItemName,
                $voucher->id,
                $amount
            );
            
            // Update voucher
            $voucher->update([
                'contract_id' => $contract->id,
                'is_contract_linked' => true,
                'property_name' => $contract->property_name ?? $voucher->property_name,
                'unit_number' => $contract->unit_number ?? $voucher->unit_number,
            ]);
            
            Log::info("Receipt linked to contract", [
                'voucher_id' => $voucher->id,
                'contract_id' => $contract->id,
                'fee_item' => $feeItemName
            ]);
            
            return true;
            
        } catch (\Exception $e) {
            Log::error("Failed to link receipt to contract", [
                'voucher_id' => $voucher->id,
                'contract_id' => $contract->id,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Get properties/units associated with a contact
     * 
     * @param string|int $contactId
     * @return array
     */
    public function getContactProperties($contactId): array
    {
        try {
            $contact = Contact::findOrFail($contactId);
            $properties = [];
            
            // Get properties from contracts
            // Note: Contacts use UUID strings, but contracts.tenant_id is integer
            // So we match by contact name (property_owner field) instead
            $contracts = Contract::where('property_owner', $contact->name)->get();
            
            // Also try direct tenant_id match in case it's stored differently
            if ($contracts->isEmpty()) {
                $contracts = Contract::where(function($query) use ($contactId) {
                        $query->where('tenant_id', $contactId)
                              ->orWhere('tenant_id', (string)$contactId);
                    })
                    ->get();
            }
            
            foreach ($contracts as $contract) {
                if ($contract->property_name && $contract->unit_number) {
                    $properties[] = [
                        'property_id' => $contract->property_id,
                        'property_name' => $contract->property_name,
                        'unit_id' => $contract->unit_id,
                        'unit_number' => $contract->unit_number,
                        'contract_id' => $contract->id,
                        'contract_reference' => $contract->reference ?? $contract->contract_id,
                    ];
                }
            }
            
            // Remove duplicates
            $uniqueProperties = [];
            $seen = [];
            foreach ($properties as $prop) {
                $key = $prop['property_name'] . '|' . $prop['unit_number'];
                if (!isset($seen[$key])) {
                    $seen[$key] = true;
                    $uniqueProperties[] = $prop;
                }
            }
            
            return $uniqueProperties;
            
        } catch (\Exception $e) {
            Log::error("Failed to get contact properties", [
                'contact_id' => $contactId,
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }
    
    /**
     * Validate receipt source type and contact type compatibility
     * 
     * @param array $data
     * @return void
     * @throws \Exception
     */
    public function validateReceiptSource(array $data): void
    {
        $sourceType = $data['receipt_source_type'] ?? 'OTHER';
        $contactId = $data['contact_id'] ?? null;
        
        if (!$contactId && !in_array($sourceType, ['INDIRECT_INCOME', 'OTHER'])) {
            throw new \Exception("Contact is required for receipt source type: {$sourceType}");
        }
        
        if ($contactId) {
            $contact = Contact::findOrFail($contactId);
            $contactType = $contact->type ?? '';
            
            // Validate based on source type
            switch ($sourceType) {
                case 'CONTRACT_RENTAL':
                case 'CONTRACT_FEE':
                case 'LATE_FEE':
                case 'PENALTY':
                    if ($contactType !== 'tenant') {
                        throw new \Exception("Receipt source type {$sourceType} requires a tenant contact");
                    }
                    // Only require contract if link_to_contract is true
                    if (($sourceType === 'CONTRACT_RENTAL' || $sourceType === 'CONTRACT_FEE') && 
                        isset($data['link_to_contract']) && $data['link_to_contract']) {
                        if (empty($data['contract_id'])) {
                            throw new \Exception("Contract is required when linking receipt to contract for source type: {$sourceType}");
                        }
                    }
                    break;
                    
                case 'VENDOR_SERVICE':
                    if (!in_array($contactType, ['vendor', 'consultant', 'services', 'gov/legal'])) {
                        throw new \Exception("Receipt source type {$sourceType} requires a vendor-type contact");
                    }
                    break;
                    
                case 'OWNER_PAYMENT':
                    if ($contactType !== 'owner') {
                        throw new \Exception("Receipt source type {$sourceType} requires an owner contact");
                    }
                    break;
            }
        }
    }
    
    /**
     * Determine branch_id from various sources
     * 
     * @param array $data
     * @param Contract|null $contract
     * @param Contact|null $contact
     * @return int
     */
    protected function determineBranchId(array $data, ?Contract $contract, ?Contact $contact): int
    {
        // Priority: 1. Explicit branch_id, 2. Contract property city, 3. User's accessible branches
        if (isset($data['branch_id']) && $data['branch_id']) {
            return $data['branch_id'];
        }
        
        if ($contract) {
            $branchId = $this->accountingService->getBranchIdFromContract($contract);
            if ($branchId) {
                return $branchId;
            }
        }
        
        // Get from user's accessible branches
        $user = auth()->user();
        if ($user && method_exists($user, 'getAccessibleBranchIds')) {
            $branchIds = $user->getAccessibleBranchIds();
            if (!empty($branchIds)) {
                return $branchIds[0]; // Use first accessible branch
            }
        }
        
        // Default to 1 if nothing found
        return 1;
    }
}

