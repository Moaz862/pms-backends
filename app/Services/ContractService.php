<?php

namespace App\Services;

use App\Models\Contract;
use App\Models\FinancialVoucher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ContractService
{
    /**
     * Mark a contract fee item as paid
     * 
     * @param int $contractId
     * @param string $feeItemName The name of the fee item (e.g., "Rent Installment 1", "Security Deposit")
     * @param int $receiptId The receipt voucher ID
     * @param float $amount The amount paid
     * @return bool
     */
    public function markFeeItemAsPaid(int $contractId, string $feeItemName, int $receiptId, float $amount): bool
    {
        DB::beginTransaction();
        
        try {
            $contract = Contract::findOrFail($contractId);
            
            // Update installment schedule if it exists
            if ($contract->installment_schedule && is_array($contract->installment_schedule)) {
                $installmentSchedule = $contract->installment_schedule;
                
                foreach ($installmentSchedule as &$installment) {
                    if (isset($installment['fee_item']) && $installment['fee_item'] === $feeItemName) {
                        // Update payment status
                        $paidAmount = isset($installment['paid_amount']) ? (float)$installment['paid_amount'] : 0;
                        $paidAmount += $amount;
                        $installment['paid_amount'] = $paidAmount;
                        $installment['paid'] = $paidAmount >= (float)($installment['amount'] ?? 0);
                        $installment['last_payment_date'] = now()->toDateString();
                        $installment['last_receipt_id'] = $receiptId;
                        
                        Log::info("Updated installment payment status", [
                            'contract_id' => $contractId,
                            'fee_item' => $feeItemName,
                            'amount_paid' => $paidAmount,
                            'receipt_id' => $receiptId
                        ]);
                    }
                }
                
                $contract->installment_schedule = $installmentSchedule;
                $contract->save();
            }
            
            // Also check manual_installments if it exists
            if ($contract->manual_installments && is_array($contract->manual_installments)) {
                $manualInstallments = $contract->manual_installments;
                
                foreach ($manualInstallments as &$installment) {
                    if (isset($installment['fee_item']) && $installment['fee_item'] === $feeItemName) {
                        $paidAmount = isset($installment['paid_amount']) ? (float)$installment['paid_amount'] : 0;
                        $paidAmount += $amount;
                        $installment['paid_amount'] = $paidAmount;
                        $installment['paid'] = $paidAmount >= (float)($installment['amount'] ?? 0);
                        $installment['last_payment_date'] = now()->toDateString();
                        $installment['last_receipt_id'] = $receiptId;
                    }
                }
                
                $contract->manual_installments = $manualInstallments;
                $contract->save();
            }
            
            DB::commit();
            return true;
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("Failed to mark contract fee item as paid", [
                'contract_id' => $contractId,
                'fee_item' => $feeItemName,
                'receipt_id' => $receiptId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Get unpaid fee items from a contract
     * 
     * @param int $contractId
     * @return array Array of unpaid fee items with details
     */
    public function getUnpaidFeeItems(int $contractId): array
    {
        try {
            $contract = Contract::findOrFail($contractId);
            $unpaidItems = [];
            
            // Check installment schedule
            if ($contract->installment_schedule && is_array($contract->installment_schedule)) {
                foreach ($contract->installment_schedule as $installment) {
                    $amount = (float)($installment['amount'] ?? 0);
                    $paidAmount = (float)($installment['paid_amount'] ?? 0);
                    $isPaid = $installment['paid'] ?? false;
                    
                    if (!$isPaid || $paidAmount < $amount) {
                        $feeItemName = $installment['fee_item'] ?? $installment['description'] ?? 'Unknown';
                        $unpaidItems[] = [
                            'fee_item' => $feeItemName,
                            'description' => $installment['description'] ?? $feeItemName,
                            'amount' => $amount,
                            'paid_amount' => $paidAmount,
                            'balance' => $amount - $paidAmount,
                            'due_date' => $installment['due_date'] ?? null,
                            'status' => $paidAmount > 0 ? 'PARTIAL' : 'UNPAID',
                            'source' => 'installment_schedule'
                        ];
                    }
                }
            }
            
            // Check manual installments
            if ($contract->manual_installments && is_array($contract->manual_installments)) {
                foreach ($contract->manual_installments as $installment) {
                    $amount = (float)($installment['amount'] ?? 0);
                    $paidAmount = (float)($installment['paid_amount'] ?? 0);
                    $isPaid = $installment['paid'] ?? false;
                    
                    if (!$isPaid || $paidAmount < $amount) {
                        $feeItemName = $installment['fee_item'] ?? $installment['description'] ?? 'Unknown';
                        $unpaidItems[] = [
                            'fee_item' => $feeItemName,
                            'description' => $installment['description'] ?? $feeItemName,
                            'amount' => $amount,
                            'paid_amount' => $paidAmount,
                            'balance' => $amount - $paidAmount,
                            'due_date' => $installment['due_date'] ?? null,
                            'status' => $paidAmount > 0 ? 'PARTIAL' : 'UNPAID',
                            'source' => 'manual_installments'
                        ];
                    }
                }
            }
            
            // Also check one-time fees (security deposit, booking fees, etc.)
            $oneTimeFees = [
                ['name' => 'Security Deposit', 'amount' => $contract->security_deposit ?? 0],
                ['name' => 'Booking Fees', 'amount' => $contract->booking_fees ?? 0],
                ['name' => 'Ejari Registration Fees', 'amount' => $contract->ejari_registration_fees ?? 0],
                ['name' => 'Administration Fees', 'amount' => $contract->administration_fees ?? 0],
                ['name' => 'Attestation Fees', 'amount' => $contract->attestation_fees ?? 0],
            ];
            
            // Check if these fees have been paid by looking at receipts
            foreach ($oneTimeFees as $fee) {
                if ($fee['amount'] > 0) {
                    $totalPaid = FinancialVoucher::where('contract_id', $contractId)
                        ->where('fee_item', $fee['name'])
                        ->where('voucher_type', 'RECEIPT')
                        ->where('status', '!=', 'REVERSED')
                        ->sum('amount');
                    
                    if ($totalPaid < $fee['amount']) {
                        $unpaidItems[] = [
                            'fee_item' => $fee['name'],
                            'description' => $fee['name'],
                            'amount' => $fee['amount'],
                            'paid_amount' => $totalPaid,
                            'balance' => $fee['amount'] - $totalPaid,
                            'due_date' => $contract->start_date?->toDateString(),
                            'status' => $totalPaid > 0 ? 'PARTIAL' : 'UNPAID',
                            'source' => 'one_time_fee'
                        ];
                    }
                }
            }
            
            return $unpaidItems;
            
        } catch (\Exception $e) {
            Log::error("Failed to get unpaid fee items", [
                'contract_id' => $contractId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
    
    /**
     * Get all fee items from a contract (paid and unpaid)
     * 
     * @param int $contractId
     * @return array
     */
    public function getAllFeeItems(int $contractId): array
    {
        try {
            $contract = Contract::findOrFail($contractId);
            $allItems = [];
            
            // Get all installments
            if ($contract->installment_schedule && is_array($contract->installment_schedule)) {
                foreach ($contract->installment_schedule as $installment) {
                    $amount = (float)($installment['amount'] ?? 0);
                    $paidAmount = (float)($installment['paid_amount'] ?? 0);
                    $feeItemName = $installment['fee_item'] ?? $installment['description'] ?? 'Unknown';
                    
                    $allItems[] = [
                        'fee_item' => $feeItemName,
                        'description' => $installment['description'] ?? $feeItemName,
                        'amount' => $amount,
                        'paid_amount' => $paidAmount,
                        'balance' => $amount - $paidAmount,
                        'due_date' => $installment['due_date'] ?? null,
                        'status' => $paidAmount >= $amount ? 'PAID' : ($paidAmount > 0 ? 'PARTIAL' : 'UNPAID'),
                        'source' => 'installment_schedule'
                    ];
                }
            }
            
            return $allItems;
            
        } catch (\Exception $e) {
            Log::error("Failed to get all fee items", [
                'contract_id' => $contractId,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }
}

