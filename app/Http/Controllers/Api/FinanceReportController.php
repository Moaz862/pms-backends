<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\FinancialVoucher;
use App\Models\Payable;
use App\Models\Contract;
use App\Models\Property;
use App\Models\Cheque;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Dompdf\Options;

class FinanceReportController extends Controller
{
    /**
     * Helper method to apply branch filtering to queries
     */
    private function applyBranchFilter($query, Request $request, $branchColumn = 'branch_id')
    {
        $user = auth()->user();
        
        // If specific branch_id is requested, use it (if user has access)
        if ($request->has('branch_id')) {
            $branchId = $request->branch_id;
            if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                if (!$user->hasAccessToBranch($branchId)) {
                    $query->whereRaw('1 = 0');
                    return $query;
                }
            }
            $query->where($branchColumn, $branchId);
            return $query;
        }
        
        // Otherwise, filter by user's accessible branches
        if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
            $accessibleBranchIds = $user->getAccessibleBranchIds();
            if (empty($accessibleBranchIds)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn($branchColumn, $accessibleBranchIds);
            }
        }
        
        return $query;
    }
    /**
     * 1. Monthly Income Statement
     * Shows fee items and income sources
     */
    public function monthlyIncomeStatement(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = $request->input('end_date', Carbon::now()->endOfMonth()->toDateString());
        $propertyId = $request->input('property_id');

        // Get income from Receipts (Financial Vouchers of type RECEIPT)
        $incomeQuery = FinancialVoucher::with(['contact', 'contract.tenant', 'contract.property', 'branch'])
            ->where('voucher_type', 'RECEIPT')
            ->whereBetween('voucher_date', [$startDate, $endDate]);
        
        // Apply branch filtering
        $this->applyBranchFilter($incomeQuery, $request);
        
        if ($propertyId) {
            $incomeQuery->whereHas('contract', function($q) use ($propertyId) {
                $q->where('property_id', $propertyId);
            });
        }

        // Group by fee_item or payment_category - use chunking for large datasets
        $incomeData = [];
        $incomeQuery->chunk(500, function($chunk) use (&$incomeData) {
            foreach ($chunk as $item) {
                $category = $item->fee_item ?? $item->payment_category ?? 'Other Income';
                if (!isset($incomeData[$category])) {
                    $incomeData[$category] = ['amount' => 0, 'count' => 0];
                }
                $incomeData[$category]['amount'] += $item->amount;
                $incomeData[$category]['count']++;
            }
        });
        
        $income = collect($incomeData)->map(function($data, $category) {
            return [
                'category' => $category,
                'amount' => $data['amount'],
                'count' => $data['count']
            ];
        })->values();

        return response()->json([
            'success' => true,
            'data' => $income,
            'period' => ['start' => $startDate, 'end' => $endDate],
            'total_income' => $income->sum('amount')
        ]);
    }

    /**
     * 2. Monthly Payable Statement
     * Shows payable list
     */
    public function monthlyPayableStatement(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = $request->input('end_date', Carbon::now()->endOfMonth()->toDateString());
        $propertyId = $request->input('property_id');
        $status = $request->input('status'); // Optional status filter

        $query = Payable::with(['contractor', 'property', 'unit', 'branch'])
            ->whereBetween('payment_date', [$startDate, $endDate]);

        // Apply branch filtering
        $this->applyBranchFilter($query, $request);

        if ($propertyId) {
            $query->where('property_id', $propertyId);
        }

        if ($status) {
            $query->where('status', $status);
        }

        // Use pagination instead of loading all records
        $perPage = min($request->input('per_page', 50), 200); // Max 200 per page
        $payables = $query->orderBy('payment_date', 'desc')->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $payables->items(),
            'pagination' => [
                'current_page' => $payables->currentPage(),
                'last_page' => $payables->lastPage(),
                'per_page' => $payables->perPage(),
                'total' => $payables->total(),
            ],
            'period' => ['start' => $startDate, 'end' => $endDate],
            'total_amount' => $payables->sum('amount')
        ]);
    }

    /**
     * 3. Rent Collection Report
     * Tracks rent payments received vs expected
     */
    public function rentCollectionReport(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = $request->input('end_date', Carbon::now()->endOfMonth()->toDateString());
        $propertyId = $request->input('property_id');

        // Calculate Expected Rent from Active Contracts
        // Logic: Find installments due in this period
        // This is an approximation based on contract rent_amount / 12 for monthly, 
        // or strictly checking installment_schedule if available (assuming array).
        // For robustness, we will check 'cheques' due in this period appearing in Contracts.
        
        $expectedQuery = Contract::active()->with('cheques');

        if ($propertyId) {
            $expectedQuery->where('property_id', $propertyId);
        }

        // Use chunking to process contracts in batches
        $expectedAmount = 0;
        $collectedAmount = 0;
        $pendingAmount = 0;

        $expectedQuery->chunk(200, function($contracts) use (&$expectedAmount, &$collectedAmount, &$pendingAmount, $startDate, $endDate) {
            foreach ($contracts as $contract) {
                // Check cheques due in this period
                $dueCheques = $contract->cheques->filter(function($cheque) use ($startDate, $endDate) {
                    return $cheque->due_date >= $startDate && $cheque->due_date <= $endDate;
                });

                foreach ($dueCheques as $cheque) {
                    $expectedAmount += $cheque->amount;
                    if ($cheque->status === 'cleared') {
                        $collectedAmount += $cheque->amount;
                    } else {
                        $pendingAmount += $cheque->amount;
                    }
                }
            }
        });

        $collectionRate = $expectedAmount > 0 ? ($collectedAmount / $expectedAmount) * 100 : 0;

        return response()->json([
            'success' => true,
            'data' => [
                'expected_amount' => $expectedAmount,
                'collected_amount' => $collectedAmount,
                'pending_amount' => $pendingAmount,
                'collection_rate' => round($collectionRate, 2)
            ],
            'period' => ['start' => $startDate, 'end' => $endDate]
        ]);
    }

    /**
     * 4. Late Fee Summary
     * Summarizes penalty income
     */
    public function lateFeeSummary(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfYear()->toDateString());
        $endDate = $request->input('end_date', Carbon::now()->endOfYear()->toDateString());
        $propertyId = $request->input('property_id');

        // Look for Vouchers with 'Late Fee' or 'Penalty' in fee_item
        // Also checks Cheques with status 'bounced' (potentially carrying a penalty, 
        // though usually the penalty is a separate voucher).
        
        $query = FinancialVoucher::where('voucher_type', 'RECEIPT')
            ->whereBetween('voucher_date', [$startDate, $endDate])
            ->where(function($q) {
                $q->where('fee_item', 'like', '%Late Fee%')
                  ->orWhere('fee_item', 'like', '%Penalty%')
                  ->orWhere('payment_category', 'like', '%Penalty%');
            });

        if ($propertyId) {
            $query->whereHas('contract', function($q) use ($propertyId) {
                $q->where('property_id', $propertyId);
            });
        }

        // Use chunking for large datasets
        $totalAssessed = 0;
        $totalCollected = 0;
        $count = 0;
        $lateFeesData = [];
        
        $query->chunk(500, function($chunk) use (&$totalAssessed, &$totalCollected, &$count, &$lateFeesData) {
            foreach ($chunk as $fee) {
                $totalAssessed += $fee->amount;
                if ($fee->status === 'POSTED') {
                    $totalCollected += $fee->amount;
                }
                $count++;
                $lateFeesData[] = $fee;
            }
        });

        return response()->json([
            'success' => true,
            'data' => $lateFeesData,
            'summary' => [
                'total_assessed' => $totalAssessed,
                'total_collected' => $totalCollected,
                'count' => $count
            ],
            'period' => ['start' => $startDate, 'end' => $endDate]
        ]);
    }

    /**
     * 5. Profit & Loss (Asset Level)
     * Total Income - Operating Expenses = Net Profit
     */
    public function profitAndLoss(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfYear()->toDateString());
        $endDate = $request->input('end_date', Carbon::now()->endOfYear()->toDateString());
        $branchId = $request->input('branch_id');

        // Get revenue accounts (4000-4999)
        $revenueAccounts = \App\Models\ChartOfAccount::where('account_code', '>=', '4000')
            ->where('account_code', '<', '5000')
            ->where('is_active', true)
            ->orderBy('account_code')
            ->get();

        // Get expense accounts (5000-5999) - TRUE expenses only
        $expenseAccounts = \App\Models\ChartOfAccount::where('account_code', '>=', '5000')
            ->where('account_code', '<', '6000')
            ->where('is_active', true)
            ->orderBy('account_code')
            ->get();

        // Get owner payable accounts (2030-2039) - NOT expenses
        $ownerPayableAccounts = \App\Models\ChartOfAccount::where('account_code', '>=', '2030')
            ->where('account_code', '<', '2040')
            ->where('is_active', true)
            ->orderBy('account_code')
            ->get();

        // Calculate Revenue (Credits to revenue accounts)
        $revenueData = [];
        $totalRevenue = 0;
        foreach ($revenueAccounts as $account) {
            $credits = JournalEntryLine::where('account_id', $account->id)
                ->where('credit_amount', '>', 0)
                ->whereHas('journalEntry', function ($q) use ($startDate, $endDate, $branchId) {
                    $q->where('is_posted', true)
                      ->whereBetween('entry_date', [$startDate, $endDate]);
                    if ($branchId && $branchId !== 'all') {
                        $q->where('branch_id', $branchId);
                    }
                })
                ->sum('credit_amount');

            if ($credits > 0) {
                $revenueData[] = [
                    'account_code' => $account->account_code,
                    'account_name' => $account->account_name,
                    'amount' => floatval(round($credits, 2))
                ];
                $totalRevenue += $credits;
            }
        }

        // Calculate Expenses (Debits to expense accounts)
        $expenseData = [];
        $totalExpenses = 0;
        foreach ($expenseAccounts as $account) {
            $debits = JournalEntryLine::where('account_id', $account->id)
                ->where('debit_amount', '>', 0)
                ->whereHas('journalEntry', function ($q) use ($startDate, $endDate, $branchId) {
                    $q->where('is_posted', true)
                      ->whereBetween('entry_date', [$startDate, $endDate]);
                    if ($branchId && $branchId !== 'all') {
                        $q->where('branch_id', $branchId);
                    }
                })
                ->sum('debit_amount');

            if ($debits > 0) {
                $expenseData[] = [
                    'account_code' => $account->account_code,
                    'account_name' => $account->account_name,
                    'amount' => floatval(round($debits, 2))
                ];
                $totalExpenses += $debits;
            }
        }

        // Calculate Owner Settlements (Credits to 2030-2039) - NOT included in expenses
        $ownerSettlementData = [];
        $totalOwnerSettlements = 0;
        foreach ($ownerPayableAccounts as $account) {
            $credits = JournalEntryLine::where('account_id', $account->id)
                ->where('credit_amount', '>', 0)
                ->whereHas('journalEntry', function ($q) use ($startDate, $endDate, $branchId) {
                    $q->where('is_posted', true)
                      ->whereBetween('entry_date', [$startDate, $endDate]);
                    if ($branchId && $branchId !== 'all') {
                        $q->where('branch_id', $branchId);
                    }
                })
                ->sum('credit_amount');

            if ($credits > 0) {
                $ownerSettlementData[] = [
                    'account_code' => $account->account_code,
                    'account_name' => $account->account_name,
                    'amount' => floatval(round($credits, 2))
                ];
                $totalOwnerSettlements += $credits;
            }
        }

        $netProfit = $totalRevenue - $totalExpenses;
        $profitMargin = $totalRevenue > 0 ? (($netProfit) / $totalRevenue) * 100 : 0;

        return response()->json([
            'success' => true,
            'data' => [
                'revenue' => $revenueData,
                'expenses' => $expenseData,
                'owner_settlements' => $ownerSettlementData,
                'total_revenue' => floatval(round($totalRevenue, 2)),
                'total_expenses' => floatval(round($totalExpenses, 2)),
                'total_owner_settlements' => floatval(round($totalOwnerSettlements, 2)),
                'net_profit' => floatval(round($netProfit, 2)),
                'profit_margin' => round($profitMargin, 2),
                'period' => ['start' => $startDate, 'end' => $endDate],
                'note' => 'Owner settlements (2030-2039) are NOT included in expenses or net profit calculation'
            ],
            'period' => ['start' => $startDate, 'end' => $endDate]
        ]);
    }

    /**
     * 6. Cash Flow Summary (MTD/YTD)
     * Monitor Liquidity
     */
    public function cashFlowSummary(Request $request)
    {
        $propertyId = $request->input('property_id');
        
        $mtdStart = Carbon::now()->startOfMonth();
        $mtdEnd = Carbon::now()->endOfMonth();
        
        $ytdStart = Carbon::now()->startOfYear();
        $ytdEnd = Carbon::now()->endOfYear();

        // Helper to calc flow
        $calcFlow = function($start, $end) use ($propertyId) {
            $inflowQ = FinancialVoucher::where('voucher_type', 'RECEIPT')
                ->where('status', 'POSTED') // Realized cash
                ->whereBetween('voucher_date', [$start, $end]);
            if ($propertyId) $inflowQ->whereHas('contract', fn($q) => $q->where('property_id', $propertyId));
            
            $outflowQ = Payable::where('status', 'PAID') // Realized expense
                ->whereBetween('payment_date', [$start, $end]);
            if ($propertyId) $outflowQ->where('property_id', $propertyId);

            return [
                'inflow' => $inflowQ->sum('amount'),
                'outflow' => $outflowQ->sum('amount')
            ];
        };

        $mtd = $calcFlow($mtdStart, $mtdEnd);
        $ytd = $calcFlow($ytdStart, $ytdEnd);

        return response()->json([
            'success' => true,
            'data' => [
                'mtd' => [
                    'opening_balance' => 0, // Requires ledger logic, simplified for now
                    'inflow' => $mtd['inflow'],
                    'outflow' => $mtd['outflow'],
                    'net_cash' => $mtd['inflow'] - $mtd['outflow']
                ],
                'ytd' => [
                    'inflow' => $ytd['inflow'],
                    'outflow' => $ytd['outflow'],
                    'net_cash' => $ytd['inflow'] - $ytd['outflow']
                ]
            ]
        ]);
    }

    /**
     * 7. Profit & Loss by Property
     * Net income per asset
     */
    public function profitAndLossByProperty(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfYear()->toDateString());
        $endDate = $request->input('end_date', Carbon::now()->endOfYear()->toDateString());

        $properties = Property::all();
        $reportData = [];

        foreach ($properties as $property) {
            // Income
            $income = FinancialVoucher::where('voucher_type', 'RECEIPT')
                ->whereBetween('voucher_date', [$startDate, $endDate])
                ->whereHas('contract', fn($q) => $q->where('property_id', $property->id))
                ->sum('amount');

            // Expenses
            $expenses = Payable::whereBetween('payment_date', [$startDate, $endDate])
                ->where('property_id', $property->id)
                ->sum('amount');

            $reportData[] = [
                'property_id' => $property->id,
                'property_name' => $property->name,
                'total_income' => $income,
                'total_expenses' => $expenses,
                'net_profit' => $income - $expenses
            ];
        }

        return response()->json([
            'success' => true,
            'data' => $reportData,
            'period' => ['start' => $startDate, 'end' => $endDate]
        ]);
    }

    /**
     * 8. Balance Sheet
     * Assets = Liabilities + Equity
     */
    public function balanceSheet(Request $request)
    {
        $asOfDate = $request->input('as_of_date', Carbon::now()->toDateString());
        
        // Get all COA accounts with their balances
        // Use chunking for large account lists
        $assets = [];
        $liabilities = [];
        $equity = [];
        
        \App\Models\ChartOfAccount::where('is_active', true)
            ->orderBy('account_code')
            ->chunk(500, function ($accounts) use (&$assets, &$liabilities, &$equity, $asOfDate) {
                foreach ($accounts as $account) {
                    // Calculate balance from journal entry lines
                    $debits = JournalEntryLine::where('account_id', $account->id)
                        ->whereHas('journalEntry', function ($q) use ($asOfDate) {
                            $q->where('entry_date', '<=', $asOfDate)->where('is_posted', true);
                        })
                        ->sum('debit_amount');
                    $credits = JournalEntryLine::where('account_id', $account->id)
                        ->whereHas('journalEntry', function ($q) use ($asOfDate) {
                            $q->where('entry_date', '<=', $asOfDate)->where('is_posted', true);
                        })
                        ->sum('credit_amount');

                    // For assets/expenses: balance = debits - credits
                    // For liabilities/equity/revenue: balance = credits - debits
                    $balance = 0;
                    if (in_array($account->account_type, ['asset', 'expense'])) {
                        $balance = $debits - $credits;
                    } else {
                        $balance = $credits - $debits;
                    }

                    // Also add balances from receipts and payables
                    if ($account->account_code === '1010') { // Bank Account
                        $receipts = FinancialVoucher::where('voucher_type', 'RECEIPT')
                            ->where('status', 'POSTED')
                            ->where('voucher_date', '<=', $asOfDate)
                            ->sum('amount');
                        $payments = Payable::where('status', 'PAID')
                            ->where('payment_date', '<=', $asOfDate)
                            ->sum('amount');
                        $balance += $receipts - $payments;
                    }

                    if ($account->account_code === '1020') { // Accounts Receivable
                        // Outstanding cheques not yet cleared
                        $balance += Cheque::whereIn('status', ['new', 'submitted'])
                            ->where('created_at', '<=', $asOfDate)
                            ->sum('amount');
                    }

                    if ($account->account_code === '2015') { // Security Deposits Payable
                        // Security deposits from active contracts
                        $balance += Contract::active()
                            ->where('created_at', '<=', $asOfDate)
                            ->sum('security_deposit');
                    }

                    $item = [
                        'account_code' => $account->account_code,
                        'account_name' => $account->account_name,
                        'balance' => $balance
                    ];

                    switch ($account->account_type) {
                        case 'asset':
                            $assets[] = $item;
                            break;
                        case 'liability':
                            $liabilities[] = $item;
                            break;
                        case 'equity':
                            $equity[] = $item;
                            break;
                    }
                }
            });
        
        // Calculate retained earnings (Revenue - Expenses)
        $totalRevenue = FinancialVoucher::where('voucher_type', 'RECEIPT')
            ->where('voucher_date', '<=', $asOfDate)
            ->sum('amount');
        $totalExpenses = Payable::where('payment_date', '<=', $asOfDate)->sum('amount');
        $retainedEarnings = $totalRevenue - $totalExpenses;
        
        // Add retained earnings to equity
        $equity[] = [
            'account_code' => '3020',
            'account_name' => 'Retained Earnings (Calculated)',
            'balance' => $retainedEarnings
        ];
        
        $totalAssets = array_sum(array_column($assets, 'balance'));
        $totalLiabilities = array_sum(array_column($liabilities, 'balance'));
        $totalEquity = array_sum(array_column($equity, 'balance'));
        
        return response()->json([
            'success' => true,
            'data' => [
                'assets' => $assets,
                'liabilities' => $liabilities,
                'equity' => $equity,
                'totals' => [
                    'total_assets' => $totalAssets,
                    'total_liabilities' => $totalLiabilities,
                    'total_equity' => $totalEquity,
                    'liabilities_plus_equity' => $totalLiabilities + $totalEquity,
                    'is_balanced' => abs($totalAssets - ($totalLiabilities + $totalEquity)) < 0.01
                ]
            ],
            'as_of_date' => $asOfDate
        ]);
    }

    /**
     * 9. Trial Balance
     * Lists all accounts with debit and credit balances
     * Groups by account type and highlights owner payable accounts (2030+)
     */
    public function trialBalance(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = $request->input('end_date', Carbon::now()->toDateString());
        $branchId = $request->input('branch_id');
        
        $accountsQuery = \App\Models\ChartOfAccount::where('is_active', true);
        
        // Apply branch filtering
        if ($branchId && $branchId !== 'all') {
            $accountsQuery->where('branch_id', $branchId);
        }
        
        // Group accounts by type
        $groupedAccounts = [
            'asset' => [],
            'liability' => [],
            'equity' => [],
            'revenue' => [],
            'expense' => [],
            'owner_payable' => [] // Special group for 2030+ accounts
        ];
        
        $totalDebits = 0;
        $totalCredits = 0;
        $parentAccountBalances = []; // To compute parent account balances
        
        $accountsQuery->orderBy('account_code')->chunk(500, function ($accounts) use (&$groupedAccounts, &$totalDebits, &$totalCredits, &$parentAccountBalances, $startDate, $endDate) {
            foreach ($accounts as $account) {
                // Get opening balance (before start date)
                $openingDebits = JournalEntryLine::where('account_id', $account->id)
                    ->whereHas('journalEntry', function ($q) use ($startDate) {
                        $q->where('entry_date', '<', $startDate)->where('is_posted', true);
                    })
                    ->sum('debit_amount');

                $openingCredits = JournalEntryLine::where('account_id', $account->id)
                    ->whereHas('journalEntry', function ($q) use ($startDate) {
                        $q->where('entry_date', '<', $startDate)->where('is_posted', true);
                    })
                    ->sum('credit_amount');

                // Get period transactions
                $periodDebits = JournalEntryLine::where('account_id', $account->id)
                    ->whereHas('journalEntry', function ($q) use ($startDate, $endDate) {
                        $q->whereBetween('entry_date', [$startDate, $endDate])->where('is_posted', true);
                    })
                    ->sum('debit_amount');

                $periodCredits = JournalEntryLine::where('account_id', $account->id)
                    ->whereHas('journalEntry', function ($q) use ($startDate, $endDate) {
                        $q->whereBetween('entry_date', [$startDate, $endDate])->where('is_posted', true);
                    })
                    ->sum('credit_amount');

                // Calculate opening balance based on account type
                $openingBalance = 0;
                if (in_array($account->account_type, ['asset', 'expense'])) {
                    $openingBalance = $openingDebits - $openingCredits;
                } else {
                    $openingBalance = $openingCredits - $openingDebits;
                }

                // Calculate closing balance
                $totalDebitsForAccount = $openingDebits + $periodDebits;
                $totalCreditsForAccount = $openingCredits + $periodCredits;

                if (in_array($account->account_type, ['asset', 'expense'])) {
                    $closingBalance = $totalDebitsForAccount - $totalCreditsForAccount;
                } else {
                    $closingBalance = $totalCreditsForAccount - $totalDebitsForAccount;
                }

                // For trial balance, show debit or credit column
                $debitBalance = 0;
                $creditBalance = 0;

                if ($closingBalance > 0) {
                    if (in_array($account->account_type, ['asset', 'expense'])) {
                        $debitBalance = $closingBalance;
                    } else {
                        $creditBalance = $closingBalance;
                    }
                } elseif ($closingBalance < 0) {
                    if (in_array($account->account_type, ['asset', 'expense'])) {
                        $creditBalance = abs($closingBalance);
                    } else {
                        $debitBalance = abs($closingBalance);
                    }
                }

                // Check if this is an owner payable account (2030-2039)
                $isOwnerPayout = $account->account_code >= '2030' && $account->account_code < '2040';
                
                // Determine parent account code (first 4 digits for grouping)
                $parentCode = substr($account->account_code, 0, 4);
                if (!isset($parentAccountBalances[$parentCode])) {
                    $parentAccountBalances[$parentCode] = 0;
                }
                $parentAccountBalances[$parentCode] += $closingBalance;

                // Only include accounts with activity
                if ($periodDebits > 0 || $periodCredits > 0 || abs($openingBalance) > 0.01) {
                    $accountData = [
                        'account_code' => $account->account_code,
                        'account_name' => $account->account_name,
                        'account_type' => $account->account_type,
                        'parent_account_id' => $account->parent_account_id,
                        'level' => $account->level ?? 1,
                        'opening_balance' => floatval(round($openingBalance, 2)),
                        'debit' => floatval(round($periodDebits, 2)),
                        'credit' => floatval(round($periodCredits, 2)),
                        'closing_balance' => floatval(round($closingBalance, 2)),
                        'debit_balance' => floatval(round($debitBalance, 2)),
                        'credit_balance' => floatval(round($creditBalance, 2)),
                        'is_owner_payout' => $isOwnerPayout
                    ];

                    // Group by account type, with special handling for owner payables
                    if ($isOwnerPayout) {
                        $groupedAccounts['owner_payable'][] = $accountData;
                    } else {
                        $type = strtolower($account->account_type ?? 'asset');
                        if (!isset($groupedAccounts[$type])) {
                            $groupedAccounts[$type] = [];
                        }
                        $groupedAccounts[$type][] = $accountData;
                    }

                    $totalDebits += $debitBalance;
                    $totalCredits += $creditBalance;
                }
            }
        });
        
        // Calculate group totals
        $groupTotals = [];
        foreach ($groupedAccounts as $type => $accounts) {
            $groupTotals[$type] = [
                'total_debit' => array_sum(array_column($accounts, 'debit_balance')),
                'total_credit' => array_sum(array_column($accounts, 'credit_balance')),
                'total_closing_balance' => array_sum(array_column($accounts, 'closing_balance')),
                'count' => count($accounts)
            ];
        }
        
        return response()->json([
            'success' => true,
            'data' => [
                'accounts_by_type' => $groupedAccounts,
                'group_totals' => $groupTotals,
                'parent_account_balances' => $parentAccountBalances,
                'total_debit' => floatval(round($totalDebits, 2)),
                'total_credit' => floatval(round($totalCredits, 2)),
                'difference' => floatval(round(abs($totalDebits - $totalCredits), 2)),
                'is_balanced' => abs($totalDebits - $totalCredits) < 0.01,
                'period' => ['start' => $startDate, 'end' => $endDate],
                'note' => 'Owner payable accounts (2030-2039) are highlighted separately and NOT classified as expenses'
            ],
            'period' => ['start' => $startDate, 'end' => $endDate]
        ]);
    }

    /**
     * 10. General Ledger Report
     * Detailed transaction history by account
     */
    public function generalLedger(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfYear()->toDateString());
        $endDate = $request->input('end_date', Carbon::now()->toDateString());
        $accountCode = $request->input('account_code');
        $branchId = $request->input('branch_id');
        
        $query = \App\Models\ChartOfAccount::where('is_active', true);
        
        if ($accountCode) {
            $query->where('account_code', $accountCode);
        }
        
        if ($branchId && $branchId !== 'all') {
            $query->where('branch_id', $branchId);
        }
        
        $ledgerData = [];
        
        $query->orderBy('account_code')->chunk(200, function ($accounts) use (&$ledgerData, $startDate, $endDate, $accountCode) {
            foreach ($accounts as $account) {
                $transactions = [];
                $runningBalance = 0;

                // Get journal entry lines for this account
                $entries = JournalEntryLine::where('account_id', $account->id)
                    ->whereHas('journalEntry', function ($q) use ($startDate, $endDate) {
                        $q->whereBetween('entry_date', [$startDate, $endDate])->where('is_posted', true);
                    })
                    ->with('journalEntry')
                    ->get()
                    ->sortBy(fn ($line) => $line->journalEntry->entry_date);

                foreach ($entries as $entry) {
                    if (in_array($account->account_type, ['asset', 'expense'])) {
                        $runningBalance += $entry->debit_amount - $entry->credit_amount;
                    } else {
                        $runningBalance += $entry->credit_amount - $entry->debit_amount;
                    }

                    $transactions[] = [
                        'date' => $entry->journalEntry->entry_date->format('Y-m-d'),
                        'description' => $entry->description ?? $entry->journalEntry->description ?? 'Journal Entry',
                        'reference' => $entry->journalEntry->entry_number ?? '',
                        'debit' => $entry->debit_amount,
                        'credit' => $entry->credit_amount,
                        'balance' => $runningBalance
                    ];
                }

                // Add receipt transactions for revenue accounts
                if (substr($account->account_code, 0, 1) === '4') {
                    $receipts = FinancialVoucher::where('voucher_type', 'RECEIPT')
                        ->whereBetween('voucher_date', [$startDate, $endDate])
                        ->orderBy('voucher_date')
                        ->get();

                    foreach ($receipts as $receipt) {
                        $runningBalance += $receipt->amount;
                        $transactions[] = [
                            'date' => $receipt->voucher_date ? (is_string($receipt->voucher_date) ? $receipt->voucher_date : $receipt->voucher_date->format('Y-m-d')) : null,
                            'description' => $receipt->fee_item ?? 'Receipt',
                            'reference' => $receipt->voucher_number,
                            'debit' => 0,
                            'credit' => $receipt->amount,
                            'balance' => $runningBalance
                        ];
                    }
                }

                // Add payable transactions for expense accounts
                if (substr($account->account_code, 0, 1) === '5') {
                    $payables = Payable::whereBetween('payment_date', [$startDate, $endDate])
                        ->orderBy('payment_date')
                        ->get();

                    foreach ($payables as $payable) {
                        $runningBalance += $payable->amount;
                        $transactions[] = [
                            'date' => $payable->payment_date ? (is_string($payable->payment_date) ? $payable->payment_date : $payable->payment_date->format('Y-m-d')) : null,
                            'description' => $payable->payment_for ?? 'Payment',
                            'reference' => $payable->payable_id,
                            'debit' => $payable->amount,
                            'credit' => 0,
                            'balance' => $runningBalance
                        ];
                    }
                }

                // Sort transactions by date
                usort($transactions, fn ($a, $b) => strcmp($a['date'], $b['date']));

                if (count($transactions) > 0 || $accountCode) {
                    $ledgerData[] = [
                        'account_code' => $account->account_code,
                        'account_name' => $account->account_name,
                        'account_type' => $account->account_type,
                        'opening_balance' => 0,
                        'transactions' => $transactions,
                        'closing_balance' => $runningBalance
                    ];
                }
            }
        });
        
        return response()->json([
            'success' => true,
            'data' => $ledgerData,
            'period' => ['start' => $startDate, 'end' => $endDate]
        ]);
    }

    /**
     * Tax Ledger Report - combines payables and receivables with tax visibility
     */
    public function taxLedger(Request $request)
    {
        try {
            $report = $this->buildTaxLedgerData($request);

            return response()->json([
                'success' => true,
                'data' => $report['records'],
                'summary' => $report['summary'],
                'period' => $report['period']
            ]);
        } catch (\Exception $e) {
            Log::error('Error generating tax ledger report', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to generate tax ledger report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Export the tax ledger report as CSV
     */
    public function exportTaxLedgerCsv(Request $request)
    {
        try {
            $report = $this->buildTaxLedgerData($request);

            $filename = 'tax-ledger-' . now()->format('Y-m-d') . '.csv';
            $headers = [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
                'Pragma' => 'no-cache',
                'Expires' => '0',
            ];

            $columns = [
                'date' => 'Date',
                'type' => 'Type',
                'reference_number' => 'Reference',
                'from_party' => 'From',
                'to_party' => 'To',
                'contact_name' => 'Contact',
                'trn_number' => 'TRN',
                'property_name' => 'Property',
                'branch_name' => 'Branch',
                'amount' => 'Amount',
                'tax_amount' => 'Tax Amount',
                'has_tax' => 'Has Tax',
                'tax_fee_item' => 'Tax Fee Item',
                'notes' => 'Notes',
            ];

            $callback = function () use ($report, $columns) {
                $output = fopen('php://output', 'w');
                // UTF-8 BOM for Excel compatibility
                fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
                fputcsv($output, array_values($columns));

                foreach ($report['records'] as $row) {
                    $line = [];
                    foreach ($columns as $key => $label) {
                        $value = $row[$key] ?? '';
                        if (in_array($key, ['amount', 'tax_amount'], true)) {
                            $value = number_format((float) $value, 2, '.', '');
                        }
                        if ($key === 'has_tax') {
                            $value = $row[$key] ? 'Yes' : 'No';
                        }
                        $line[] = $value;
                    }
                    fputcsv($output, $line);
                }

                fclose($output);
            };

            return response()->stream($callback, 200, $headers);
        } catch (\Exception $e) {
            Log::error('Error exporting tax ledger CSV', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to export tax ledger report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Export the tax ledger report as PDF
     */
    public function exportTaxLedgerPdf(Request $request)
    {
        try {
            $report = $this->buildTaxLedgerData($request);
            $html = $this->generateTaxLedgerHtml($report['records'], $report['summary'], $report['period']);

            $options = new Options();
            $options->set('isRemoteEnabled', true);
            $options->set('isHtml5ParserEnabled', true);
            $options->set('defaultFont', 'DejaVu Sans');

            $dompdf = new Dompdf($options);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', 'landscape');
            $dompdf->render();

            $filename = 'tax-ledger-' . now()->format('Y-m-d') . '.pdf';

            return response($dompdf->output(), 200)
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
        } catch (\Exception $e) {
            Log::error('Error exporting tax ledger PDF', ['error' => $e->getMessage()]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to export tax ledger PDF',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Build the dataset used by the tax ledger endpoints
     */
    private function buildTaxLedgerData(Request $request): array
    {
        $startDate = $request->input('start_date', $request->input('date_from', Carbon::now()->startOfMonth()->toDateString()));
        $endDate = $request->input('end_date', $request->input('date_to', Carbon::now()->toDateString()));
        $propertyId = $request->input('property_id');
        $contactId = $request->input('contact_id');
        $hasTaxFilter = $request->input('has_tax');

        $records = [];
        $summary = [
            'receivable_count' => 0,
            'payable_count' => 0,
            'total_receivable_amount' => 0.0,
            'total_payable_amount' => 0.0,
            'total_tax_collected' => 0.0,
            'total_tax_paid' => 0.0,
        ];

        $receivableQuery = FinancialVoucher::with(['contact', 'branch', 'contract.property'])
            ->whereBetween('voucher_date', [$startDate, $endDate])
            ->orderBy('voucher_date', 'asc');

        $this->applyBranchFilter($receivableQuery, $request);

        if ($propertyId && $propertyId !== 'all') {
            $receivableQuery->where(function ($query) use ($propertyId) {
                $query->where('property_id', $propertyId)
                    ->orWhereHas('contract', function ($q) use ($propertyId) {
                        $q->where('property_id', $propertyId);
                    });
            });
        }

        if ($contactId && $contactId !== 'all') {
            $receivableQuery->where(function ($query) use ($contactId) {
                $query->where('contact_id', $contactId)
                    ->orWhere('tenant_id', $contactId)
                    ->orWhere('vendor_id', $contactId);
            });
        }

        if ($hasTaxFilter !== null && $hasTaxFilter !== '') {
            $normalized = strtolower((string) $hasTaxFilter);
            if (in_array($normalized, ['1', 'true', 'yes'])) {
                $receivableQuery->where('tax_amount', '>', 0);
            } elseif (in_array($normalized, ['0', 'false', 'no'])) {
                $receivableQuery->where(function ($query) {
                    $query->where('tax_amount', '<=', 0)->orWhereNull('tax_amount');
                });
            }
        }

        $receivableQuery->chunk(500, function ($chunk) use (&$records, &$summary) {
            foreach ($chunk as $voucher) {
                $taxAmount = floatval($voucher->tax_amount ?? 0);
                $record = [
                    'type' => 'Receivable',
                    'date' => optional($voucher->voucher_date)->format('Y-m-d') ?? $voucher->voucher_date,
                    'reference_number' => $voucher->voucher_number ?? $voucher->receipt_number ?? $voucher->id,
                    'from_party' => $voucher->receipt_from ?? optional($voucher->contact)->name ?? 'Tenant',
                    'to_party' => $voucher->payment_to ?? 'Company',
                    'contact_name' => optional($voucher->contact)->name,
                    'trn_number' => optional($voucher->contact)->trn_number,
                    'property_name' => optional(optional($voucher->contract)->property)->name ?? $voucher->property_name,
                    'branch_name' => optional($voucher->branch)->name,
                    'amount' => floatval($voucher->amount ?? 0),
                    'tax_amount' => $taxAmount,
                    'has_tax' => $taxAmount > 0,
                    'tax_fee_item' => $voucher->tax_fee_item,
                    'notes' => $voucher->notes,
                    'contact_id' => $voucher->contact_id ?? $voucher->tenant_id,
                    'source_id' => $voucher->id,
                ];

                $records[] = $record;
                $summary['receivable_count']++;
                $summary['total_receivable_amount'] += $record['amount'];
                $summary['total_tax_collected'] += $taxAmount;
            }
        });

        $payableQuery = Payable::with(['contractor', 'branch', 'property'])
            ->whereBetween('payment_date', [$startDate, $endDate])
            ->orderBy('payment_date', 'asc');

        $this->applyBranchFilter($payableQuery, $request);

        if ($propertyId && $propertyId !== 'all') {
            $payableQuery->where('property_id', $propertyId);
        }

        if ($contactId && $contactId !== 'all') {
            $payableQuery->where('contractor_id', $contactId);
        }

        if ($hasTaxFilter !== null && $hasTaxFilter !== '') {
            $normalized = strtolower((string) $hasTaxFilter);
            if (in_array($normalized, ['1', 'true', 'yes'])) {
                $payableQuery->where('tax_amount', '>', 0);
            } elseif (in_array($normalized, ['0', 'false', 'no'])) {
                $payableQuery->where(function ($query) {
                    $query->where('tax_amount', '<=', 0)->orWhereNull('tax_amount');
                });
            }
        }

        $payableQuery->chunk(500, function ($chunk) use (&$records, &$summary) {
            foreach ($chunk as $payable) {
                $taxAmount = floatval($payable->tax_amount ?? 0);
                $record = [
                    'type' => 'Payable',
                    'date' => optional($payable->payment_date)->format('Y-m-d') ?? $payable->payment_date,
                    'reference_number' => $payable->invoice_number ?? $payable->payable_id ?? $payable->id,
                    'from_party' => $payable->pay_to ?? 'Company',
                    'to_party' => optional($payable->contractor)->name ?? 'Vendor',
                    'contact_name' => optional($payable->contractor)->name,
                    'trn_number' => optional($payable->contractor)->trn_number,
                    'property_name' => optional($payable->property)->name,
                    'branch_name' => optional($payable->branch)->name,
                    'amount' => floatval($payable->amount ?? 0),
                    'tax_amount' => $taxAmount,
                    'has_tax' => $taxAmount > 0,
                    'tax_fee_item' => $payable->tax_fee_item,
                    'notes' => $payable->remarks,
                    'contact_id' => $payable->contractor_id,
                    'source_id' => $payable->id,
                ];

                $records[] = $record;
                $summary['payable_count']++;
                $summary['total_payable_amount'] += $record['amount'];
                $summary['total_tax_paid'] += $taxAmount;
            }
        });

        usort($records, function ($a, $b) {
            return strcmp($a['date'] ?? '', $b['date'] ?? '');
        });

        $summary['net_amount'] = round($summary['total_receivable_amount'] - $summary['total_payable_amount'], 2);
        $summary['net_tax'] = round($summary['total_tax_collected'] - $summary['total_tax_paid'], 2);
        $summary['total_records'] = count($records);

        return [
            'records' => $records,
            'summary' => array_map(function ($value) {
                return is_numeric($value) ? round($value, 2) : $value;
            }, $summary),
            'period' => [
                'start' => $startDate,
                'end' => $endDate,
            ],
        ];
    }

    /**
     * Render HTML for the tax ledger PDF export
     */
    private function generateTaxLedgerHtml(array $records, array $summary, array $period): string
    {
        $html = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Tax Ledger</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; margin: 20px; }
        .header { text-align: center; margin-bottom: 20px; }
        .header h1 { margin: 0; font-size: 20px; }
        .summary-table, .data-table { width: 100%; border-collapse: collapse; margin-bottom: 15px; }
        .summary-table th, .summary-table td,
        .data-table th, .data-table td { border: 1px solid #ccc; padding: 6px; }
        .summary-table th { background: #f5f5f5; }
        .data-table th { background: #efefef; font-size: 9px; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
    </style>
</head>
<body>
    <div class="header">
        <h1>Tax Ledger Report</h1>
        <p>Period: ' . htmlspecialchars($period['start'] ?? '') . ' to ' . htmlspecialchars($period['end'] ?? '') . '</p>
        <p>Generated: ' . now()->format('Y-m-d H:i:s') . '</p>
    </div>

    <table class="summary-table">
        <tr>
            <th>Total Records</th>
            <th>Receivable Amount</th>
            <th>Payable Amount</th>
            <th>Net Amount</th>
            <th>Tax Collected</th>
            <th>Tax Paid</th>
            <th>Net Tax</th>
        </tr>
        <tr>
            <td class="text-center">' . intval($summary['total_records'] ?? 0) . '</td>
            <td class="text-right">' . number_format($summary['total_receivable_amount'] ?? 0, 2) . '</td>
            <td class="text-right">' . number_format($summary['total_payable_amount'] ?? 0, 2) . '</td>
            <td class="text-right">' . number_format($summary['net_amount'] ?? 0, 2) . '</td>
            <td class="text-right">' . number_format($summary['total_tax_collected'] ?? 0, 2) . '</td>
            <td class="text-right">' . number_format($summary['total_tax_paid'] ?? 0, 2) . '</td>
            <td class="text-right">' . number_format($summary['net_tax'] ?? 0, 2) . '</td>
        </tr>
    </table>

    <table class="data-table">
        <thead>
            <tr>
                <th>Date</th>
                <th>Type</th>
                <th>Reference</th>
                <th>From</th>
                <th>To</th>
                <th>Contact</th>
                <th>TRN</th>
                <th>Property</th>
                <th>Branch</th>
                <th class="text-right">Amount</th>
                <th class="text-right">Tax Amount</th>
                <th>Tax Fee Item</th>
            </tr>
        </thead>
        <tbody>';

        foreach ($records as $row) {
            $html .= '<tr>
                <td>' . htmlspecialchars($row['date'] ?? '') . '</td>
                <td>' . htmlspecialchars($row['type'] ?? '') . '</td>
                <td>' . htmlspecialchars($row['reference_number'] ?? '') . '</td>
                <td>' . htmlspecialchars($row['from_party'] ?? '') . '</td>
                <td>' . htmlspecialchars($row['to_party'] ?? '') . '</td>
                <td>' . htmlspecialchars($row['contact_name'] ?? '') . '</td>
                <td>' . htmlspecialchars($row['trn_number'] ?? '') . '</td>
                <td>' . htmlspecialchars($row['property_name'] ?? '') . '</td>
                <td>' . htmlspecialchars($row['branch_name'] ?? '') . '</td>
                <td class="text-right">' . number_format($row['amount'] ?? 0, 2) . '</td>
                <td class="text-right">' . number_format($row['tax_amount'] ?? 0, 2) . '</td>
                <td>' . htmlspecialchars($row['tax_fee_item'] ?? '') . '</td>
            </tr>';
        }

        $html .= '</tbody>
    </table>
</body>
</html>';

        return $html;
    }

    /**
     * 11. VAT Report (UAE)
     * VAT collected vs VAT paid
     */
    public function vatReport(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfQuarter()->toDateString());
        $endDate = $request->input('end_date', Carbon::now()->endOfQuarter()->toDateString());
        
        // VAT Output (Collected from tenants)
        $vatOutput = FinancialVoucher::where('voucher_type', 'RECEIPT')
            ->whereBetween('voucher_date', [$startDate, $endDate])
            ->where('fee_item', 'like', '%VAT%')
            ->get();
        
        $vatOutputByMonth = $vatOutput->groupBy(function($item) {
            return Carbon::parse($item->voucher_date)->format('Y-m');
        })->map(function($items, $month) {
            return [
                'month' => $month,
                'amount' => $items->sum('amount'),
                'count' => $items->count()
            ];
        })->values();
        
        // VAT Input (Paid on expenses) - assuming 5% VAT on eligible expenses
        $vatInputExpenses = Payable::whereBetween('payment_date', [$startDate, $endDate])
            ->whereIn('payment_for', ['BUILDING_EXPENSES', 'OFFICE_EXPENSES', 'SUPPLIER_PAYMENTS'])
            ->get();
        
        $vatInputByMonth = $vatInputExpenses->groupBy(function($item) {
            return Carbon::parse($item->payment_date)->format('Y-m');
        })->map(function($items, $month) {
            $totalExpense = $items->sum('amount');
            $vatAmount = $totalExpense * 0.05 / 1.05; // Extract VAT from VAT-inclusive amount
            return [
                'month' => $month,
                'expense_amount' => $totalExpense,
                'vat_amount' => round($vatAmount, 2),
                'count' => $items->count()
            ];
        })->values();
        
        $totalVatOutput = $vatOutput->sum('amount');
        $totalVatInput = $vatInputExpenses->sum('amount') * 0.05 / 1.05;
        $netVatPayable = $totalVatOutput - $totalVatInput;
        
        // Taxable supplies breakdown
        $taxableSupplies = FinancialVoucher::where('voucher_type', 'RECEIPT')
            ->whereBetween('voucher_date', [$startDate, $endDate])
            ->whereNotNull('fee_item')
            ->get()
            ->groupBy('fee_item')
            ->map(function($items, $feeItem) {
                $total = $items->sum('amount');
                // Assuming VAT items are separate, calculate base for non-VAT items
                $isVat = stripos($feeItem, 'VAT') !== false;
                return [
                    'description' => $feeItem,
                    'amount' => $total,
                    'vat_amount' => $isVat ? $total : 0,
                    'is_vat_line' => $isVat
                ];
            })->values();
        
        return response()->json([
            'success' => true,
            'data' => [
                'vat_output' => [
                    'total' => round($totalVatOutput, 2),
                    'by_month' => $vatOutputByMonth
                ],
                'vat_input' => [
                    'total' => round($totalVatInput, 2),
                    'by_month' => $vatInputByMonth
                ],
                'net_vat_payable' => round($netVatPayable, 2),
                'taxable_supplies' => $taxableSupplies
            ],
            'period' => ['start' => $startDate, 'end' => $endDate],
            'vat_rate' => '5%',
            'currency' => 'AED'
        ]);
    }

    /**
     * 12. Accounts Receivable Aging Report
     * Outstanding amounts by age buckets
     */
    public function accountsReceivableAging(Request $request)
    {
        $asOfDate = $request->input('as_of_date', Carbon::now()->toDateString());
        $propertyId = $request->input('property_id');
        
        // Get all outstanding cheques (not cleared)
        $query = Cheque::whereIn('status', ['new', 'submitted', 'on_hold'])
            ->where('due_date', '<=', $asOfDate);
        
        if ($propertyId) {
            $query->where('property_id', $propertyId);
        }
        
        $cheques = $query->with(['contract', 'property'])->get();
        
        $agingBuckets = [
            'current' => ['min' => 0, 'max' => 0, 'amount' => 0, 'count' => 0, 'items' => []],
            '1_30_days' => ['min' => 1, 'max' => 30, 'amount' => 0, 'count' => 0, 'items' => []],
            '31_60_days' => ['min' => 31, 'max' => 60, 'amount' => 0, 'count' => 0, 'items' => []],
            '61_90_days' => ['min' => 61, 'max' => 90, 'amount' => 0, 'count' => 0, 'items' => []],
            'over_90_days' => ['min' => 91, 'max' => 9999, 'amount' => 0, 'count' => 0, 'items' => []]
        ];
        
        foreach ($cheques as $cheque) {
            $dueDate = Carbon::parse($cheque->due_date);
            $asOf = Carbon::parse($asOfDate);
            $daysOverdue = $dueDate->diffInDays($asOf, false);
            
            $item = [
                'cheque_number' => $cheque->cheque_number,
                'tenant_name' => $cheque->tenant_name,
                'property_name' => $cheque->property_name,
                'due_date' => $cheque->due_date,
                'amount' => $cheque->amount,
                'days_overdue' => max(0, $daysOverdue),
                'fee_item' => $cheque->fee_item
            ];
            
            if ($daysOverdue <= 0) {
                $agingBuckets['current']['amount'] += $cheque->amount;
                $agingBuckets['current']['count']++;
                $agingBuckets['current']['items'][] = $item;
            } elseif ($daysOverdue <= 30) {
                $agingBuckets['1_30_days']['amount'] += $cheque->amount;
                $agingBuckets['1_30_days']['count']++;
                $agingBuckets['1_30_days']['items'][] = $item;
            } elseif ($daysOverdue <= 60) {
                $agingBuckets['31_60_days']['amount'] += $cheque->amount;
                $agingBuckets['31_60_days']['count']++;
                $agingBuckets['31_60_days']['items'][] = $item;
            } elseif ($daysOverdue <= 90) {
                $agingBuckets['61_90_days']['amount'] += $cheque->amount;
                $agingBuckets['61_90_days']['count']++;
                $agingBuckets['61_90_days']['items'][] = $item;
            } else {
                $agingBuckets['over_90_days']['amount'] += $cheque->amount;
                $agingBuckets['over_90_days']['count']++;
                $agingBuckets['over_90_days']['items'][] = $item;
            }
        }
        
        $totalOutstanding = array_sum(array_column($agingBuckets, 'amount'));
        
        return response()->json([
            'success' => true,
            'data' => [
                'aging_buckets' => $agingBuckets,
                'total_outstanding' => $totalOutstanding,
                'total_count' => $cheques->count()
            ],
            'as_of_date' => $asOfDate
        ]);
    }

    /**
     * 13. Accounts Payable Aging Report
     * Outstanding payables by age buckets
     */
    public function accountsPayableAging(Request $request)
    {
        $asOfDate = $request->input('as_of_date', Carbon::now()->toDateString());
        $propertyId = $request->input('property_id');
        
        // Get all pending payables
        $query = Payable::where('status', 'PENDING');
        
        if ($propertyId) {
            $query->where('property_id', $propertyId);
        }
        
        $payables = $query->with(['contractor', 'property'])->get();
        
        $agingBuckets = [
            'current' => ['min' => 0, 'max' => 0, 'amount' => 0, 'count' => 0, 'items' => []],
            '1_30_days' => ['min' => 1, 'max' => 30, 'amount' => 0, 'count' => 0, 'items' => []],
            '31_60_days' => ['min' => 31, 'max' => 60, 'amount' => 0, 'count' => 0, 'items' => []],
            '61_90_days' => ['min' => 61, 'max' => 90, 'amount' => 0, 'count' => 0, 'items' => []],
            'over_90_days' => ['min' => 91, 'max' => 9999, 'amount' => 0, 'count' => 0, 'items' => []]
        ];
        
        foreach ($payables as $payable) {
            $paymentDate = Carbon::parse($payable->payment_date);
            $asOf = Carbon::parse($asOfDate);
            $daysOverdue = $paymentDate->diffInDays($asOf, false);
            
            $item = [
                'payable_id' => $payable->payable_id,
                'contractor_name' => $payable->contractor->name ?? 'Unknown',
                'property_name' => $payable->property->name ?? 'N/A',
                'payment_date' => $payable->payment_date,
                'amount' => $payable->amount,
                'days_overdue' => max(0, $daysOverdue),
                'payment_for' => $payable->payment_for
            ];
            
            if ($daysOverdue <= 0) {
                $agingBuckets['current']['amount'] += $payable->amount;
                $agingBuckets['current']['count']++;
                $agingBuckets['current']['items'][] = $item;
            } elseif ($daysOverdue <= 30) {
                $agingBuckets['1_30_days']['amount'] += $payable->amount;
                $agingBuckets['1_30_days']['count']++;
                $agingBuckets['1_30_days']['items'][] = $item;
            } elseif ($daysOverdue <= 60) {
                $agingBuckets['31_60_days']['amount'] += $payable->amount;
                $agingBuckets['31_60_days']['count']++;
                $agingBuckets['31_60_days']['items'][] = $item;
            } elseif ($daysOverdue <= 90) {
                $agingBuckets['61_90_days']['amount'] += $payable->amount;
                $agingBuckets['61_90_days']['count']++;
                $agingBuckets['61_90_days']['items'][] = $item;
            } else {
                $agingBuckets['over_90_days']['amount'] += $payable->amount;
                $agingBuckets['over_90_days']['count']++;
                $agingBuckets['over_90_days']['items'][] = $item;
            }
        }
        
        $totalOutstanding = array_sum(array_column($agingBuckets, 'amount'));
        
        return response()->json([
            'success' => true,
            'data' => [
                'aging_buckets' => $agingBuckets,
                'total_outstanding' => $totalOutstanding,
                'total_count' => $payables->count()
            ],
            'as_of_date' => $asOfDate
        ]);
    }

    /**
     * 14. Bank Reconciliation Report
     * Compare book balance with bank statement
     */
    public function bankReconciliation(Request $request)
    {
        $asOfDate = $request->input('as_of_date', Carbon::now()->toDateString());
        $bankAccountCode = $request->input('bank_account', '1010');
        
        // Book Balance Calculation
        // Receipts (deposits)
        $totalReceipts = FinancialVoucher::where('voucher_type', 'RECEIPT')
            ->where('status', 'POSTED')
            ->where('voucher_date', '<=', $asOfDate)
            ->sum('amount');
        
        // Payments
        $totalPayments = Payable::where('status', 'PAID')
            ->where('payment_date', '<=', $asOfDate)
            ->sum('amount');
        
        $bookBalance = $totalReceipts - $totalPayments;
        
        // Outstanding Deposits (receipts not yet cleared by bank)
        $outstandingDeposits = FinancialVoucher::where('voucher_type', 'RECEIPT')
            ->where('status', 'PENDING')
            ->where('voucher_date', '<=', $asOfDate)
            ->get();
        
        // Outstanding Cheques (issued but not yet cleared)
        $outstandingCheques = Cheque::whereIn('status', ['new', 'submitted'])
            ->where('due_date', '<=', $asOfDate)
            ->get();
        
        // Cleared Cheques (incoming)
        $clearedIncoming = Cheque::where('status', 'cleared')
            ->where('clearance_date', '<=', $asOfDate)
            ->sum('amount');
        
        // Bounced Cheques
        $bouncedCheques = Cheque::where('status', 'bounced')
            ->where('updated_at', '<=', $asOfDate)
            ->get();
        
        $totalOutstandingDeposits = $outstandingDeposits->sum('amount');
        $totalOutstandingCheques = $outstandingCheques->sum('amount');
        $totalBouncedCheques = $bouncedCheques->sum('amount');
        
        // Adjusted Book Balance
        $adjustedBookBalance = $bookBalance;
        
        // Bank statement balance would come from user input or bank feed
        $bankStatementBalance = $request->input('bank_statement_balance', $adjustedBookBalance);
        
        // Reconciliation items
        $reconciliationItems = [
            [
                'description' => 'Book Balance',
                'amount' => $bookBalance,
                'type' => 'balance'
            ],
            [
                'description' => 'Add: Outstanding Deposits',
                'amount' => $totalOutstandingDeposits,
                'type' => 'add',
                'details' => $outstandingDeposits->map(fn($d) => [
                    'reference' => $d->voucher_number,
                    'date' => $d->voucher_date,
                    'amount' => $d->amount
                ])
            ],
            [
                'description' => 'Less: Outstanding Cheques',
                'amount' => $totalOutstandingCheques,
                'type' => 'subtract',
                'details' => $outstandingCheques->map(fn($c) => [
                    'reference' => $c->cheque_number,
                    'date' => $c->due_date,
                    'amount' => $c->amount,
                    'payee' => $c->pay_to
                ])
            ],
            [
                'description' => 'Less: Bounced Cheques',
                'amount' => $totalBouncedCheques,
                'type' => 'subtract',
                'details' => $bouncedCheques->map(fn($c) => [
                    'reference' => $c->cheque_number,
                    'tenant' => $c->tenant_name,
                    'amount' => $c->amount
                ])
            ]
        ];
        
        $adjustedBalance = $bookBalance + $totalOutstandingDeposits - $totalOutstandingCheques - $totalBouncedCheques;
        $difference = $bankStatementBalance - $adjustedBalance;
        
        return response()->json([
            'success' => true,
            'data' => [
                'book_balance' => $bookBalance,
                'bank_statement_balance' => $bankStatementBalance,
                'outstanding_deposits' => $totalOutstandingDeposits,
                'outstanding_cheques' => $totalOutstandingCheques,
                'bounced_cheques' => $totalBouncedCheques,
                'adjusted_balance' => $adjustedBalance,
                'difference' => $difference,
                'is_reconciled' => abs($difference) < 0.01,
                'reconciliation_items' => $reconciliationItems
            ],
            'as_of_date' => $asOfDate,
            'bank_account' => $bankAccountCode
        ]);
    }

    /**
     * Export report as PDF
     */
    public function exportPdf(Request $request, string $reportType): \Illuminate\Http\Response
    {
        try {
            // Get report data
            $reportData = null;
            $reportTitle = '';
            $params = [];

            switch ($reportType) {
                case 'trial-balance':
                    $response = $this->trialBalance($request);
                    $reportData = json_decode($response->getContent(), true);
                    $reportTitle = 'Trial Balance';
                    $params = ['as_of_date' => $request->input('as_of_date', Carbon::now()->toDateString())];
                    break;
                case 'balance-sheet':
                    $response = $this->balanceSheet($request);
                    $reportData = json_decode($response->getContent(), true);
                    $reportTitle = 'Balance Sheet';
                    $params = ['as_of_date' => $request->input('as_of_date', Carbon::now()->toDateString())];
                    break;
                case 'profit-loss':
                    $response = $this->profitAndLoss($request);
                    $reportData = json_decode($response->getContent(), true);
                    $reportTitle = 'Profit & Loss Statement';
                    $params = [
                        'start_date' => $request->input('start_date', Carbon::now()->startOfYear()->toDateString()),
                        'end_date' => $request->input('end_date', Carbon::now()->endOfYear()->toDateString())
                    ];
                    break;
                case 'general-ledger':
                    $response = $this->generalLedger($request);
                    $reportData = json_decode($response->getContent(), true);
                    $reportTitle = 'General Ledger';
                    $params = [
                        'start_date' => $request->input('start_date', Carbon::now()->startOfYear()->toDateString()),
                        'end_date' => $request->input('end_date', Carbon::now()->toDateString())
                    ];
                    break;
                case 'vat-report':
                    $response = $this->vatReport($request);
                    $reportData = json_decode($response->getContent(), true);
                    $reportTitle = 'VAT Report';
                    break;
                default:
                    return response()->json([
                        'success' => false,
                        'message' => 'Invalid report type'
                    ], 400);
            }

            if (!$reportData || !$reportData['success']) {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to generate report data'
                ], 500);
            }

            // Generate HTML for PDF
            $html = $this->generateReportHtml($reportType, $reportData['data'], $reportTitle, $params);

            // Generate PDF
            $options = new Options();
            $options->set('isRemoteEnabled', true);
            $options->set('isHtml5ParserEnabled', true);
            $options->set('defaultFont', 'DejaVu Sans');
            
            $dompdf = new Dompdf($options);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', 'landscape');
            $dompdf->render();
            
            $filename = str_replace(' ', '-', strtolower($reportTitle)) . '-' . now()->format('Y-m-d') . '.pdf';
            
            return response($dompdf->output(), 200)
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');

        } catch (\Exception $e) {
            Log::error('PDF export error', ['error' => $e->getMessage(), 'report_type' => $reportType]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate PDF',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Generate HTML for PDF report
     */
    private function generateReportHtml(string $reportType, array $data, string $title, array $params = []): string
    {
        $html = '<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>' . htmlspecialchars($title) . '</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; margin: 20px; }
        .header { text-align: center; margin-bottom: 20px; }
        .header h1 { margin: 0; font-size: 18px; }
        .header p { margin: 5px 0; font-size: 12px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #f2f2f2; font-weight: bold; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .footer { margin-top: 30px; font-size: 9px; color: #666; }
        .totals { font-weight: bold; background-color: #f9f9f9; }
    </style>
</head>
<body>
    <div class="header">
        <h1>' . htmlspecialchars($title) . '</h1>';

        if (!empty($params)) {
            $html .= '<p>';
            if (isset($params['as_of_date'])) {
                $html .= 'As of: ' . htmlspecialchars($params['as_of_date']);
            }
            if (isset($params['start_date']) && isset($params['end_date'])) {
                $html .= 'Period: ' . htmlspecialchars($params['start_date']) . ' to ' . htmlspecialchars($params['end_date']);
            }
            $html .= '</p>';
        }

        $html .= '<p>Generated: ' . now()->format('Y-m-d H:i:s') . '</p>
    </div>';

        // Generate report-specific content
        switch ($reportType) {
            case 'trial-balance':
                $html .= $this->generateTrialBalanceHtml($data);
                break;
            case 'balance-sheet':
                $html .= $this->generateBalanceSheetHtml($data);
                break;
            case 'profit-loss':
                $html .= $this->generateProfitLossHtml($data);
                break;
            case 'general-ledger':
                $html .= $this->generateGeneralLedgerHtml($data);
                break;
            case 'vat-report':
                $html .= $this->generateVatReportHtml($data);
                break;
        }

        $html .= '
    <div class="footer">
        <p>This is a computer-generated report.</p>
    </div>
</body>
</html>';

        return $html;
    }

    /**
     * Generate Trial Balance HTML
     */
    private function generateTrialBalanceHtml(array $data): string
    {
        $html = '<table>
            <thead>
                <tr>
                    <th>Account Code</th>
                    <th>Account Name</th>
                    <th class="text-right">Debit</th>
                    <th class="text-right">Credit</th>
                </tr>
            </thead>
            <tbody>';

        // Check if data is an array of rows or has a 'data' key
        $rows = isset($data['data']) ? $data['data'] : $data;
        $totals = $data['totals'] ?? null;

        foreach ($rows as $row) {
            if (is_array($row) && isset($row['account_code'])) {
                $html .= '<tr>
                    <td>' . htmlspecialchars($row['account_code']) . '</td>
                    <td>' . htmlspecialchars($row['account_name']) . '</td>
                    <td class="text-right">' . number_format($row['debit'] ?? 0, 2) . '</td>
                    <td class="text-right">' . number_format($row['credit'] ?? 0, 2) . '</td>
                </tr>';
            }
        }

        if ($totals) {
            $html .= '<tr class="totals">
                <td colspan="2"><strong>Total</strong></td>
                <td class="text-right"><strong>' . number_format($totals['total_debits'] ?? 0, 2) . '</strong></td>
                <td class="text-right"><strong>' . number_format($totals['total_credits'] ?? 0, 2) . '</strong></td>
            </tr>';
        }

        $html .= '</tbody></table>';
        return $html;
    }

    /**
     * Generate Balance Sheet HTML
     */
    private function generateBalanceSheetHtml(array $data): string
    {
        $html = '<h2>Assets</h2><table><thead><tr><th>Account</th><th class="text-right">Amount</th></tr></thead><tbody>';
        foreach ($data['assets'] ?? [] as $asset) {
            $html .= '<tr><td>' . htmlspecialchars($asset['account_name']) . '</td><td class="text-right">' . number_format($asset['balance'], 2) . '</td></tr>';
        }
        $html .= '<tr class="totals"><td><strong>Total Assets</strong></td><td class="text-right"><strong>' . number_format($data['totals']['total_assets'] ?? 0, 2) . '</strong></td></tr></tbody></table>';

        $html .= '<h2>Liabilities</h2><table><thead><tr><th>Account</th><th class="text-right">Amount</th></tr></thead><tbody>';
        foreach ($data['liabilities'] ?? [] as $liability) {
            $html .= '<tr><td>' . htmlspecialchars($liability['account_name']) . '</td><td class="text-right">' . number_format($liability['balance'], 2) . '</td></tr>';
        }
        $html .= '<tr class="totals"><td><strong>Total Liabilities</strong></td><td class="text-right"><strong>' . number_format($data['totals']['total_liabilities'] ?? 0, 2) . '</strong></td></tr></tbody></table>';

        $html .= '<h2>Equity</h2><table><thead><tr><th>Account</th><th class="text-right">Amount</th></tr></thead><tbody>';
        foreach ($data['equity'] ?? [] as $equity) {
            $html .= '<tr><td>' . htmlspecialchars($equity['account_name']) . '</td><td class="text-right">' . number_format($equity['balance'], 2) . '</td></tr>';
        }
        $html .= '<tr class="totals"><td><strong>Total Equity</strong></td><td class="text-right"><strong>' . number_format($data['totals']['total_equity'] ?? 0, 2) . '</strong></td></tr></tbody></table>';

        return $html;
    }

    /**
     * Generate Profit & Loss HTML
     */
    private function generateProfitLossHtml(array $data): string
    {
        $html = '<table>
            <tr><td><strong>Total Income</strong></td><td class="text-right">' . number_format($data['total_income'] ?? 0, 2) . '</td></tr>
            <tr><td><strong>Total Expenses</strong></td><td class="text-right">' . number_format($data['total_expenses'] ?? 0, 2) . '</td></tr>
            <tr class="totals"><td><strong>Net Profit</strong></td><td class="text-right"><strong>' . number_format($data['net_profit'] ?? 0, 2) . '</strong></td></tr>
        </table>';
        return $html;
    }

    /**
     * Generate General Ledger HTML
     */
    private function generateGeneralLedgerHtml(array $data): string
    {
        $html = '';
        foreach ($data as $account) {
            $html .= '<h3>' . htmlspecialchars($account['account_name']) . ' (' . htmlspecialchars($account['account_code']) . ')</h3>';
            $html .= '<table><thead><tr><th>Date</th><th>Description</th><th>Reference</th><th class="text-right">Debit</th><th class="text-right">Credit</th><th class="text-right">Balance</th></tr></thead><tbody>';
            foreach ($account['transactions'] ?? [] as $transaction) {
                $html .= '<tr>
                    <td>' . htmlspecialchars($transaction['date']) . '</td>
                    <td>' . htmlspecialchars($transaction['description']) . '</td>
                    <td>' . htmlspecialchars($transaction['reference']) . '</td>
                    <td class="text-right">' . number_format($transaction['debit'], 2) . '</td>
                    <td class="text-right">' . number_format($transaction['credit'], 2) . '</td>
                    <td class="text-right">' . number_format($transaction['balance'], 2) . '</td>
                </tr>';
            }
            $html .= '</tbody></table>';
        }
        return $html;
    }

    /**
     * Generate VAT Report HTML
     */
    private function generateVatReportHtml(array $data): string
    {
        $html = '<table>
            <tr><td><strong>VAT Output (Collected)</strong></td><td class="text-right">' . number_format($data['vat_output']['total'] ?? 0, 2) . '</td></tr>
            <tr><td><strong>VAT Input (Paid)</strong></td><td class="text-right">' . number_format($data['vat_input']['total'] ?? 0, 2) . '</td></tr>
            <tr class="totals"><td><strong>Net VAT Payable</strong></td><td class="text-right"><strong>' . number_format($data['net_vat_payable'] ?? 0, 2) . '</strong></td></tr>
        </table>';
        return $html;
    }

    /**
     * Tenant Ledger Report
     */
    public function tenantLedger(Request $request)
    {
        $tenantId = $request->input('tenant_id');
        $startDate = $request->input('start_date', Carbon::now()->startOfYear()->toDateString());
        $endDate = $request->input('end_date', Carbon::now()->toDateString());

        if (!$tenantId) {
            return response()->json([
                'success' => false,
                'message' => 'Tenant ID is required'
            ], 400);
        }

        try {
            // Get all financial transactions for the tenant
            $transactions = FinancialVoucher::where('tenant_id', $tenantId)
                ->whereBetween('voucher_date', [$startDate, $endDate])
                ->orderBy('voucher_date')
                ->get()
                ->map(function($voucher) {
                    return [
                        'date' => $voucher->voucher_date ? (is_string($voucher->voucher_date) ? $voucher->voucher_date : $voucher->voucher_date->format('Y-m-d')) : null,
                        'description' => $voucher->description ?? $voucher->fee_item ?? 'Payment',
                        'reference' => $voucher->voucher_number,
                        'debit' => $voucher->voucher_type === 'RECEIPT' ? 0 : $voucher->amount,
                        'credit' => $voucher->voucher_type === 'RECEIPT' ? $voucher->amount : 0,
                        'balance' => 0 // Will be calculated below
                    ];
                });

            // Calculate running balance
            $balance = 0;
            $transactions = $transactions->map(function($transaction) use (&$balance) {
                $balance += $transaction['debit'] - $transaction['credit'];
                $transaction['balance'] = $balance;
                return $transaction;
            });

            return response()->json([
                'success' => true,
                'data' => $transactions,
                'transactions' => $transactions,
                'period' => ['start' => $startDate, 'end' => $endDate]
            ]);
        } catch (\Exception $e) {
            Log::error('Error generating tenant ledger: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate tenant ledger',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Building Expenses Report
     */
    public function buildingExpenses(Request $request)
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = $request->input('end_date', Carbon::now()->endOfMonth()->toDateString());
        $propertyId = $request->input('property_id');

        try {
            // Get all payables (expenses) with property relationship
            $expensesQuery = Payable::with(['property'])
                ->whereBetween('payment_date', [$startDate, $endDate]);

            // Apply branch filtering
            $this->applyBranchFilter($expensesQuery, $request);

            if ($propertyId) {
                $expensesQuery->where('property_id', $propertyId);
            }

            // Use chunking for large datasets
            $expenseData = [];
            $expensesQuery->chunk(500, function($chunk) use (&$expenseData) {
                foreach ($chunk as $item) {
                    $propertyName = $item->property ? $item->property->name : 'General';
                    $category = $item->payment_for ?? 'Other Expenses';
                    $key = $propertyName . '|' . $category;
                    if (!isset($expenseData[$key])) {
                        $expenseData[$key] = [];
                    }
                    $expenseData[$key][] = $item;
                }
            });
            
            $expenses = collect($expenseData)->map(function($items, $key) {
                    [$propertyName, $category] = explode('|', $key);
                    $itemsCollection = collect($items);
                    return [
                        'property_name' => $propertyName,
                        'category' => $category,
                        'amount' => $itemsCollection->sum('amount'),
                        'count' => $itemsCollection->count()
                    ];
                })->values();

            return response()->json([
                'success' => true,
                'data' => $expenses,
                'expenses' => $expenses,
                'period' => ['start' => $startDate, 'end' => $endDate],
                'total_expenses' => $expenses->sum('amount')
            ]);
        } catch (\Exception $e) {
            Log::error('Error generating building expenses report: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate building expenses report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Uncollected Rental Fees Report
     * Shows contracts with unpaid rent amounts
     */
    public function uncollectedFeesReport(Request $request)
    {
        try {
            $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->toDateString());
            $endDate = $request->input('end_date', Carbon::now()->endOfMonth()->toDateString());
            $branchId = $request->input('branch_id');

            // Get active contracts
            $contractsQuery = Contract::active()
                ->with(['tenant', 'property', 'unit', 'cheques']);

            // Apply branch filter through property's city
            if ($branchId && $branchId !== 'all') {
                $contractsQuery->whereHas('property.city', function($q) use ($branchId) {
                    $q->where('branch_id', $branchId);
                });
            }

            $reportData = [];

            $contractsQuery->chunk(200, function ($contracts) use (&$reportData, $startDate, $endDate) {
                foreach ($contracts as $contract) {
                    // Calculate total rent expected in this period
                    $dueCheques = $contract->cheques->filter(function ($cheque) use ($startDate, $endDate) {
                        return $cheque->due_date >= $startDate && $cheque->due_date <= $endDate;
                    });

                    $totalRent = $dueCheques->sum('amount');

                    // Calculate collected amount (cleared cheques)
                    $collected = $dueCheques->where('status', 'cleared')->sum('amount');

                    // Calculate uncollected amount
                    $uncollected = $totalRent - $collected;

                    // Calculate overdue amount (cheques past due date that are not cleared)
                    $overdue = $dueCheques->filter(function ($cheque) {
                        return $cheque->status !== 'cleared' &&
                               $cheque->due_date < Carbon::now()->toDateString();
                    })->sum('amount');

                    // Only include contracts with some rent due in this period
                    if ($totalRent > 0) {
                        $percentageCollected = $totalRent > 0 ? ($collected / $totalRent) * 100 : 0;

                        // Determine status
                        $status = 'paid';
                        if ($uncollected > 0) {
                            if ($overdue > 0) {
                                $status = 'overdue';
                            } else {
                                $status = 'pending';
                            }
                        }

                        $reportData[] = [
                            'contract_id' => $contract->contract_id,
                            'tenant_name' => $contract->tenant ? $contract->tenant->name : 'N/A',
                            'property_name' => $contract->property ? $contract->property->name : 'N/A',
                            'unit_number' => $contract->unit ? $contract->unit->unit_number : 'N/A',
                            'total_rent' => floatval($totalRent),
                            'collected' => floatval($collected),
                            'uncollected' => floatval($uncollected),
                            'percentage_collected' => round($percentageCollected, 2),
                            'overdue_amount' => floatval($overdue),
                            'status' => $status
                        ];
                    }
                }
            });

            return response()->json([
                'success' => true,
                'data' => $reportData,
                'contracts' => $reportData,
                'period' => ['start' => $startDate, 'end' => $endDate],
                'summary' => [
                    'total_rent' => array_sum(array_column($reportData, 'total_rent')),
                    'total_collected' => array_sum(array_column($reportData, 'collected')),
                    'total_uncollected' => array_sum(array_column($reportData, 'uncollected')),
                    'total_overdue' => array_sum(array_column($reportData, 'overdue_amount'))
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Error generating uncollected fees report: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate uncollected fees report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Revenue Report - Earned & Unearned
     * Leasing clearance statement
     */
    public function revenueEarnedUnearned(Request $request)
    {
        try {
            $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->toDateString());
            $endDate = $request->input('end_date', Carbon::now()->toDateString());
            $clearanceDate = $request->input('clearance_date', Carbon::now()->toDateString());
            $branchId = $request->input('branch_id');
            $propertyId = $request->input('property_id');

            // Get contracts that overlap with the selected period
            $contractsQuery = Contract::with(['tenant', 'property', 'unit', 'cheques'])
                ->where(function($q) use ($startDate, $endDate) {
                    $q->where(function($query) use ($startDate, $endDate) {
                        // Contract starts before period end and ends after period start
                        $query->where('start_date', '<=', $endDate)
                              ->where('end_date', '>=', $startDate);
                    });
                });

            // Apply property filter
            if ($propertyId && $propertyId !== 'all') {
                $contractsQuery->where('property_id', $propertyId);
            }

            // Apply branch filter through property's city
            $user = auth()->user();
            if ($branchId && $branchId !== 'all') {
                // If specific branch_id is requested, verify user has access
                if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                    if (!$user->hasAccessToBranch($branchId)) {
                        return response()->json([
                            'success' => true,
                            'data' => [
                                'earned' => [],
                                'unearned' => [],
                                'summary' => [
                                    'total_earned_revenue' => 0,
                                    'total_unearned_revenue' => 0,
                                    'total_paid' => 0,
                                    'total_pending' => 0,
                                    'total_security' => 0,
                                ]
                            ]
                        ]);
                    }
                }
                $contractsQuery->whereHas('property.city', function($q) use ($branchId) {
                    $q->where('branch_id', $branchId);
                });
            } else {
                // Automatically filter by user's accessible branches if not super admin
                if ($user && $user instanceof \App\Models\User && !$user->isSuperAdmin()) {
                    $accessibleBranchIds = $user->getAccessibleBranchIds();
                    if (empty($accessibleBranchIds)) {
                        // User has no branch access, return empty result
                        return response()->json([
                            'success' => true,
                            'data' => [
                                'earned' => [],
                                'unearned' => [],
                                'summary' => [
                                    'total_earned_revenue' => 0,
                                    'total_unearned_revenue' => 0,
                                    'total_paid' => 0,
                                    'total_pending' => 0,
                                    'total_security' => 0,
                                ]
                            ]
                        ]);
                    }
                    $contractsQuery->whereHas('property.city', function($q) use ($accessibleBranchIds) {
                        $q->whereIn('branch_id', $accessibleBranchIds);
                    });
                }
            }

            $contracts = $contractsQuery->get();
            
            $earnedRevenue = [];
            $unearnedRevenue = [];
            
            $totalEarned = 0;
            $totalUnearned = 0;
            $totalPaid = 0;
            $totalPending = 0;
            $totalSecurity = 0;

            foreach ($contracts as $contract) {
                $contractStart = Carbon::parse($contract->start_date);
                $contractEnd = Carbon::parse($contract->end_date);
                $clearance = Carbon::parse($clearanceDate);
                
                // Calculate total contract days
                $totalDays = $contractStart->diffInDays($contractEnd) + 1;
                
                // Determine if earned or unearned based on clearance date
                $isEarned = $clearance->greaterThanOrEqualTo($contractEnd);
                
                // Calculate days before and after clearance
                $daysBeforeClearance = 0;
                $daysAfterClearance = 0;
                
                if ($clearance->lessThan($contractStart)) {
                    // Contract hasn't started yet - all unearned
                    $daysAfterClearance = $totalDays;
                } elseif ($clearance->greaterThan($contractEnd)) {
                    // Contract has ended - all earned
                    $daysBeforeClearance = $totalDays;
                } else {
                    // Contract is ongoing - split between earned and unearned
                    $daysBeforeClearance = $contractStart->diffInDays($clearance) + 1;
                    $daysAfterClearance = $clearance->diffInDays($contractEnd);
                }
                
                // Calculate daily rent
                $totalRent = floatval($contract->rent_amount);
                $dailyRent = $totalDays > 0 ? $totalRent / $totalDays : 0;
                
                // Calculate earned and unearned amounts
                $earnedAmount = $dailyRent * $daysBeforeClearance;
                $unearnedAmount = $dailyRent * $daysAfterClearance;
                
                // Calculate payments
                $paidAmount = $contract->cheques()->where('status', 'cleared')->sum('amount');
                $pendingAmount = $contract->cheques()->whereIn('status', ['pending', 'on_hold', 'bounced'])->sum('amount');
                
                // Security deposit
                $securityDeposit = floatval($contract->security_deposit ?? 0);
                
                $itemData = [
                    'contract_id' => $contract->contract_id,
                    'tenant_name' => $contract->tenant ? $contract->tenant->name : 'N/A',
                    'property_name' => $contract->property ? $contract->property->name : 'N/A',
                    'unit_number' => $contract->unit ? $contract->unit->unit_number : 'N/A',
                    'start_date' => $contract->start_date,
                    'end_date' => $contract->end_date,
                    'total_days' => $totalDays,
                    'rent_value' => $totalRent,
                    'discount' => floatval($contract->discount ?? 0),
                    'old_owner_days' => $daysBeforeClearance,
                    'old_owner_value' => round($earnedAmount, 2),
                    'new_owner_days' => $daysAfterClearance,
                    'new_owner_value' => round($unearnedAmount, 2),
                    'paid_cleared' => $paidAmount,
                    'balance_uncleared' => $pendingAmount,
                    'cheques_count' => $contract->cheques->count(),
                    'partial_paid' => 0, // Can be calculated based on specific logic
                    'security_collected' => $securityDeposit,
                    'cash_to_new_owner' => round($unearnedAmount - $pendingAmount, 2),
                    'status' => $contract->status
                ];
                
                if ($earnedAmount > $unearnedAmount) {
                    $earnedRevenue[] = $itemData;
                    $totalEarned += $earnedAmount;
                } else {
                    $unearnedRevenue[] = $itemData;
                    $totalUnearned += $unearnedAmount;
                }
                
                $totalPaid += $paidAmount;
                $totalPending += $pendingAmount;
                $totalSecurity += $securityDeposit;
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'earned' => $earnedRevenue,
                    'unearned' => $unearnedRevenue,
                    'summary' => [
                        'total_earned_revenue' => round($totalEarned, 2),
                        'total_unearned_revenue' => round($totalUnearned, 2),
                        'total_paid' => round($totalPaid, 2),
                        'total_pending' => round($totalPending, 2),
                        'total_security' => round($totalSecurity, 2)
                    ]
                ],
                'period' => ['start' => $startDate, 'end' => $endDate],
                'clearance_date' => $clearanceDate
            ]);
        } catch (\Exception $e) {
            Log::error('Error generating revenue report: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate revenue report',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Contracts Revenue Report
     * Comprehensive contracts listing with revenue details
     */
    public function contractsRevenue(Request $request)
    {
        try {
            $propertyId = $request->input('property_id');
            $clientId = $request->input('client_id');
            $landlordId = $request->input('landlord_id');
            $contractNo = $request->input('contract');
            $contractStatus = $request->input('contract_status');
            $contractType = $request->input('contract_type');
            $usage = $request->input('usage');
            $dueStatus = $request->input('due_status');
            $revenue = $request->input('revenue', 'has_revenue');
            $startDateFrom = $request->input('start_date_from');
            $startDateTo = $request->input('start_date_to');
            $endDateFrom = $request->input('end_date_from');
            $endDateTo = $request->input('end_date_to');
            $dueDateFrom = $request->input('due_date_from');
            $dueDateTo = $request->input('due_date_to');

            // Build query
            $query = Contract::with(['tenant', 'property.city', 'unit', 'cheques']);

            // Apply filters
            if ($propertyId) {
                $query->where('property_id', $propertyId);
            }

            if ($clientId) {
                $query->where('tenant_id', $clientId);
            }

            if ($landlordId) {
                $query->whereHas('property', function($q) use ($landlordId) {
                    $q->where('landlord_id', $landlordId);
                });
            }

            if ($contractNo) {
                $query->where('contract_id', 'like', '%' . $contractNo . '%');
            }

            if ($contractStatus && $contractStatus !== 'all') {
                $query->where('status', $contractStatus);
            }

            if ($contractType && $contractType !== 'all') {
                $query->where('contract_type', $contractType);
            }

            if ($usage && $usage !== 'all') {
                $query->where('usage', $usage);
            }

            // Date filters
            if ($startDateFrom) {
                $query->where('start_date', '>=', $startDateFrom);
            }
            if ($startDateTo) {
                $query->where('start_date', '<=', $startDateTo);
            }
            if ($endDateFrom) {
                $query->where('end_date', '>=', $endDateFrom);
            }
            if ($endDateTo) {
                $query->where('end_date', '<=', $endDateTo);
            }

            // Revenue filter
            if ($revenue === 'has_revenue') {
                $query->where('rent_amount', '>', 0);
            } elseif ($revenue === 'no_revenue') {
                $query->where(function($q) {
                    $q->whereNull('rent_amount')->orWhere('rent_amount', '<=', 0);
                });
            }

            $contracts = $query->get();

            $reportData = [];

            foreach ($contracts as $contract) {
                try {
                    // Calculate due amount from cheques
                    $dueAmount = $contract->cheques()
                        ->whereIn('status', ['pending', 'on_hold', 'bounced'])
                        ->sum('amount');

                    // Apply due date filter if specified
                    if ($dueDateFrom || $dueDateTo) {
                        $chequeQuery = $contract->cheques();
                        if ($dueDateFrom) {
                            $chequeQuery->where('due_date', '>=', $dueDateFrom);
                        }
                        if ($dueDateTo) {
                            $chequeQuery->where('due_date', '<=', $dueDateTo);
                        }
                        $dueAmount = $chequeQuery->whereIn('status', ['pending', 'on_hold', 'bounced'])->sum('amount');
                    }

                    // Calculate VAT
                    $vatPercentage = floatval($contract->vat_percentage ?? 0);
                    $contractValue = floatval($contract->rent_amount);
                    $vatAmount = ($contractValue * $vatPercentage) / 100;

                    // Safely get city name
                    $cityName = 'N/A';
                    if ($contract->property && $contract->property->city) {
                        $cityName = is_object($contract->property->city) ? $contract->property->city->name : $contract->property->city;
                    }

                    $reportData[] = [
                        'city' => $cityName,
                        'area' => $contract->property && $contract->property->area ? $contract->property->area : 'N/A',
                        'building_id' => $contract->property_id,
                        'building' => $contract->property ? $contract->property->name : 'N/A',
                        'unit_id' => $contract->unit_id ?? '',
                        'unit_no' => $contract->unit ? $contract->unit->unit_number : 'N/A',
                        'due_amount' => round($dueAmount, 2),
                        'vat_percentage' => $vatPercentage,
                        'vat_amount' => round($vatAmount, 2),
                        'contract_usage' => $contract->usage ?? 'N/A',
                        'client_id' => $contract->tenant_id ?? '',
                        'client' => $contract->tenant ? $contract->tenant->name : 'N/A',
                        'contract' => $contract->contract_id,
                        'start_date' => $contract->start_date,
                        'end_date' => $contract->end_date,
                        'contract_value' => $contractValue,
                        'contract_status' => $contract->status,
                        'unit_usage' => $contract->unit && $contract->unit->usage ? $contract->unit->usage : ($contract->usage ?? 'N/A')
                    ];
                } catch (\Exception $e) {
                    Log::error('Error processing contract: ' . $e->getMessage(), ['contract_id' => $contract->id]);
                    continue;
                }
            }

            return response()->json([
                'success' => true,
                'data' => $reportData
            ]);
        } catch (\Exception $e) {
            Log::error('Error generating contracts revenue report: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate contracts revenue report',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Vendor Invoice Aging Report
     * Shows unpaid/partially paid invoices grouped by age buckets
     */
    public function vendorInvoiceAging(Request $request)
    {
        try {
            $asOfDate = $request->input('as_of_date', Carbon::now()->toDateString());
            $vendorId = $request->input('vendor_id');
            
            $query = \App\Models\VendorInvoice::with(['vendor', 'property', 'unit'])
                ->whereIn('status', ['APPROVED', 'PARTIALLY_PAID', 'OVERDUE'])
                ->where('outstanding_amount', '>', 0);
            
            // Apply branch filtering
            $this->applyBranchFilter($query, $request);
            
            if ($vendorId) {
                $query->where('vendor_id', $vendorId);
            }
            
            $invoices = $query->get();
            
            $agingBuckets = [
                'current' => ['label' => 'Current (Not Due)', 'invoices' => [], 'total' => 0],
                '1-30' => ['label' => '1-30 Days', 'invoices' => [], 'total' => 0],
                '31-60' => ['label' => '31-60 Days', 'invoices' => [], 'total' => 0],
                '61-90' => ['label' => '61-90 Days', 'invoices' => [], 'total' => 0],
                '90+' => ['label' => '90+ Days', 'invoices' => [], 'total' => 0],
            ];
            
            foreach ($invoices as $invoice) {
                $daysOverdue = Carbon::parse($invoice->due_date)->diffInDays(Carbon::parse($asOfDate), false);
                
                $invoiceData = [
                    'id' => $invoice->id,
                    'invoice_number' => $invoice->invoice_number,
                    'vendor_invoice_ref' => $invoice->vendor_invoice_ref,
                    'vendor_name' => $invoice->vendor->name ?? 'Unknown',
                    'invoice_date' => $invoice->invoice_date->format('Y-m-d'),
                    'due_date' => $invoice->due_date->format('Y-m-d'),
                    'total_amount' => (float) $invoice->total_amount,
                    'paid_amount' => (float) $invoice->paid_amount,
                    'outstanding_amount' => (float) $invoice->outstanding_amount,
                    'days_overdue' => max(0, $daysOverdue),
                    'property_name' => $invoice->property->name ?? null,
                    'category' => $invoice->category,
                ];
                
                if ($daysOverdue < 0) {
                    $agingBuckets['current']['invoices'][] = $invoiceData;
                    $agingBuckets['current']['total'] += $invoice->outstanding_amount;
                } elseif ($daysOverdue <= 30) {
                    $agingBuckets['1-30']['invoices'][] = $invoiceData;
                    $agingBuckets['1-30']['total'] += $invoice->outstanding_amount;
                } elseif ($daysOverdue <= 60) {
                    $agingBuckets['31-60']['invoices'][] = $invoiceData;
                    $agingBuckets['31-60']['total'] += $invoice->outstanding_amount;
                } elseif ($daysOverdue <= 90) {
                    $agingBuckets['61-90']['invoices'][] = $invoiceData;
                    $agingBuckets['61-90']['total'] += $invoice->outstanding_amount;
                } else {
                    $agingBuckets['90+']['invoices'][] = $invoiceData;
                    $agingBuckets['90+']['total'] += $invoice->outstanding_amount;
                }
            }
            
            $totalOutstanding = $invoices->sum('outstanding_amount');
            
            return response()->json([
                'success' => true,
                'data' => [
                    'aging_buckets' => $agingBuckets,
                    'summary' => [
                        'as_of_date' => $asOfDate,
                        'total_invoices' => $invoices->count(),
                        'total_outstanding' => round($totalOutstanding, 2),
                        'current_total' => round($agingBuckets['current']['total'], 2),
                        'overdue_1_30' => round($agingBuckets['1-30']['total'], 2),
                        'overdue_31_60' => round($agingBuckets['31-60']['total'], 2),
                        'overdue_61_90' => round($agingBuckets['61-90']['total'], 2),
                        'overdue_90_plus' => round($agingBuckets['90+']['total'], 2),
                    ]
                ]
            ]);
            
        } catch (\Exception $e) {
            Log::error('Vendor invoice aging report failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate vendor invoice aging report',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Invoice Payment Status Report
     * Shows all invoices with payment status and allocation details
     */
    public function invoicePaymentStatus(Request $request)
    {
        try {
            $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->toDateString());
            $endDate = $request->input('end_date', Carbon::now()->endOfMonth()->toDateString());
            $vendorId = $request->input('vendor_id');
            $status = $request->input('status');
            
            $query = \App\Models\VendorInvoice::with([
                'vendor',
                'property',
                'unit',
                'invoicePayments.payment',
                'expenseAccount',
                'payableAccount'
            ])->whereBetween('invoice_date', [$startDate, $endDate]);
            
            // Apply branch filtering
            $this->applyBranchFilter($query, $request);
            
            if ($vendorId) {
                $query->where('vendor_id', $vendorId);
            }
            
            if ($status) {
                $query->where('status', $status);
            }
            
            $invoices = $query->orderBy('invoice_date', 'desc')->get();
            
            $reportData = [];
            $summary = [
                'total_invoices' => 0,
                'total_invoice_amount' => 0,
                'total_paid_amount' => 0,
                'total_outstanding_amount' => 0,
                'status_breakdown' => [],
            ];
            
            foreach ($invoices as $invoice) {
                $payments = [];
                foreach ($invoice->invoicePayments as $allocation) {
                    $payments[] = [
                        'payment_date' => $allocation->payment->payment_date->format('Y-m-d'),
                        'payment_voucher' => $allocation->payment->voucher_number,
                        'allocated_amount' => (float) $allocation->allocated_amount,
                        'discount_taken' => (float) $allocation->discount_taken,
                        'payment_method' => $allocation->payment->payment_type,
                    ];
                }
                
                $reportData[] = [
                    'id' => $invoice->id,
                    'invoice_number' => $invoice->invoice_number,
                    'vendor_invoice_ref' => $invoice->vendor_invoice_ref,
                    'vendor_name' => $invoice->vendor->name ?? 'Unknown',
                    'invoice_date' => $invoice->invoice_date->format('Y-m-d'),
                    'due_date' => $invoice->due_date->format('Y-m-d'),
                    'total_amount' => (float) $invoice->total_amount,
                    'paid_amount' => (float) $invoice->paid_amount,
                    'outstanding_amount' => (float) $invoice->outstanding_amount,
                    'status' => $invoice->status,
                    'category' => $invoice->category,
                    'property_name' => $invoice->property->name ?? null,
                    'payments' => $payments,
                    'payment_count' => count($payments),
                ];
                
                $summary['total_invoices']++;
                $summary['total_invoice_amount'] += $invoice->total_amount;
                $summary['total_paid_amount'] += $invoice->paid_amount;
                $summary['total_outstanding_amount'] += $invoice->outstanding_amount;
                
                $statusKey = $invoice->status;
                if (!isset($summary['status_breakdown'][$statusKey])) {
                    $summary['status_breakdown'][$statusKey] = [
                        'count' => 0,
                        'total_amount' => 0,
                    ];
                }
                $summary['status_breakdown'][$statusKey]['count']++;
                $summary['status_breakdown'][$statusKey]['total_amount'] += $invoice->total_amount;
            }
            
            return response()->json([
                'success' => true,
                'data' => [
                    'invoices' => $reportData,
                    'summary' => $summary,
                    'period' => [
                        'start_date' => $startDate,
                        'end_date' => $endDate,
                    ]
                ]
            ]);
            
        } catch (\Exception $e) {
            Log::error('Invoice payment status report failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate invoice payment status report',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * Vendor Statement Report
     * Shows all invoices and payments for a specific vendor
     */
    public function vendorStatement(Request $request, $vendorId)
    {
        try {
            $startDate = $request->input('start_date', Carbon::now()->startOfYear()->toDateString());
            $endDate = $request->input('end_date', Carbon::now()->toDateString());
            
            $vendor = \App\Models\Contact::findOrFail($vendorId);
            
            // Get all invoices for this vendor
            $invoices = \App\Models\VendorInvoice::where('vendor_id', $vendorId)
                ->whereBetween('invoice_date', [$startDate, $endDate])
                ->with(['invoicePayments.payment', 'property', 'unit'])
                ->orderBy('invoice_date', 'asc')
                ->get();
            
            // Get all direct payments to this vendor (not via invoices)
            $directPayments = \App\Models\Payable::where('contractor_id', $vendorId)
                ->whereBetween('payment_date', [$startDate, $endDate])
                ->whereDoesntHave('invoicePayments')
                ->with(['property', 'unit'])
                ->orderBy('payment_date', 'asc')
                ->get();
            
            $transactions = [];
            $runningBalance = 0;
            
            // Add invoices as transactions (increase liability)
            foreach ($invoices as $invoice) {
                $runningBalance += $invoice->total_amount;
                
                $transactions[] = [
                    'date' => $invoice->invoice_date->format('Y-m-d'),
                    'type' => 'INVOICE',
                    'reference' => $invoice->invoice_number,
                    'description' => $invoice->description ?? $invoice->category,
                    'invoice_amount' => (float) $invoice->total_amount,
                    'payment_amount' => 0,
                    'balance' => $runningBalance,
                    'status' => $invoice->status,
                ];
                
                // Add payments for this invoice (reduce liability)
                foreach ($invoice->invoicePayments as $allocation) {
                    $runningBalance -= $allocation->allocated_amount;
                    
                    $transactions[] = [
                        'date' => $allocation->payment->payment_date->format('Y-m-d'),
                        'type' => 'PAYMENT',
                        'reference' => $allocation->payment->voucher_number,
                        'description' => "Payment for invoice {$invoice->invoice_number}",
                        'invoice_amount' => 0,
                        'payment_amount' => (float) $allocation->allocated_amount,
                        'balance' => $runningBalance,
                        'payment_method' => $allocation->payment->payment_type,
                    ];
                }
            }
            
            // Add direct payments
            foreach ($directPayments as $payment) {
                $runningBalance -= $payment->amount;
                
                $transactions[] = [
                    'date' => $payment->payment_date->format('Y-m-d'),
                    'type' => 'PAYMENT',
                    'reference' => $payment->voucher_number,
                    'description' => $payment->remarks ?? $payment->payment_for,
                    'invoice_amount' => 0,
                    'payment_amount' => (float) $payment->amount,
                    'balance' => $runningBalance,
                    'payment_method' => $payment->payment_type,
                ];
            }
            
            // Sort transactions by date
            usort($transactions, function($a, $b) {
                return strcmp($a['date'], $b['date']);
            });
            
            // Recalculate running balance
            $runningBalance = 0;
            foreach ($transactions as &$transaction) {
                if ($transaction['type'] === 'INVOICE') {
                    $runningBalance += $transaction['invoice_amount'];
                } else {
                    $runningBalance -= $transaction['payment_amount'];
                }
                $transaction['balance'] = $runningBalance;
            }
            
            $summary = [
                'vendor_name' => $vendor->name,
                'vendor_id' => $vendor->id,
                'total_invoices' => $invoices->count(),
                'total_invoiced' => $invoices->sum('total_amount'),
                'total_paid' => $invoices->sum('paid_amount') + $directPayments->sum('amount'),
                'outstanding_balance' => $invoices->sum('outstanding_amount'),
                'direct_payments' => $directPayments->count(),
                'direct_payments_amount' => $directPayments->sum('amount'),
            ];
            
            return response()->json([
                'success' => true,
                'data' => [
                    'vendor' => [
                        'id' => $vendor->id,
                        'name' => $vendor->name,
                        'email' => $vendor->email,
                        'phone' => $vendor->phone,
                    ],
                    'transactions' => $transactions,
                    'summary' => $summary,
                    'period' => [
                        'start_date' => $startDate,
                        'end_date' => $endDate,
                    ]
                ]
            ]);
            
        } catch (\Exception $e) {
            Log::error('Vendor statement report failed', [
                'vendor_id' => $vendorId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate vendor statement',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Owner Statement of Account
     * Generate detailed financial statement for property owners
     */
    public function ownerStatement(Request $request)
    {
        try {
            $ownerId = $request->input('owner_id');
            $startDate = $request->input('start_date', Carbon::now()->startOfYear()->toDateString());
            $endDate = $request->input('end_date', Carbon::now()->toDateString());

            if (!$ownerId) {
                return response()->json([
                    'success' => false,
                    'message' => 'Owner ID is required'
                ], 400);
            }

            // Get owner (contact)
            $owner = \App\Models\Contact::find($ownerId);
            
            if (!$owner) {
                return response()->json([
                    'success' => false,
                    'message' => 'Owner not found'
                ], 404);
            }

            // Get properties owned by this owner
            $properties = \App\Models\Property::where('owner_id', $ownerId)->get();
            $propertyIds = $properties->pluck('id')->toArray();
            $propertyNames = $properties->pluck('name')->implode(', ');
            
            // Get all receipts for owner's properties in the date range
            $receipts = \App\Models\Receipt::whereIn('property_id', $propertyIds)
                ->whereBetween('receipt_date', [$startDate, $endDate])
                ->orderBy('receipt_date')
                ->get();

            // Get all payables/expenses for owner's properties in the date range
            $payables = \App\Models\Payable::whereIn('property_id', $propertyIds)
                ->whereBetween('payment_date', [$startDate, $endDate])
                ->orderBy('payment_date')
                ->get();

            // Build transactions list
            $transactions = [];
            $runningBalance = 0;
            $totalReceipts = 0;
            $totalPayments = 0;
            $totalDeductions = 0;

            // Add receipts as credits
            foreach ($receipts as $receipt) {
                $amount = floatval($receipt->amount);
                $runningBalance += $amount;
                $totalReceipts += $amount;
                
                $transactions[] = [
                    'date' => $receipt->receipt_date,
                    'description' => $receipt->description ?? 'Receipt - ' . ($receipt->receipt_number ?? 'N/A'),
                    'receipt_number' => $receipt->receipt_number ?? '',
                    'debit' => 0,
                    'credit' => $amount,
                    'balance' => $runningBalance,
                    'type' => 'receipt'
                ];
            }

            // Add payables as debits
            foreach ($payables as $payable) {
                $amount = floatval($payable->amount);
                $runningBalance -= $amount;
                $totalPayments += $amount;
                
                $transactions[] = [
                    'date' => $payable->payment_date,
                    'description' => $payable->description ?? 'Payment - ' . ($payable->reference ?? 'N/A'),
                    'receipt_number' => $payable->reference ?? '',
                    'debit' => $amount,
                    'credit' => 0,
                    'balance' => $runningBalance,
                    'type' => 'payment'
                ];
            }

            // Sort transactions by date
            usort($transactions, function($a, $b) {
                return strtotime($a['date']) - strtotime($b['date']);
            });

            // Recalculate running balance after sorting
            $runningBalance = 0;
            foreach ($transactions as &$transaction) {
                $runningBalance += $transaction['credit'] - $transaction['debit'];
                $transaction['balance'] = $runningBalance;
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'owner' => [
                        'id' => $owner->id,
                        'name' => $owner->name,
                        'email' => $owner->email ?? '',
                        'phone' => $owner->phone ?? ''
                    ],
                    'property' => [
                        'id' => 0,
                        'name' => $propertyNames ?: 'No properties',
                        'address' => ''
                    ],
                    'period' => [
                        'start_date' => $startDate,
                        'end_date' => $endDate
                    ],
                    'opening_balance' => 0,
                    'transactions' => $transactions,
                    'closing_balance' => $runningBalance,
                    'summary' => [
                        'total_receipts' => round($totalReceipts, 2),
                        'total_payments' => round($totalPayments, 2),
                        'total_deductions' => round($totalDeductions, 2)
                    ]
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('Owner statement report failed', [
                'owner_id' => $request->input('owner_id'),
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate owner statement',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
