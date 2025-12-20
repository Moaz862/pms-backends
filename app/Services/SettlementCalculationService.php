<?php

namespace App\Services;

use App\Models\Contract;
use App\Models\FinalSettlement;
use App\Models\FinancialVoucher;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SettlementCalculationService
{
    /**
     * Calculate final settlement for a contract
     *
     * @param Contract $contract
     * @param Carbon $actualMoveOutDate
     * @param array $additionalData (optional deductions, charges, etc.)
     * @return array
     */
    public function calculateSettlement(Contract $contract, Carbon $actualMoveOutDate, array $additionalData = []): array
    {
        $leaseStartDate = Carbon::parse($contract->start_date);
        $leaseEndDate = Carbon::parse($contract->end_date);
        
        // Determine settlement type
        $settlementType = $this->determineSettlementType($actualMoveOutDate, $leaseEndDate);
        
        // Get contract financial details
        $monthlyRent = (float) $contract->rent_amount;
        $totalContractRent = $this->calculateTotalContractRent($contract);
        $securityDeposit = (float) ($contract->security_deposit ?? 0);
        
        // Calculate rent paid (from financial vouchers)
        $rentPaid = $this->calculateRentPaid($contract);
        
        // Calculate days occupied
        $daysOccupied = $this->calculateDaysBetween($leaseStartDate, $actualMoveOutDate);
        
        // Initialize result array
        $result = [
            'settlement_type' => $settlementType,
            'monthly_rent' => $monthlyRent,
            'total_contract_rent' => $totalContractRent,
            'rent_paid' => $rentPaid,
            'security_deposit_held' => $securityDeposit,
            'days_occupied' => $daysOccupied,
        ];
        
        // Handle different settlement types
        switch ($settlementType) {
            case 'EARLY_TERMINATION':
                $result = array_merge($result, $this->calculateEarlyTermination(
                    $leaseStartDate,
                    $leaseEndDate,
                    $actualMoveOutDate,
                    $monthlyRent,
                    $rentPaid,
                    $additionalData
                ));
                break;
                
            case 'OVERSTAY':
                $result = array_merge($result, $this->calculateOverstay(
                    $leaseStartDate,
                    $leaseEndDate,
                    $actualMoveOutDate,
                    $monthlyRent,
                    $rentPaid,
                    $additionalData
                ));
                break;
                
            case 'NORMAL':
            default:
                $result = array_merge($result, $this->calculateNormalExit(
                    $leaseStartDate,
                    $leaseEndDate,
                    $monthlyRent,
                    $rentPaid
                ));
                break;
        }
        
        // Add additional charges and deductions
        $result = $this->applyAdditionalCharges($result, $additionalData);
        
        // Calculate final settlement
        $result = $this->calculateFinalBalance($result);
        
        return $result;
    }

    /**
     * Determine settlement type based on move-out date
     */
    private function determineSettlementType(Carbon $actualMoveOut, Carbon $leaseEnd): string
    {
        if ($actualMoveOut->lt($leaseEnd)) {
            return 'EARLY_TERMINATION';
        } elseif ($actualMoveOut->gt($leaseEnd)) {
            return 'OVERSTAY';
        }
        return 'NORMAL';
    }

    /**
     * Calculate total contract rent
     */
    private function calculateTotalContractRent(Contract $contract): float
    {
        $startDate = Carbon::parse($contract->start_date);
        $endDate = Carbon::parse($contract->end_date);
        $monthlyRent = (float) $contract->rent_amount;
        
        $months = $startDate->diffInMonths($endDate);
        
        return $monthlyRent * $months;
    }

    /**
     * Calculate total rent paid from financial vouchers
     */
    private function calculateRentPaid(Contract $contract): float
    {
        // Get all approved/posted receipt vouchers for this contract
        $totalPaid = FinancialVoucher::where('contract_id', $contract->id)
            ->where('voucher_type', 'RECEIPT')
            ->whereIn('approval_status', ['APPROVED'])
            ->whereIn('status', ['POSTED', 'PAID'])
            ->sum('amount');

        if ($totalPaid <= 0 && !empty($contract->total_rent_paid)) {
            return (float) $contract->total_rent_paid;
        }

        return (float) $totalPaid;
    }

    /**
     * Calculate days between two dates
     */
    private function calculateDaysBetween(Carbon $start, Carbon $end): int
    {
        return $start->diffInDays($end);
    }

    /**
     * Calculate inclusive days between two dates (used for rent calculations)
     */
    private function calculateInclusiveDays(Carbon $start, Carbon $end): int
    {
        return max(1, $start->diffInDays($end) + 1);
    }

    /**
     * Calculate daily rent (using 30-day month convention for UAE/GCC)
     */
    private function calculateDailyRent(float $monthlyRent): float
    {
        $annualRent = $monthlyRent * 12;
        return $annualRent / 365;
    }

    /**
     * Calculate pro-rated rent for partial month
     */
    private function calculateProratedRent(Carbon $startDate, Carbon $endDate, float $monthlyRent): float
    {
        $days = $this->calculateInclusiveDays($startDate, $endDate);
        $dailyRent = $this->calculateDailyRent($monthlyRent);

        return round($dailyRent * $days, 2);
    }

    /**
     * Calculate early termination scenario
     */
    private function calculateEarlyTermination(
        Carbon $leaseStart,
        Carbon $leaseEnd,
        Carbon $actualMoveOut,
        float $monthlyRent,
        float $rentPaid,
        array $additionalData
    ): array {
        // Calculate days early
        $daysEarly = $this->calculateDaysBetween($actualMoveOut, $leaseEnd);
        
        // Calculate rent due up to move-out date
        $grossRentDue = $this->calculateProratedRent($leaseStart, $actualMoveOut, $monthlyRent);
        
        // Calculate prepaid rent (rent paid beyond move-out date)
        $prepaidRent = max(0, $rentPaid - $grossRentDue);
        $rentDue = max(0, $grossRentDue - $rentPaid);
        
        // Calculate early termination penalty (in months of rent)
        $penaltyMonths = (int) ($additionalData['early_termination_months'] ?? 1);
        $earlyTerminationPenalty = $monthlyRent * $penaltyMonths;
        
        return [
            'days_early' => $daysEarly,
            'rent_due' => $rentDue,
            'prorated_rent' => $grossRentDue,
            'prepaid_rent' => $prepaidRent,
            'early_termination_penalty' => $earlyTerminationPenalty,
            'early_termination_months' => $penaltyMonths,
            'days_overstay' => 0,
            'overstay_charges' => 0,
            'overstay_daily_rate' => null,
        ];
    }

    /**
     * Calculate overstay scenario
     */
    private function calculateOverstay(
        Carbon $leaseStart,
        Carbon $leaseEnd,
        Carbon $actualMoveOut,
        float $monthlyRent,
        float $rentPaid,
        array $additionalData
    ): array {
        // Calculate days overstay
        $daysOverstay = $this->calculateDaysBetween($leaseEnd, $actualMoveOut);
        
        // Rent due is the full contract rent (up to lease end)
        $grossRentDue = $this->calculateProratedRent($leaseStart, $leaseEnd, $monthlyRent);
        $rentDue = max(0, $grossRentDue - $rentPaid);
        
        // Calculate overstay daily rate (default to 1.5x normal rate)
        $normalDailyRate = $this->calculateDailyRent($monthlyRent);
        $overstayDailyRate = $additionalData['overstay_daily_rate'] 
            ?? ($normalDailyRate * 1.5);
        
        // Calculate overstay charges
        $overstayCharges = round($overstayDailyRate * $daysOverstay, 2);
        
        return [
            'days_early' => 0,
            'rent_due' => $rentDue,
            'prorated_rent' => $grossRentDue,
            'prepaid_rent' => 0,
            'early_termination_penalty' => 0,
            'early_termination_months' => 0,
            'days_overstay' => $daysOverstay,
            'overstay_charges' => $overstayCharges,
            'overstay_daily_rate' => $overstayDailyRate,
        ];
    }

    /**
     * Calculate normal exit scenario (tenant leaves on lease end date)
     */
    private function calculateNormalExit(
        Carbon $leaseStart,
        Carbon $leaseEnd,
        float $monthlyRent,
        float $rentPaid
    ): array {
        // Rent due is the full contract rent
        $grossRentDue = $this->calculateProratedRent($leaseStart, $leaseEnd, $monthlyRent);
        
        // Calculate prepaid rent if any
        $prepaidRent = max(0, $rentPaid - $grossRentDue);
        $rentDue = max(0, $grossRentDue - $rentPaid);
        
        return [
            'days_early' => 0,
            'rent_due' => $rentDue,
            'prorated_rent' => $grossRentDue,
            'prepaid_rent' => $prepaidRent,
            'early_termination_penalty' => 0,
            'early_termination_months' => 0,
            'days_overstay' => 0,
            'overstay_charges' => 0,
            'overstay_daily_rate' => null,
        ];
    }

    /**
     * Apply additional charges and deductions
     */
    private function applyAdditionalCharges(array $result, array $additionalData): array
    {
        // Security deposit deductions
        $result['damage_deductions'] = (float) ($additionalData['damage_deductions'] ?? 0);
        $result['cleaning_charges'] = (float) ($additionalData['cleaning_charges'] ?? 0);
        $result['inspection_deductions'] = (float) ($additionalData['inspection_deductions'] ?? 0);
        $result['other_deductions'] = (float) ($additionalData['other_deductions'] ?? 0);
        
        // Other charges
        $result['utility_charges'] = (float) ($additionalData['utility_charges'] ?? 0);
        $result['maintenance_charges'] = (float) ($additionalData['maintenance_charges'] ?? 0);
        $result['bounced_cheque_penalties'] = (float) ($additionalData['bounced_cheque_penalties'] ?? 0);
        $result['late_payment_penalties'] = (float) ($additionalData['late_payment_penalties'] ?? 0);
        $result['other_charges'] = (float) ($additionalData['other_charges'] ?? 0);
        
        // Notes
        $result['deduction_notes'] = $additionalData['deduction_notes'] ?? '';
        $result['other_charges_notes'] = $additionalData['other_charges_notes'] ?? '';
        $result['calculation_notes'] = $additionalData['calculation_notes'] ?? '';
        $result['internal_notes'] = $additionalData['internal_notes'] ?? '';
        
        return $result;
    }

    /**
     * Calculate final balance and determine refund/balance due
     */
    private function calculateFinalBalance(array $result): array
    {
        // Calculate total deductions from security deposit
        $totalDeductions = 
            $result['damage_deductions'] +
            $result['cleaning_charges'] +
            $result['inspection_deductions'] +
            $result['other_deductions'];
        
        // Calculate total charges (what tenant owes)
        $unpaidRent = $result['rent_due'];
        
        $totalCharges = 
            $unpaidRent +
            $result['early_termination_penalty'] +
            $result['overstay_charges'] +
            $result['utility_charges'] +
            $result['maintenance_charges'] +
            $result['bounced_cheque_penalties'] +
            $result['late_payment_penalties'] +
            $result['other_charges'];
        
        // Calculate total credits (what we owe tenant)
        $totalCredits = 
            $result['prepaid_rent'] +
            $result['security_deposit_held'];
        
        // Deduct charges from security deposit first
        $remainingDeposit = $result['security_deposit_held'] - $totalDeductions;
        
        // Then apply remaining deposit to outstanding charges
        $chargesAfterDeposit = $totalCharges - max(0, $remainingDeposit);
        
        // Calculate net amount
        // Positive = tenant owes us
        // Negative = we owe tenant (refund)
        $netAmount = $chargesAfterDeposit - $result['prepaid_rent'];
        
        // Calculate security deposit refund
        $securityDepositRefund = max(0, $remainingDeposit - $totalCharges);
        if ($result['prepaid_rent'] > 0 && $netAmount < 0) {
            // If there's prepaid rent and net is negative, add to refund
            $securityDepositRefund += abs($netAmount);
        }
        
        // Determine payment status
        if (abs($netAmount) < 1) {
            $paymentStatus = 'SETTLED';
        } elseif ($netAmount < 0) {
            $paymentStatus = 'REFUND_DUE';
        } else {
            $paymentStatus = 'BALANCE_DUE';
        }
        
        $result['total_deductions'] = round($totalDeductions, 2);
        $result['total_charges'] = round($totalCharges, 2);
        $result['total_credits'] = round($totalCredits, 2);
        $result['net_amount'] = round($netAmount, 2);
        $result['security_deposit_refund'] = round($securityDepositRefund, 2);
        $result['payment_status'] = $paymentStatus;
        
        return $result;
    }

    /**
     * Create or update final settlement record
     */
    public function saveSettlement(Contract $contract, array $calculationResult, ?int $userId = null): FinalSettlement
    {
        $settlementData = [
            'contract_id' => $contract->id,
            'contract_reference' => $contract->contract_id,
            'tenant_contact_id' => $contract->tenant_id,
            'tenant_name' => $contract->tenant->name ?? $contract->tenant_name ?? 'Unknown',
            'property_id' => $contract->property_id,
            'property_name' => $contract->property->name ?? null,
            'unit_id' => $contract->unit_id,
            'unit_number' => $contract->unit->unit_number ?? null,
            'lease_start_date' => $contract->start_date,
            'lease_end_date' => $contract->end_date,
            'created_by' => $userId,
            'status' => 'CALCULATED',
        ];
        
        $settlementData = array_merge($settlementData, $calculationResult);
        
        // Check if settlement already exists for this contract
        $settlement = FinalSettlement::where('contract_id', $contract->id)
            ->where('status', 'DRAFT')
            ->first();
        
        if ($settlement) {
            $settlement->update($settlementData);
        } else {
            $settlement = FinalSettlement::create($settlementData);
        }
        
        return $settlement;
    }
}

