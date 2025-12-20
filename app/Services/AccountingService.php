<?php

namespace App\Services;

use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\FinancialVoucher;
use App\Models\Contract;
use App\Models\Cheque;
use App\Models\FeeItem;
use App\Models\PaymentCategory;
use App\Services\SecurityDepositService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class AccountingService
{
    /**
     * Create receipt voucher for immediate payment (Cash/Bank Transfer)
     */
    public function createReceiptVoucher(Contract $contract, string $feeItem, float $amount, string $paymentMethod, ?string $paymentReference = null, ?array $bankAccountDetails = null): FinancialVoucher
    {
        DB::beginTransaction();
        
        try {
            // Generate voucher number
            $voucherNumber = $this->generateVoucherNumber();
            
            // Get branch_id from contract's property city or user's default branch
            $branchId = $this->getBranchIdFromContract($contract);
            
            // Get account mapping for fee item using role-based dynamic lookup
            $account = $this->getAccountForFeeItemDynamic($feeItem, $branchId);
            
            if (!$account) {
                throw new \Exception("Account not found for fee item: {$feeItem}");
            }
            
            // Determine initial status and approval status based on payment method
            // For Cash/Bank Transfer payments: DRAFT status, PENDING approval (no auto-posting to GL)
            // For Cheque: DRAFT status, auto-post to GL
            $requiresApproval = in_array(strtoupper($paymentMethod), ['CASH', 'BANK_TRANSFER']);
            $initialStatus = 'DRAFT'; // Status is always DRAFT initially
            $approvalStatus = $requiresApproval ? 'PENDING' : 'DRAFT';
            
            // Create receipt voucher
            $voucher = FinancialVoucher::create([
                'voucher_number' => $voucherNumber,
                'voucher_type' => 'RECEIPT',
                'voucher_date' => now()->toDateString(),
                'contract_id' => $contract->id,
                'tenant_id' => $contract->tenant_id,
                'branch_id' => $branchId,
                'amount' => $amount,
                'payment_method' => $paymentMethod,
                'payment_reference' => $paymentReference,
                'fee_item' => $feeItem,
                'receipt_from' => $contract->tenant_name ?? 'Unknown',
                'property_name' => $contract->property_name ?? 'Unknown',
                'unit_number' => $contract->unit_number ?? 'Unknown',
                'bank_account' => $bankAccountDetails ? 
                    ($bankAccountDetails['account_number'] . ' - ' . $bankAccountDetails['bank_name']) : 
                    $this->getBankAccountForPaymentMethod($paymentMethod),
                'status' => $initialStatus,
                'approval_status' => $approvalStatus,
                'created_by' => auth()->id() ?? 1
            ]);
            
            // Only create journal entry for payments that don't require approval (Cheque)
            // Cash and Bank Transfer payments require approval before posting to GL
            if (!$requiresApproval) {
                // NEW LANDLORD ACCOUNTING LOGIC: Check fee item belongs_to flag
                $feeItemModel = FeeItem::where('name', $feeItem)->first();
                $belongsTo = $feeItemModel ? $feeItemModel->belongs_to : 'LANDLORD';
                
                // Determine credit account based on belongs_to flag
                if ($belongsTo === 'MANAGEMENT') {
                    // MANAGEMENT fee: Use mapped account for fee item
                    $creditAccount = $account;
                    $creditDescription = "Management income from {$feeItem}";
                } else {
                    // LANDLORD fee: Use owner payable account if available
                    if ($contract->owner_payable_account_id) {
                        $creditAccount = ChartOfAccount::find($contract->owner_payable_account_id);
                        if (!$creditAccount) {
                            Log::warning('Owner payable account not found, using default', [
                                'contract_id' => $contract->id,
                                'account_id' => $contract->owner_payable_account_id
                            ]);
                            $creditAccount = $account;
                        }
                        $creditDescription = "Owner rental income - {$feeItem}";
                    } else {
                        // Fallback to old logic
                        $creditAccount = $account;
                        $creditDescription = "Income from {$feeItem}";
                    }
                }
                
                // Create journal entry
                $journalEntry = $this->createJournalEntry(
                    'RECEIPT_VOUCHER',
                    $voucher->id,
                    "Receipt voucher for {$feeItem} - {$contract->contract_reference}",
                    $voucher->voucher_date
                );
                
                // Get payment method account with branch context
                $paymentAccount = $this->getAccountForPaymentMethod($paymentMethod, $branchId);
                
                // Add journal entry lines
                $this->addJournalEntryLine($journalEntry, $paymentAccount, $amount, 0, "Receipt from {$contract->tenant_name}");
                $this->addJournalEntryLine($journalEntry, $creditAccount, 0, $amount, $creditDescription);
                
                // Post journal entry
                $journalEntry->post();
                
                // Update voucher with journal entry
                $voucher->update(['journal_entry_id' => $journalEntry->id, 'status' => 'POSTED']);
            }
            
            // Auto-create security deposit if this is a security deposit receipt
            if ($feeItem === 'Security Deposit') {
                try {
                    $securityDepositService = app(SecurityDepositService::class);
                    $securityDeposit = $securityDepositService->createFromReceipt($voucher);
                    
                    Log::info("Security deposit auto-created from receipt", [
                        'voucher_id' => $voucher->id,
                        'deposit_id' => $securityDeposit->id,
                        'deposit_number' => $securityDeposit->deposit_number
                    ]);
                } catch (\Exception $e) {
                    Log::error("Failed to auto-create security deposit", [
                        'voucher_id' => $voucher->id,
                        'error' => $e->getMessage()
                    ]);
                    // Don't fail the receipt creation if security deposit creation fails
                }
            }
            
            DB::commit();
            
            Log::info("Receipt voucher created", [
                'voucher_number' => $voucherNumber,
                'contract_id' => $contract->id,
                'amount' => $amount,
                'fee_item' => $feeItem
            ]);
            
            return $voucher;
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Failed to create receipt voucher", [
                'contract_id' => $contract->id,
                'fee_item' => $feeItem,
                'amount' => $amount,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Create receipt voucher when cheque is cleared
     */
    public function createReceiptFromCheque(Cheque $cheque): FinancialVoucher
    {
        DB::beginTransaction();
        
        try {
            // Generate voucher number
            $voucherNumber = $this->generateVoucherNumber();
            
            // Get branch_id from cheque
            $branchId = $this->getBranchIdFromCheque($cheque);
            
            // Get account mapping for fee item using role-based dynamic lookup
            $account = $this->getAccountForFeeItemDynamic($cheque->fee_item, $branchId);
            
            if (!$account) {
                throw new \Exception("Account not found for fee item: {$cheque->fee_item}");
            }
            
            // Create receipt voucher
            $voucher = FinancialVoucher::create([
                'voucher_number' => $voucherNumber,
                'voucher_type' => 'RECEIPT',
                'voucher_date' => $cheque->clearance_date ?? now()->toDateString(),
                'contract_id' => $cheque->contract_id,
                'tenant_id' => $cheque->tenant_id,
                'cheque_id' => $cheque->id,
                'amount' => $cheque->amount,
                'payment_method' => 'CHEQUE',
                'payment_reference' => $cheque->cheque_number,
                'fee_item' => $cheque->fee_item,
                'receipt_from' => $cheque->tenant_name ?? 'Unknown',
                'property_name' => $cheque->property_name ?? 'Unknown',
                'unit_number' => $cheque->unit_number ?? 'Unknown',
                'bank_account' => $this->getBankAccountForPaymentMethod('CHEQUE'),
                'status' => 'DRAFT',
                'created_by' => auth()->id() ?? 1
            ]);
            
            // Create journal entry
            $journalEntry = $this->createJournalEntry(
                'CHEQUE_CLEARED',
                $cheque->id,
                "Cheque cleared for {$cheque->fee_item} - {$cheque->cheque_number}",
                $voucher->voucher_date
            );
            
            // Get bank account with branch context
            $bankAccount = $this->getAccountByRole('BANK', $branchId);
            if (!$bankAccount) {
                $bankAccount = $this->getBankAccount(); // Fallback
            }
            
            // Add journal entry lines
            $this->addJournalEntryLine($journalEntry, $bankAccount, $cheque->amount, 0, "Cheque cleared: {$cheque->cheque_number}");
            $this->addJournalEntryLine($journalEntry, $account, 0, $cheque->amount, "Income from {$cheque->fee_item}");
            
            // Post journal entry
            $journalEntry->post();
            
            // Update voucher with journal entry
            $voucher->update(['journal_entry_id' => $journalEntry->id, 'status' => 'POSTED']);
            
            DB::commit();
            
            Log::info("Receipt voucher created from cheque", [
                'voucher_number' => $voucherNumber,
                'cheque_id' => $cheque->id,
                'amount' => $cheque->amount,
                'fee_item' => $cheque->fee_item
            ]);
            
            return $voucher;
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Failed to create receipt voucher from cheque", [
                'cheque_id' => $cheque->id,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Create payment voucher for vendor payments
     */
    public function createPaymentVoucher(string $vendorName, float $amount, string $paymentCategory, string $paymentMethod, ?string $invoiceNumber = null, ?string $notes = null, ?int $branchId = null): FinancialVoucher
    {
        DB::beginTransaction();
        
        try {
            // Generate voucher number
            $voucherNumber = $this->generateVoucherNumber();
            
            // Get branch_id if not provided
            if (!$branchId) {
                $user = auth()->user();
                if ($user && method_exists($user, 'getDefaultBranchId')) {
                    $branchId = $user->getDefaultBranchId();
                }
            }
            
            // Get account mapping for payment category using role-based dynamic lookup
            $account = $this->getAccountForPaymentCategoryDynamic($paymentCategory, $branchId);
            
            if (!$account) {
                throw new \Exception("Account not found for payment category: {$paymentCategory}");
            }
            
            // Create payment voucher
            $voucher = FinancialVoucher::create([
                'voucher_number' => $voucherNumber,
                'voucher_type' => 'PAYMENT',
                'voucher_date' => now()->toDateString(),
                'amount' => $amount,
                'payment_method' => $paymentMethod,
                'payment_reference' => $invoiceNumber,
                'payment_category' => $paymentCategory,
                'payment_to' => $vendorName,
                'invoice_number' => $invoiceNumber,
                'bank_account' => $this->getBankAccountForPaymentMethod($paymentMethod),
                'notes' => $notes,
                'status' => 'DRAFT',
                'created_by' => auth()->id() ?? 1
            ]);
            
            // Create journal entry
            $journalEntry = $this->createJournalEntry(
                'PAYMENT_VOUCHER',
                $voucher->id,
                "Payment voucher for {$paymentCategory} - {$vendorName}",
                $voucher->voucher_date
            );
            
            // Get payment method account with branch context
            $paymentAccount = $this->getAccountForPaymentMethod($paymentMethod, $branchId);
            
            // Add journal entry lines
            $this->addJournalEntryLine($journalEntry, $account, $amount, 0, "Payment to {$vendorName}");
            $this->addJournalEntryLine($journalEntry, $paymentAccount, 0, $amount, "Payment via {$paymentMethod}");
            
            // Post journal entry
            $journalEntry->post();
            
            // Update voucher with journal entry
            $voucher->update(['journal_entry_id' => $journalEntry->id, 'status' => 'POSTED']);
            
            DB::commit();
            
            Log::info("Payment voucher created", [
                'voucher_number' => $voucherNumber,
                'vendor' => $vendorName,
                'amount' => $amount,
                'category' => $paymentCategory
            ]);
            
            return $voucher;
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Failed to create payment voucher", [
                'vendor' => $vendorName,
                'amount' => $amount,
                'category' => $paymentCategory,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Create payment voucher when issued cheque is cleared
     */
    public function createPaymentFromIssuedCheque(Cheque $cheque): FinancialVoucher
    {
        DB::beginTransaction();
        
        try {
            // Generate voucher number
            $voucherNumber = $this->generateVoucherNumber();
            
            // Get branch_id from cheque
            $branchId = $this->getBranchIdFromCheque($cheque);
            
            // Get payment category from cheque metadata or payment_for field
            $metadata = $cheque->metadata ?? [];
            $paymentCategory = $metadata['payment_for'] ?? $cheque->payment_for ?? 'General';
            
            // Get account mapping for payment category using role-based dynamic lookup
            $account = $this->getAccountForPaymentCategoryDynamic($paymentCategory, $branchId);
            
            if (!$account) {
                throw new \Exception("Account not found for payment category: {$paymentCategory}");
            }
            
            // Get vendor name from cheque
            $vendorName = $cheque->pay_to ?? $metadata['vendor_name'] ?? 'Unknown';
            
            // Generate receipt number (sequential across both Payables and FinancialVoucher)
            $receiptNumber = \App\Models\Payable::generateReceiptNumber();
            
            // Create payment voucher
            $voucher = FinancialVoucher::create([
                'voucher_number' => $voucherNumber,
                'receipt_number' => $receiptNumber,
                'voucher_type' => 'PAYMENT',
                'voucher_date' => $cheque->clearance_date ?? now()->toDateString(),
                'cheque_id' => $cheque->id,
                'amount' => $cheque->amount,
                'payment_method' => 'CHEQUE',
                'payment_reference' => $cheque->cheque_number,
                'payment_category' => $paymentCategory,
                'payment_to' => $vendorName,
                'property_name' => $cheque->property_name ?? null,
                'unit_number' => $cheque->unit_number ?? null,
                'bank_account' => $cheque->account_number && $cheque->bank_name 
                    ? $cheque->account_number . ' - ' . $cheque->bank_name 
                    : $cheque->bank_name ?? null,
                'notes' => $metadata['payment_purpose'] ?? $cheque->notes ?? null,
                'status' => 'DRAFT',
                'created_by' => auth()->id() ?? 1
            ]);
            
            // Create journal entry
            $journalEntry = $this->createJournalEntry(
                'ISSUED_CHEQUE_CLEARED',
                $cheque->id,
                "Issued cheque cleared for {$paymentCategory} - {$cheque->cheque_number}",
                $voucher->voucher_date
            );
            
            // Get bank account with branch context
            $bankAccount = $this->getAccountForPaymentMethod('CHEQUE', $branchId);
            
            // Add journal entry lines
            $this->addJournalEntryLine($journalEntry, $account, $cheque->amount, 0, "Payment to {$vendorName}");
            $this->addJournalEntryLine($journalEntry, $bankAccount, 0, $cheque->amount, "Payment via cheque: {$cheque->cheque_number}");
            
            // Post journal entry
            $journalEntry->post();
            
            // Update voucher with journal entry
            $voucher->update(['journal_entry_id' => $journalEntry->id, 'status' => 'POSTED']);
            
            DB::commit();
            
            Log::info("Payment voucher created from issued cheque", [
                'voucher_number' => $voucherNumber,
                'cheque_id' => $cheque->id,
                'amount' => $cheque->amount,
                'payment_category' => $paymentCategory
            ]);
            
            return $voucher;
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Failed to create payment voucher from issued cheque", [
                'cheque_id' => $cheque->id,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Create reversal entries when cheque bounces
     */
    public function createChequeBounced(Cheque $cheque, string $bounceReason): array
    {
        DB::beginTransaction();
        
        try {
            $results = [];
            
            // Find and reverse the original clearing entry if it exists
            $originalVoucher = FinancialVoucher::where('cheque_id', $cheque->id)
                ->where('voucher_type', 'RECEIPT')
                ->where('status', 'POSTED')
                ->first();
                
            if ($originalVoucher && $originalVoucher->journalEntry) {
                // Reverse the original entry
                $originalVoucher->journalEntry->reverse();
                $originalVoucher->reverse();
                
                $results['reversal'] = $originalVoucher;
            }
            
            // Create penalty entry if enabled
            $penaltyConfig = config('accounting.bounce_penalty');
            if ($penaltyConfig['enabled'] && $penaltyConfig['amount'] > 0) {
                $penaltyVoucher = $this->createPenaltyVoucher($cheque, $penaltyConfig['amount'], $bounceReason);
                $results['penalty'] = $penaltyVoucher;
            }
            
            DB::commit();
            
            Log::info("Cheque bounce processed", [
                'cheque_id' => $cheque->id,
                'reason' => $bounceReason,
                'reversal_created' => isset($results['reversal']),
                'penalty_created' => isset($results['penalty'])
            ]);
            
            return $results;
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Failed to process cheque bounce", [
                'cheque_id' => $cheque->id,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Create penalty voucher for bounced cheques
     */
    private function createPenaltyVoucher(Cheque $cheque, float $penaltyAmount, string $reason): FinancialVoucher
    {
        $voucherNumber = $this->generateVoucherNumber();
        
        $voucher = FinancialVoucher::create([
            'voucher_number' => $voucherNumber,
            'voucher_type' => 'RECEIPT',
            'voucher_date' => now()->toDateString(),
            'contract_id' => $cheque->contract_id,
            'tenant_id' => $cheque->tenant_id,
            'amount' => $penaltyAmount,
            'payment_method' => 'CASH',
            'fee_item' => 'Penalty Fee',
            'receipt_from' => $cheque->tenant_name ?? 'Unknown',
            'property_name' => $cheque->property_name ?? 'Unknown',
            'unit_number' => $cheque->unit_number ?? 'Unknown',
            'notes' => "Penalty for bounced cheque: {$reason}",
            'status' => 'DRAFT',
            'created_by' => auth()->id() ?? 1
        ]);
        
        // Create journal entry for penalty
        $journalEntry = $this->createJournalEntry(
            'CHEQUE_BOUNCED',
            $cheque->id,
            "Penalty for bounced cheque - {$cheque->cheque_number}",
            $voucher->voucher_date
        );
        
        // Get branch_id from cheque
        $branchId = $this->getBranchIdFromCheque($cheque);
        
        // Use role-based account lookup for penalty
        $penaltyAccount = $this->getAccountByRole('PENALTY_INCOME', $branchId);
        if (!$penaltyAccount) {
            // Fallback to config if role mapping doesn't exist
            $penaltyAccount = ChartOfAccount::where('account_code', config('accounting.bounce_penalty.account_code'))->first();
        }
        
        $arAccount = $this->getAccountByRole('ACCOUNTS_RECEIVABLE', $branchId);
        if (!$arAccount) {
            $arAccount = $this->getAccountsReceivableAccount(); // Fallback
        }
        
        $this->addJournalEntryLine($journalEntry, $arAccount, $penaltyAmount, 0, "Penalty receivable from {$cheque->tenant_name}");
        $this->addJournalEntryLine($journalEntry, $penaltyAccount, 0, $penaltyAmount, "Penalty income for bounced cheque");
        
        $journalEntry->post();
        $voucher->update(['journal_entry_id' => $journalEntry->id, 'status' => 'POSTED']);
        
        return $voucher;
    }
    
    /**
     * Generate sequential voucher number
     */
    public function generateVoucherNumber(): string
    {
        $config = config('accounting.voucher_numbering');
        $length = $config['length'];
        $startFrom = $config['start_from'];
        
        // Get the last voucher number
        $lastVoucher = FinancialVoucher::orderBy('id', 'desc')->first();
        $lastNumber = $lastVoucher ? (int) $lastVoucher->voucher_number : ($startFrom - 1);
        
        $nextNumber = $lastNumber + 1;
        
        return str_pad($nextNumber, $length, '0', STR_PAD_LEFT);
    }
    
    /**
     * Generate sequential journal entry number with uniqueness guarantee
     */
    public function generateJournalEntryNumber(): string
    {
        // Try to get config, use defaults if not available
        $config = config('accounting.journal_entry_numbering');
        $length = $config['length'] ?? 6;
        $startFrom = $config['start_from'] ?? 1;
        
        $maxAttempts = 10; // Prevent infinite loop
        $attempt = 0;
        
        while ($attempt < $maxAttempts) {
            // Get the highest numeric entry number to find the last used number
            // This handles both "00021" format and "JE-2025-00021" format
            $lastEntry = JournalEntry::whereRaw('entry_number REGEXP "^[0-9]+$"')
                ->orderByRaw('CAST(entry_number AS UNSIGNED) DESC')
                ->first();
            
            $lastNumber = $startFrom - 1;
        
        if ($lastEntry && $lastEntry->entry_number) {
                // Extract numeric part
            $lastNumberStr = $lastEntry->entry_number;
            if (preg_match('/\d+$/', $lastNumberStr, $matches)) {
                $lastNumber = (int) $matches[0];
            } else {
                preg_match_all('/\d+/', $lastNumberStr, $allMatches);
                $lastNumber = !empty($allMatches[0]) ? (int) end($allMatches[0]) : ($startFrom - 1);
            }
        }
        
        $nextNumber = $lastNumber + 1;
            $entryNumber = str_pad($nextNumber, $length, '0', STR_PAD_LEFT);
            
            // Check if this entry number already exists
            $exists = JournalEntry::where('entry_number', $entryNumber)->exists();
            
            if (!$exists) {
                return $entryNumber;
            }
            
            // If exists, increment and try again
            $attempt++;
            usleep(50000); // Small delay to allow other transactions to complete (50ms)
        }
        
        // Fallback: use timestamp-based number if all attempts fail
        $timestampNumber = (int) (microtime(true) * 100) % 1000000;
        return str_pad($timestampNumber, $length, '0', STR_PAD_LEFT);
    }
    
    /**
     * Create journal entry with duplicate handling
     */
    public function createJournalEntry(string $sourceType, string $sourceId, string $description, string $entryDate, ?int $branchId = null): JournalEntry
    {
        // Ensure entry_date is in proper date format (YYYY-MM-DD)
        $formattedDate = \Carbon\Carbon::parse($entryDate)->format('Y-m-d');
        
        // If no branch_id provided, try to get from authenticated user's default branch
        if (!$branchId) {
            $user = auth()->user();
            if ($user && method_exists($user, 'getDefaultBranchId')) {
                $branchId = $user->getDefaultBranchId();
            }
        }
        
        // Validate period is open for posting
        $this->validatePeriodForPosting($formattedDate, $branchId);
        
        // Generate unique entry number with retry on duplicate
        $maxRetries = 5;
        $retry = 0;
        
        while ($retry < $maxRetries) {
            try {
                $entryNumber = $this->generateJournalEntryNumber();
                
                // Try to create the journal entry
                $journalEntry = JournalEntry::create([
            'entry_number' => $entryNumber,
            'entry_date' => $formattedDate,
            'description' => $description,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'branch_id' => $branchId,
            'total_debit' => 0,
            'total_credit' => 0,
            'is_posted' => false,
            'posted_by' => null,
            'posted_date' => null,
            'created_by' => auth()->id() ?? 1,
            'updated_by' => null
        ]);
                
                return $journalEntry;
                
            } catch (\Illuminate\Database\QueryException $e) {
                // Check if it's a duplicate entry error
                if ($e->getCode() == 23000 && strpos($e->getMessage(), 'Duplicate entry') !== false && strpos($e->getMessage(), 'entry_number_unique') !== false) {
                    $retry++;
                    if ($retry >= $maxRetries) {
                        throw new \Exception("Failed to generate unique journal entry number after {$maxRetries} attempts. Please try again.");
                    }
                    usleep(100000); // Wait 100ms before retrying
                    continue;
                }
                // If it's a different error, re-throw it
                throw $e;
            }
        }
        
        throw new \Exception("Failed to create journal entry after {$maxRetries} attempts.");
    }
    
    /**
     * Validate period is open for posting
     */
    private function validatePeriodForPosting(string $entryDate, ?int $branchId = null): void
    {
        $period = \App\Models\Period::forDate($entryDate)
            ->when($branchId, function($q) use ($branchId) {
                $q->where('branch_id', $branchId);
            })
            ->first();
        
        if ($period && !$period->canPost()) {
            throw new \Exception("Cannot post to closed period: {$period->period_name} (Status: {$period->status}). Please reopen the period first.");
        }
    }
    
    /**
     * Add journal entry line with validation
     */
    public function addJournalEntryLine(JournalEntry $journalEntry, ChartOfAccount $account, float $debitAmount, float $creditAmount, string $description): JournalEntryLine
    {
        // Validate account before posting
        $this->validateAccountForPosting($account);
        
        $line = JournalEntryLine::create([
            'journal_entry_id' => $journalEntry->id,
            'account_id' => $account->id,
            'account_code' => $account->account_code,
            'account_name' => $account->account_name,
            'debit_amount' => $debitAmount,
            'credit_amount' => $creditAmount,
            'description' => $description
        ]);
        
        // Update journal entry totals
        $journalEntry->increment('total_debit', $debitAmount);
        $journalEntry->increment('total_credit', $creditAmount);
        
        return $line;
    }
    
    /**
     * Validate account can be used for posting
     */
    private function validateAccountForPosting(ChartOfAccount $account): void
    {
        // Check if account is active
        if (!$account->is_active) {
            throw new \Exception("Cannot post to inactive account: {$account->account_code} - {$account->account_name}");
        }
        
        // Check if account is a header account (should not be posted to)
        if (isset($account->is_header) && $account->is_header) {
            throw new \Exception("Cannot post to header account: {$account->account_code} - {$account->account_name}. Header accounts are for grouping only.");
        }
    }
    
    /**
     * Get account for fee item using dynamic Role Mappings.
     * Falls back to config file if no FeeItem record or role mapping exists.
     * 
     * @param string $feeItem Fee item name
     * @param int|null $branchId Branch ID for branch-specific mapping
     * @return ChartOfAccount
     * @throws \Exception if no account mapping found
     */
    public function getAccountForFeeItemDynamic(string $feeItem, ?int $branchId = null): ChartOfAccount
    {
        // 1. Try database FeeItemAccountMapping first (highest priority - user-configured)
        try {
            $dbMapping = \App\Models\FeeItemAccountMapping::where('fee_item', $feeItem)
                ->where('is_active', true)
                ->where(function($q) use ($branchId) {
                    if ($branchId) {
                        $q->where('branch_id', $branchId);
                    }
                })
                ->first();

            if ($dbMapping) {
                $account = ChartOfAccount::where('account_code', $dbMapping->account_code)
                    ->where(function($q) use ($branchId) {
                        if ($branchId) {
                            $q->where('branch_id', $branchId)->orWhereNull('branch_id');
                        }
                    })
                    ->orderByRaw('branch_id IS NULL')
                    ->first();

                if ($account) {
                    Log::debug("Fee item mapped from FeeItemAccountMapping", [
                        'fee_item' => $feeItem,
                        'branch_id' => $branchId,
                        'account_code' => $account->account_code
                    ]);
                    return $account;
                }
            }
        } catch (\Exception $e) {
            // Table might not exist yet - fall through to other methods
            Log::debug("FeeItemAccountMapping query failed, using fallback", [
                'fee_item' => $feeItem,
                'error' => $e->getMessage()
            ]);
        }

        // 2. Try dynamic mapping via FeeItem model
        $feeItemRecord = FeeItem::where('name', $feeItem)->first();
        
        if ($feeItemRecord) {
            $account = $feeItemRecord->getMappedAccount($branchId);
            if ($account) {
                Log::debug("Fee item mapped dynamically", [
                    'fee_item' => $feeItem,
                    'branch_id' => $branchId,
                    'account_code' => $account->account_code
                ]);
                return $account;
            }
        }
        
        // 3. Fallback to config file
        $mappings = config('accounting.fee_item_accounts');
        $accountCode = null;

        // Direct match
        if (isset($mappings[$feeItem])) {
            $accountCode = is_array($mappings[$feeItem]) ? $mappings[$feeItem]['account_code'] : $mappings[$feeItem];
        } else {
            // Try partial match for installments
            foreach ($mappings as $key => $value) {
                if (stripos($feeItem, $key) !== false || stripos($key, $feeItem) !== false) {
                    $accountCode = is_array($value) ? $value['account_code'] : $value;
                    break;
                }
            }
        }

        // Default to rental income for installments
        if (!$accountCode && stripos($feeItem, 'Installment') !== false) {
            $accountCode = config('accounting.default_accounts.rental_income', '4010');
        }

        if (!$accountCode) {
            throw new \Exception("No account mapping found for fee item: {$feeItem}");
        }

        $account = ChartOfAccount::where('account_code', $accountCode)
            ->where(function($q) use ($branchId) {
                if ($branchId) {
                    $q->where('branch_id', $branchId)->orWhereNull('branch_id');
                }
            })
            ->orderByRaw('branch_id IS NULL')
            ->first();
            
        if (!$account) {
            throw new \Exception("Account not found for fee item: {$feeItem}");
        }
        
        return $account;
    }

    /**
     * Get account mapping for fee item (legacy - from config file)
     */
    private function getAccountForFeeItem(string $feeItem): array
    {
        $mappings = config('accounting.fee_item_accounts');
        
        if (!isset($mappings[$feeItem])) {
            throw new \Exception("No account mapping found for fee item: {$feeItem}");
        }
        
        return $mappings[$feeItem];
    }

/**
     * Get account for payment category using dynamic Role Mappings.
     * Falls back to config file if no PaymentCategory record or role mapping exists.
     * 
     * @param string $paymentCategory Payment category name
     * @param int|null $branchId Branch ID for branch-specific mapping
     * @return ChartOfAccount
     * @throws \Exception if no account mapping found
     */
    private function getAccountForPaymentCategoryDynamic(string $paymentCategory, ?int $branchId = null): ChartOfAccount
    {
        // Try dynamic mapping via PaymentCategory model first
        $categoryRecord = PaymentCategory::where('name', $paymentCategory)->first();
        
        if ($categoryRecord) {
            $account = $categoryRecord->getMappedAccount($branchId);
            if ($account) {
                Log::debug("Payment category mapped dynamically", [
                    'category' => $paymentCategory,
                    'branch_id' => $branchId,
                    'account_code' => $account->account_code
                ]);
                return $account;
            }
        }
        
        // Fallback to config file
        $mapping = $this->getAccountForPaymentCategory($paymentCategory);
        $account = ChartOfAccount::where('account_code', $mapping['account_code'])
            ->where(function($q) use ($branchId) {
                if ($branchId) {
                    $q->where('branch_id', $branchId)->orWhereNull('branch_id');
                }
            })
            ->orderByRaw('branch_id IS NULL')
            ->first();
            
        if (!$account) {
            throw new \Exception("Account not found for payment category: {$paymentCategory}");
        }
        
        return $account;
    }

    /**
     * Get account mapping for payment category (legacy - from config file)
     */
    private function getAccountForPaymentCategory(string $paymentCategory): array
    {
        $mappings = config('accounting.payment_category_accounts');
        
        if (!isset($mappings[$paymentCategory])) {
            throw new \Exception("No account mapping found for payment category: {$paymentCategory}");
        }
        
        return $mappings[$paymentCategory];
    }
    
    /**
     * Get account for payment method using role-based lookup
     */
    public function getAccountForPaymentMethod(string $paymentMethod, ?int $branchId = null): ChartOfAccount
    {
        // Map payment method to role code
        $roleCode = null;
        switch ($paymentMethod) {
            case 'CASH':
                $roleCode = 'CASH';
                break;
            case 'BANK_TRANSFER':
            case 'CHEQUE':
                $roleCode = 'BANK';
                break;
            default:
                throw new \Exception("Unknown payment method: {$paymentMethod}");
        }
        
        // Try role-based lookup first
        $account = $this->getAccountByRole($roleCode, $branchId);
        if ($account) {
            return $account;
        }
        
        // Fallback to config-based lookup
        $defaultAccounts = config('accounting.default_accounts');
        $accountCode = ($roleCode === 'CASH') 
            ? $defaultAccounts['cash_account'] 
            : $defaultAccounts['bank_account'];
        
        $account = ChartOfAccount::where('account_code', $accountCode)
            ->where(function($q) use ($branchId) {
                if ($branchId) {
                    $q->where('branch_id', $branchId)->orWhereNull('branch_id');
                }
            })
            ->orderByRaw('branch_id IS NULL')
            ->first();
        
        if (!$account) {
            throw new \Exception("Account not found for payment method: {$paymentMethod}");
        }
        
        return $account;
    }
    
    /**
     * Get bank account for payment method
     */
    private function getBankAccountForPaymentMethod(string $paymentMethod): string
    {
        switch ($paymentMethod) {
            case 'CASH':
                return 'Cash in Hand';
            case 'BANK_TRANSFER':
                return 'Bank Transfer';
            case 'CHEQUE':
                return 'Bank Account';
            default:
                return 'Unknown';
        }
    }
    
    /**
     * Get default bank account
     */
    private function getBankAccount(): ChartOfAccount
    {
        $defaultAccounts = config('accounting.default_accounts');
        return ChartOfAccount::where('account_code', $defaultAccounts['bank_account'])->first();
    }
    
    /**
     * Get accounts receivable account
     */
    private function getAccountsReceivableAccount(): ChartOfAccount
    {
        $defaultAccounts = config('accounting.default_accounts');
        return ChartOfAccount::where('account_code', $defaultAccounts['accounts_receivable'])->first();
    }
    
    /**
     * Get branch_id from contract's property city
     */
    public function getBranchIdFromContract($contract): ?int
    {
        // Try to get branch from contract's property's city_id
        if ($contract && isset($contract->id)) {
            $contractModel = Contract::with('property')->find($contract->id);
            if ($contractModel && $contractModel->property && $contractModel->property->city_id) {
                // Use city_id to find the City model and its branch
                $city = \App\Models\City::with('branch')->find($contractModel->property->city_id);
                if ($city && $city->branch) {
                    return $city->branch->id;
                }
            }
        }
        
        // Fallback to user's default branch
        $user = auth()->user();
        if ($user && method_exists($user, 'getDefaultBranchId')) {
            return $user->getDefaultBranchId();
        }
        
        return null;
    }
    
    /**
     * Get branch_id from cheque's property city
     */
    private function getBranchIdFromCheque(Cheque $cheque): ?int
    {
        // Try to get branch from cheque's property's city_id
        if ($cheque->property_id) {
            $property = \App\Models\Property::find($cheque->property_id);
            if ($property && $property->city_id) {
                $city = \App\Models\City::with('branch')->find($property->city_id);
                if ($city && $city->branch) {
                    return $city->branch->id;
                }
            }
        }
        
        // Try from contract
        if ($cheque->contract_id) {
            $contract = Contract::with('property')->find($cheque->contract_id);
            if ($contract && $contract->property && $contract->property->city_id) {
                $city = \App\Models\City::with('branch')->find($contract->property->city_id);
                if ($city && $city->branch) {
                    return $city->branch->id;
                }
            }
        }
        
        // Fallback to user's default branch
        $user = auth()->user();
        if ($user && method_exists($user, 'getDefaultBranchId')) {
            return $user->getDefaultBranchId();
        }
        
        return null;
    }
    
    // ========================================
    // PDC EARNED/UNEARNED TRACKING METHODS
    // ========================================
    
    /**
     * Record PDC received - creates journal entry for unearned revenue
     * Dr: PDC Receivable (Asset)
     * Cr: Unearned Revenue (Liability)
     * 
     * This should be called when a post-dated cheque is first received/recorded
     */
    public function recordPDCReceived(Cheque $cheque): ?JournalEntry
    {
        // Only process if cheque is a PDC (has future due date)
        if (!$cheque->due_date || $cheque->due_date <= now()) {
            Log::info("Skipping PDC recording - not a future-dated cheque", ['cheque_id' => $cheque->id]);
            return null;
        }
        
        DB::beginTransaction();
        
        try {
            $branchId = $this->getBranchIdFromCheque($cheque);
            
            // Get PDC Receivable account
            $pdcReceivableAccount = $this->getAccountByRole('PDC_RECEIVABLE', $branchId);
            if (!$pdcReceivableAccount) {
                throw new \Exception("PDC Receivable account not found");
            }
            
            // Get Unearned Revenue account
            $unearnedRevenueAccount = $this->getAccountByRole('UNEARNED_REVENUE', $branchId);
            if (!$unearnedRevenueAccount) {
                throw new \Exception("Unearned Revenue account not found");
            }
            
            // Create journal entry
            $journalEntry = $this->createJournalEntry(
                'PDC_RECEIVED',
                $cheque->id,
                "PDC received - {$cheque->cheque_number} from {$cheque->tenant_name} (Due: {$cheque->due_date->format('Y-m-d')})",
                now()->toDateString(),
                $branchId
            );
            
            // Debit: PDC Receivable (increase asset)
            $this->addJournalEntryLine(
                $journalEntry, 
                $pdcReceivableAccount, 
                $cheque->amount, 
                0, 
                "PDC from {$cheque->tenant_name} - {$cheque->cheque_number}"
            );
            
            // Credit: Unearned Revenue (increase liability)
            $this->addJournalEntryLine(
                $journalEntry, 
                $unearnedRevenueAccount, 
                0, 
                $cheque->amount, 
                "Unearned revenue - pending clearance"
            );
            
            // Post journal entry
            $journalEntry->post();
            
            // Create audit log
            try {
                \App\Models\FinanceAuditLog::create([
                    'transaction_type' => 'PDC',
                    'transaction_id' => (string) $cheque->id,
                    'action' => 'PDC_RECEIVED',
                    'user_id' => auth()->id(),
                    'user_name' => auth()->user() ? auth()->user()->name : 'System',
                    'user_role' => auth()->user() ? (auth()->user()->role ?? 'User') : 'System',
                    'details' => [
                        'cheque_number' => $cheque->cheque_number,
                        'due_date' => $cheque->due_date?->format('Y-m-d'),
                        'tenant_name' => $cheque->tenant_name,
                        'fee_item' => $cheque->fee_item,
                        'journal_entry_id' => $journalEntry->id
                    ],
                    'amount' => $cheque->amount,
                    'ip_address' => request()->ip(),
                    'branch_id' => $branchId
                ]);
            } catch (\Exception $e) {
                Log::error("Failed to create audit log for PDC received", [
                    'cheque_id' => $cheque->id,
                    'error' => $e->getMessage()
                ]);
            }
            
            DB::commit();
            
            Log::info("PDC received recorded", [
                'cheque_id' => $cheque->id,
                'cheque_number' => $cheque->cheque_number,
                'amount' => $cheque->amount,
                'due_date' => $cheque->due_date,
                'journal_entry_id' => $journalEntry->id
            ]);
            
            return $journalEntry;
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Failed to record PDC received", [
                'cheque_id' => $cheque->id,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Record PDC cleared - recognizes earned revenue
     * Entry 1: Dr: Bank, Cr: PDC Receivable (transfer from PDC to Bank)
     * Entry 2: Dr: Unearned Revenue, Cr: Rental Income (recognize revenue as earned)
     * 
     * This should be called when a post-dated cheque is cleared
     */
    public function recordPDCCleared(Cheque $cheque): ?JournalEntry
    {
        // Skip issued cheques - they are handled differently in IssuedChequeController
        if ($cheque->cheque_type === 'issued') {
            Log::info("Skipping PDC clearing for issued cheque", [
                'cheque_id' => $cheque->id,
                'cheque_number' => $cheque->cheque_number
            ]);
            return null;
        }
        
        // Skip if no fee_item (not a PDC cheque)
        if (!$cheque->fee_item) {
            Log::info("Skipping PDC clearing - cheque has no fee_item", [
                'cheque_id' => $cheque->id,
                'cheque_number' => $cheque->cheque_number
            ]);
            return null;
        }
        
        DB::beginTransaction();
        
        try {
            $branchId = $this->getBranchIdFromCheque($cheque);
            
            // Get accounts
            $bankAccount = $this->getAccountByRole('BANK', $branchId);
            $pdcReceivableAccount = $this->getAccountByRole('PDC_RECEIVABLE', $branchId);
            $unearnedRevenueAccount = $this->getAccountByRole('UNEARNED_REVENUE', $branchId);
            
            // Get the appropriate income account based on fee item
            $incomeAccount = $this->getIncomeAccountForFeeItem($cheque->fee_item, $branchId);
            
            if (!$bankAccount || !$pdcReceivableAccount || !$unearnedRevenueAccount || !$incomeAccount) {
                throw new \Exception("One or more required accounts not found for PDC clearing");
            }
            
            // Create journal entry for clearing
            $journalEntry = $this->createJournalEntry(
                'PDC_CLEARED',
                $cheque->id,
                "PDC cleared - {$cheque->cheque_number} - Revenue earned from {$cheque->fee_item}",
                $cheque->clearance_date ?? now()->toDateString(),
                $branchId
            );
            
            // Line 1: Debit Bank (increase asset - money received)
            $this->addJournalEntryLine(
                $journalEntry, 
                $bankAccount, 
                $cheque->amount, 
                0, 
                "Cheque cleared: {$cheque->cheque_number}"
            );
            
            // Line 2: Credit PDC Receivable (decrease asset - no longer holding PDC)
            $this->addJournalEntryLine(
                $journalEntry, 
                $pdcReceivableAccount, 
                0, 
                $cheque->amount, 
                "PDC cleared - removed from receivables"
            );
            
            // Line 3: Debit Unearned Revenue (decrease liability - no longer owe service)
            $this->addJournalEntryLine(
                $journalEntry, 
                $unearnedRevenueAccount, 
                $cheque->amount, 
                0, 
                "Revenue now earned"
            );
            
            // Line 4: Credit Income (increase revenue - now earned)
            $this->addJournalEntryLine(
                $journalEntry, 
                $incomeAccount, 
                0, 
                $cheque->amount, 
                "Earned income from {$cheque->fee_item}"
            );
            
            // Post journal entry
            $journalEntry->post();
            
            // Create audit log
            try {
                \App\Models\FinanceAuditLog::create([
                    'transaction_type' => 'PDC',
                    'transaction_id' => (string) $cheque->id,
                    'action' => 'PDC_CLEARED',
                    'user_id' => auth()->id(),
                    'user_name' => auth()->user() ? auth()->user()->name : 'System',
                    'user_role' => auth()->user() ? (auth()->user()->role ?? 'User') : 'System',
                    'details' => [
                        'cheque_number' => $cheque->cheque_number,
                        'clearance_date' => $cheque->clearance_date?->format('Y-m-d'),
                        'tenant_name' => $cheque->tenant_name,
                        'fee_item' => $cheque->fee_item,
                        'journal_entry_id' => $journalEntry->id
                    ],
                    'amount' => $cheque->amount,
                    'ip_address' => request()->ip(),
                    'branch_id' => $branchId
                ]);
            } catch (\Exception $e) {
                Log::error("Failed to create audit log for PDC cleared", [
                    'cheque_id' => $cheque->id,
                    'error' => $e->getMessage()
                ]);
            }
            
            DB::commit();
            
            Log::info("PDC cleared and revenue recognized", [
                'cheque_id' => $cheque->id,
                'cheque_number' => $cheque->cheque_number,
                'amount' => $cheque->amount,
                'fee_item' => $cheque->fee_item,
                'journal_entry_id' => $journalEntry->id
            ]);
            
            return $journalEntry;
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Failed to record PDC cleared", [
                'cheque_id' => $cheque->id,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Reverse PDC received entry (e.g., when cheque is cancelled or returned)
     */
    public function reversePDCReceived(Cheque $cheque, string $reason = 'PDC cancelled/returned'): ?JournalEntry
    {
        DB::beginTransaction();
        
        try {
            $branchId = $this->getBranchIdFromCheque($cheque);
            
            // Get accounts
            $pdcReceivableAccount = $this->getAccountByRole('PDC_RECEIVABLE', $branchId);
            $unearnedRevenueAccount = $this->getAccountByRole('UNEARNED_REVENUE', $branchId);
            
            if (!$pdcReceivableAccount || !$unearnedRevenueAccount) {
                throw new \Exception("Required accounts not found for PDC reversal");
            }
            
            // Create reversal journal entry
            $journalEntry = $this->createJournalEntry(
                'PDC_REVERSED',
                $cheque->id,
                "PDC reversed - {$cheque->cheque_number} - {$reason}",
                now()->toDateString(),
                $branchId
            );
            
            // Reverse: Debit Unearned Revenue (reduce liability)
            $this->addJournalEntryLine(
                $journalEntry, 
                $unearnedRevenueAccount, 
                $cheque->amount, 
                0, 
                "Reversal - {$reason}"
            );
            
            // Reverse: Credit PDC Receivable (reduce asset)
            $this->addJournalEntryLine(
                $journalEntry, 
                $pdcReceivableAccount, 
                0, 
                $cheque->amount, 
                "Reversal - PDC no longer held"
            );
            
            // Post journal entry
            $journalEntry->post();
            
            // Create audit log
            try {
                \App\Models\FinanceAuditLog::create([
                    'transaction_type' => 'PDC',
                    'transaction_id' => (string) $cheque->id,
                    'action' => 'PDC_REVERSED',
                    'user_id' => auth()->id(),
                    'user_name' => auth()->user() ? auth()->user()->name : 'System',
                    'user_role' => auth()->user() ? (auth()->user()->role ?? 'User') : 'System',
                    'details' => [
                        'cheque_number' => $cheque->cheque_number,
                        'reason' => $reason,
                        'tenant_name' => $cheque->tenant_name,
                        'journal_entry_id' => $journalEntry->id
                    ],
                    'amount' => $cheque->amount,
                    'ip_address' => request()->ip(),
                    'branch_id' => $branchId
                ]);
            } catch (\Exception $e) {
                Log::error("Failed to create audit log for PDC reversed", [
                    'cheque_id' => $cheque->id,
                    'error' => $e->getMessage()
                ]);
            }
            
            DB::commit();
            
            Log::info("PDC received reversed", [
                'cheque_id' => $cheque->id,
                'cheque_number' => $cheque->cheque_number,
                'amount' => $cheque->amount,
                'reason' => $reason,
                'journal_entry_id' => $journalEntry->id
            ]);
            
            return $journalEntry;
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Failed to reverse PDC received", [
                'cheque_id' => $cheque->id,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Get account by role code using Role Mappings
     */
    private function getAccountByRole(string $roleCode, ?int $branchId = null): ?ChartOfAccount
    {
        $role = \App\Models\AccountRole::where('role_code', $roleCode)->first();
        
        if (!$role) {
            Log::warning("Account role not found", ['role_code' => $roleCode]);
            return null;
        }
        
        // Try to get mapped account for branch
        if ($branchId) {
            $mapping = \App\Models\AccountRoleMapping::where('account_role_id', $role->id)
                ->where('branch_id', $branchId)
                ->where('is_active', true)
                ->first();
            
            if ($mapping && $mapping->chartOfAccount) {
                return $mapping->chartOfAccount;
            }
        }
        
        // Fallback to default account code from config
        $defaultAccounts = config('accounting.default_accounts', []);
        $accountCodeMap = [
            'CASH' => $defaultAccounts['cash_account'] ?? '1015',
            'BANK' => $defaultAccounts['bank_account'] ?? '1010',
            'PDC_RECEIVABLE' => $defaultAccounts['pdc_receivable'] ?? '1025',
            'ACCOUNTS_RECEIVABLE' => $defaultAccounts['accounts_receivable'] ?? '1020',
            'UNEARNED_REVENUE' => '2040',
            'RENTAL_INCOME' => '4010',
            'ADMIN_FEES' => '4020',
            'PENALTY_INCOME' => '4060',
        ];
        
        $accountCode = $accountCodeMap[$roleCode] ?? null;
        
        if ($accountCode) {
            return ChartOfAccount::where('account_code', $accountCode)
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
     * Get income account for fee item
     */
    private function getIncomeAccountForFeeItem(?string $feeItem, ?int $branchId = null): ?ChartOfAccount
    {
        // Handle null fee item
        if (!$feeItem) {
            Log::warning("getIncomeAccountForFeeItem called with null feeItem, defaulting to RENTAL_INCOME");
            return $this->getAccountByRole('RENTAL_INCOME', $branchId);
        }
        
        // Map fee items to account roles
        $feeItemRoleMap = [
            '1st Installment' => 'RENTAL_INCOME',
            '2nd Installment' => 'RENTAL_INCOME',
            '3rd Installment' => 'RENTAL_INCOME',
            '4th Installment' => 'RENTAL_INCOME',
            '5th Installment' => 'RENTAL_INCOME',
            '6th Installment' => 'RENTAL_INCOME',
            'Administration Fees' => 'ADMIN_FEES',
            'Admin Fees' => 'ADMIN_FEES',
            'Commission Fees' => 'COMMISSION_INCOME',
            'Parking Fees' => 'RENTAL_INCOME',
            'Late Payment Fees' => 'PENALTY_INCOME',
            'Penalty' => 'PENALTY_INCOME',
        ];
        
        $roleCode = $feeItemRoleMap[$feeItem] ?? 'RENTAL_INCOME';
        
        return $this->getAccountByRole($roleCode, $branchId);
    }
    
    /**
     * Get PDC summary - earned vs unearned breakdown
     */
    public function getPDCSummary(?int $branchId = null, ?string $startDate = null, ?string $endDate = null): array
    {
        $query = Cheque::query();
        
        // Filter by branch if provided
        if ($branchId) {
            $query->whereHas('property.city.branch', function($q) use ($branchId) {
                $q->where('id', $branchId);
            });
        }
        
        // Filter by date range if provided
        if ($startDate) {
            $query->where('due_date', '>=', $startDate);
        }
        if ($endDate) {
            $query->where('due_date', '<=', $endDate);
        }
        
        // Get all PDC cheques (exclude cancelled)
        $cheques = $query->whereNotIn('status', ['cancelled'])->get();
        
        $earned = [
            'count' => 0,
            'total_amount' => 0,
            'cheques' => []
        ];
        
        $unearned = [
            'count' => 0,
            'total_amount' => 0,
            'cheques' => []
        ];
        
        foreach ($cheques as $cheque) {
            $chequeData = [
                'id' => $cheque->id,
                'cheque_number' => $cheque->cheque_number,
                'amount' => (float) $cheque->amount,
                'due_date' => $cheque->due_date?->format('Y-m-d'),
                'tenant_name' => $cheque->tenant_name,
                'property_name' => $cheque->property_name,
                'unit_number' => $cheque->unit_number,
                'fee_item' => $cheque->fee_item,
                'status' => $cheque->status,
            ];
            
            if ($cheque->status === 'cleared') {
                $earned['count']++;
                $earned['total_amount'] += (float) $cheque->amount;
                $chequeData['clearance_date'] = $cheque->clearance_date?->format('Y-m-d');
                $earned['cheques'][] = $chequeData;
            } else {
                $unearned['count']++;
                $unearned['total_amount'] += (float) $cheque->amount;
                $unearned['cheques'][] = $chequeData;
            }
        }
        
        return [
            'summary' => [
                'total_pdc_count' => $earned['count'] + $unearned['count'],
                'total_pdc_amount' => $earned['total_amount'] + $unearned['total_amount'],
                'earned_count' => $earned['count'],
                'earned_amount' => $earned['total_amount'],
                'unearned_count' => $unearned['count'],
                'unearned_amount' => $unearned['total_amount'],
                'earned_percentage' => ($earned['total_amount'] + $unearned['total_amount']) > 0 
                    ? round(($earned['total_amount'] / ($earned['total_amount'] + $unearned['total_amount'])) * 100, 2) 
                    : 0,
            ],
            'earned' => $earned,
            'unearned' => $unearned,
            'filters' => [
                'branch_id' => $branchId,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]
        ];
    }
}
