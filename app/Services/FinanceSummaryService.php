<?php

namespace App\Services;

use App\Models\Contract;
use App\Models\FinanceStat;
use App\Models\FinancialVoucher;
use Carbon\Carbon;

class FinanceSummaryService
{
    public function recalculateAll(?Carbon $referenceDate = null): void
    {
        $referenceDate = $referenceDate ?? now();
        $this->recalculateForProperty(null, $referenceDate);

        $propertyIds = Contract::query()
            ->whereNotNull('property_id')
            ->distinct()
            ->pluck('property_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        foreach ($propertyIds as $propertyId) {
            $this->recalculateForProperty($propertyId, $referenceDate);
        }
    }

    public function recalculateForProperty(?int $propertyId, ?Carbon $referenceDate = null): void
    {
        $referenceDate = $referenceDate ?? now();
        $startOfMonth = $referenceDate->copy()->startOfMonth();
        $endOfMonth = $referenceDate->copy()->endOfMonth();
        $startOfYear = $referenceDate->copy()->startOfYear();
        $endOfYear = $referenceDate->copy()->endOfYear();

        // 1. Calculate Income (Realized Only)
        // Only Posted Receipts (Cash, Bank Transfer, Cleared Cheques)
        
        $incomeVouchersQuery = FinancialVoucher::query()
            ->receipts()
            ->posted();

        if ($propertyId !== null) {
            $incomeVouchersQuery->where(function ($q) use ($propertyId) {
                $q->whereHas('contract', function ($contractQuery) use ($propertyId) {
                    $contractQuery->where('property_id', $propertyId);
                })
                ->orWhere('property_name', 'like', "%{$propertyId}%"); 
            });
        }

        $monthlyIncome = (clone $incomeVouchersQuery)
            ->whereBetween('voucher_date', [$startOfMonth, $endOfMonth])
            ->sum('amount');

        $yearlyIncome = (clone $incomeVouchersQuery)
            ->whereBetween('voucher_date', [$startOfYear, $endOfYear])
            ->sum('amount');


        // 2. Calculate Expenses (Realized Only - Cash Basis)
        
        // A. Expenses from Payables (PAID status only, case insensitive)
        // Check BOTH payment_date and created_at to capture all relevant "Current Month" records
        $payablesQuery = \App\Models\Payable::query()
             ->where(function($q) {
                 $q->where('status', 'PAID')
                   ->orWhere('status', 'paid')
                   ->orWhere('status', 'Paid');
             });
        
        if ($propertyId !== null) {
            $payablesQuery->where('property_id', $propertyId);
        }

        $monthlyExpensesPayables = (clone $payablesQuery)
            ->where(function($q) use ($startOfMonth, $endOfMonth) {
                $q->whereBetween('payment_date', [$startOfMonth, $endOfMonth])
                  ->orWhereBetween('created_at', [$startOfMonth, $endOfMonth]);
            })
            ->sum('amount');

        $yearlyExpensesPayables = (clone $payablesQuery)
            ->where(function($q) use ($startOfYear, $endOfYear) {
                $q->whereBetween('payment_date', [$startOfYear, $endOfYear])
                  ->orWhereBetween('created_at', [$startOfYear, $endOfYear]);
            })
            ->sum('amount');

        // B. Expenses from FinancialVouchers (Legacy)
        $expenseVouchersQuery = FinancialVoucher::query()
            ->payments()
            ->posted();

        if ($propertyId !== null) {
            $expenseVouchersQuery->where(function ($q) use ($propertyId) {
                $q->whereHas('contract', function ($contractQuery) use ($propertyId) {
                    $contractQuery->where('property_id', $propertyId);
                });
            });
        }

        $monthlyExpensesVouchers = (clone $expenseVouchersQuery)
            ->whereBetween('voucher_date', [$startOfMonth, $endOfMonth])
            ->sum('amount');

        $yearlyExpensesVouchers = (clone $expenseVouchersQuery)
            ->whereBetween('voucher_date', [$startOfYear, $endOfYear])
            ->sum('amount');


        // Totals
        $monthlyExpenses = $monthlyExpensesPayables + $monthlyExpensesVouchers;
        $yearlyExpenses = $yearlyExpensesPayables + $yearlyExpensesVouchers;

        FinanceStat::updateOrCreate(
            ['property_id' => $propertyId],
            [
                'monthly_income' => $monthlyIncome,
                'monthly_expenses' => $monthlyExpenses,
                'yearly_income' => $yearlyIncome,
                'yearly_expenses' => $yearlyExpenses,
                'generated_at' => now()
            ]
        );
    }
}
