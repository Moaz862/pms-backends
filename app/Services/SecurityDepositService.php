<?php

namespace App\Services;

use App\Models\SecurityDeposit;
use App\Models\SecurityDepositDeduction;
use App\Models\Payable;
use App\Models\FinancialVoucher;
use App\Models\Contract;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SecurityDepositService
{
    /**
     * Create a security deposit from a receipt voucher
     */
    public function createFromReceipt(FinancialVoucher $receipt): SecurityDeposit
    {
        DB::beginTransaction();
        
        try {
            // Validate that this is a security deposit receipt
            if ($receipt->fee_item !== 'Security Deposit') {
                throw new \InvalidArgumentException('Receipt is not for a security deposit');
            }

            if ($receipt->voucher_type !== 'RECEIPT') {
                throw new \InvalidArgumentException('Receipt must be of type RECEIPT');
            }

            // Get contract information
            $contract = $receipt->contract;
            if (!$contract) {
                throw new \InvalidArgumentException('Receipt must be linked to a contract');
            }

            // Create security deposit
            $deposit = SecurityDeposit::create([
                'deposit_number' => $this->generateDepositNumber(),
                'contract_id' => $contract->id,
                'tenant_id' => $contract->tenant_id,
                'receipt_voucher_id' => $receipt->id,
                'original_amount' => $receipt->amount,
                'current_balance' => $receipt->amount,
                'total_deductions' => 0,
                'refundable_amount' => $receipt->amount,
                'status' => 'ACTIVE',
                'created_by' => auth()->id() ?? 1,
            ]);

            // Log the creation
            Log::info('Security deposit created', [
                'deposit_id' => $deposit->id,
                'deposit_number' => $deposit->deposit_number,
                'contract_id' => $contract->id,
                'amount' => $deposit->original_amount,
            ]);

            DB::commit();
            
            return $deposit;
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to create security deposit from receipt', [
                'receipt_id' => $receipt->id,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Request a deduction from security deposit
     */
    public function requestDeduction(
        SecurityDeposit $deposit,
        string $deductionType,
        float $amount,
        string $reason,
        ?int $maintenanceRequestId = null,
        ?int $relatedPayableId = null
    ): SecurityDepositDeduction {
        
        if ($deposit->status !== 'ACTIVE') {
            throw new \InvalidArgumentException('Cannot request deduction from inactive deposit');
        }

        if ($amount <= 0) {
            throw new \InvalidArgumentException('Deduction amount must be positive');
        }

        if ($amount > $deposit->current_balance) {
            throw new \InvalidArgumentException('Deduction amount exceeds current balance');
        }

        $deduction = SecurityDepositDeduction::create([
            'deposit_id' => $deposit->id,
            'deduction_number' => $this->generateDeductionNumber(),
            'deduction_type' => $deductionType,
            'amount' => $amount,
            'reason' => $reason,
            'maintenance_request_id' => $maintenanceRequestId,
            'related_payable_id' => $relatedPayableId,
            'status' => 'PENDING',
            'created_by' => auth()->id() ?? 1,
        ]);

        Log::info('Security deposit deduction requested', [
            'deposit_id' => $deposit->id,
            'deduction_id' => $deduction->id,
            'amount' => $amount,
            'type' => $deductionType,
        ]);

        return $deduction;
    }

    /**
     * Approve a deduction request
     */
    public function approveDeduction(SecurityDepositDeduction $deduction, User $approver, ?string $notes = null): void
    {
        if (!$deduction->canBeApproved()) {
            throw new \InvalidArgumentException('Deduction cannot be approved');
        }

        DB::beginTransaction();
        
        try {
            $deduction->approve($approver, $notes);
            
            Log::info('Security deposit deduction approved', [
                'deduction_id' => $deduction->id,
                'deposit_id' => $deduction->deposit_id,
                'amount' => $deduction->amount,
                'approved_by' => $approver->id,
            ]);

            DB::commit();
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to approve security deposit deduction', [
                'deduction_id' => $deduction->id,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Reject a deduction request
     */
    public function rejectDeduction(SecurityDepositDeduction $deduction, User $rejector, ?string $notes = null): void
    {
        if (!$deduction->canBeRejected()) {
            throw new \InvalidArgumentException('Deduction cannot be rejected');
        }

        $deduction->reject($rejector, $notes);
        
        Log::info('Security deposit deduction rejected', [
            'deduction_id' => $deduction->id,
            'deposit_id' => $deduction->deposit_id,
            'rejected_by' => $rejector->id,
        ]);
    }

    /**
     * Process refund for security deposit
     */
    public function processRefund(SecurityDeposit $deposit, User $processor): Payable
    {
        if (!$deposit->canBeRefunded()) {
            throw new \InvalidArgumentException('Deposit cannot be refunded');
        }

        DB::beginTransaction();
        
        try {
            // Create payable for refund
            $payable = Payable::create([
                'voucher_number' => Payable::generateVoucherNumber(),
                'receipt_number' => Payable::generateReceiptNumber(),
                'contractor_id' => $deposit->tenant_id, // Paying back to tenant
                'payment_date' => now()->toDateString(),
                'amount' => $deposit->refundable_amount,
                'payment_type' => 'CHEQUE', // Default to cheque, can be changed
                'payment_for' => 'REFUND_TO_CUSTOMER',
                'property_id' => $deposit->contract->property_id,
                'unit_id' => $deposit->contract->unit_id,
                'remarks' => "Security deposit refund for contract {$deposit->contract->contract_reference}",
                'status' => 'DRAFT',
                'created_by' => $processor->id,
            ]);

            // Update deposit status
            $deposit->update([
                'status' => 'REFUNDED',
                'refund_payable_id' => $payable->id,
                'updated_by' => $processor->id,
            ]);

            Log::info('Security deposit refund processed', [
                'deposit_id' => $deposit->id,
                'payable_id' => $payable->id,
                'refund_amount' => $deposit->refundable_amount,
                'processed_by' => $processor->id,
            ]);

            DB::commit();
            
            return $payable;
            
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to process security deposit refund', [
                'deposit_id' => $deposit->id,
                'error' => $e->getMessage()
            ]);
            throw $e;
        }
    }

    /**
     * Get security deposits with filters
     */
    public function getDeposits(array $filters = []): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $query = SecurityDeposit::with(['contract', 'tenant', 'receiptVoucher', 'refundPayable'])
            ->withCount('deductions');

        // Apply filters
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['contract_id'])) {
            $query->where('contract_id', $filters['contract_id']);
        }

        if (isset($filters['tenant_id'])) {
            $query->where('tenant_id', $filters['tenant_id']);
        }

        if (isset($filters['search'])) {
            $search = $filters['search'];
            $query->where(function($q) use ($search) {
                $q->where('deposit_number', 'like', "%{$search}%")
                  ->orWhereHas('tenant', function($subQ) use ($search) {
                      $subQ->where('name', 'like', "%{$search}%");
                  })
                  ->orWhereHas('contract', function($subQ) use ($search) {
                      $subQ->where('contract_reference', 'like', "%{$search}%");
                  });
            });
        }

        if (isset($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if (isset($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        return $query->orderBy('created_at', 'desc')
                    ->paginate($filters['per_page'] ?? 15);
    }

    /**
     * Get deduction requests with filters
     */
    public function getDeductionRequests(array $filters = []): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        $query = SecurityDepositDeduction::with(['deposit', 'maintenanceRequest', 'relatedPayable', 'approver']);

        // Apply filters
        if (isset($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['deposit_id'])) {
            $query->where('deposit_id', $filters['deposit_id']);
        }

        if (isset($filters['deduction_type'])) {
            $query->where('deduction_type', $filters['deduction_type']);
        }

        if (isset($filters['search'])) {
            $search = $filters['search'];
            $query->where(function($q) use ($search) {
                $q->where('deduction_number', 'like', "%{$search}%")
                  ->orWhere('reason', 'like', "%{$search}%")
                  ->orWhereHas('deposit', function($subQ) use ($search) {
                      $subQ->where('deposit_number', 'like', "%{$search}%");
                  });
            });
        }

        return $query->orderBy('created_at', 'desc')
                    ->paginate($filters['per_page'] ?? 15);
    }

    /**
     * Generate deposit number
     */
    private function generateDepositNumber(): string
    {
        $year = date('Y');
        $lastDeposit = SecurityDeposit::where('deposit_number', 'like', "SD-{$year}-%")
            ->orderBy('deposit_number', 'desc')
            ->first();
        
        if ($lastDeposit) {
            $lastNumber = (int) substr($lastDeposit->deposit_number, -3);
            $nextNumber = $lastNumber + 1;
        } else {
            $nextNumber = 1;
        }
        
        return "SD-{$year}-" . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Generate deduction number
     */
    private function generateDeductionNumber(): string
    {
        $year = date('Y');
        $lastDeduction = SecurityDepositDeduction::where('deduction_number', 'like', "DED-{$year}-%")
            ->orderBy('deduction_number', 'desc')
            ->first();
        
        if ($lastDeduction) {
            $lastNumber = (int) substr($lastDeduction->deduction_number, -3);
            $nextNumber = $lastNumber + 1;
        } else {
            $nextNumber = 1;
        }
        
        return "DED-{$year}-" . str_pad($nextNumber, 3, '0', STR_PAD_LEFT);
    }
}
