<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BankReconciliation;
use App\Models\BankReconciliationItem;
use App\Models\ChartOfAccount;
use App\Models\FinancialVoucher;
use App\Models\Payable;
use App\Models\JournalEntry;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;

class BankReconciliationController extends Controller
{
    /**
     * List all reconciliations
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = BankReconciliation::with(['account', 'reconciledBy', 'branch']);

            // Apply branch filter
            $user = auth()->user();
            if ($user && !$user->isSuperAdmin()) {
                $accessibleBranchIds = $user->getAccessibleBranchIds();
                if (!empty($accessibleBranchIds)) {
                    $query->whereIn('branch_id', $accessibleBranchIds);
                } else {
                    $query->whereRaw('1 = 0');
                }
            }

            // Filters
            if ($request->has('account_id')) {
                $query->where('account_id', $request->account_id);
            }

            if ($request->has('status')) {
                $query->where('status', $request->status);
            }

            if ($request->has('branch_id')) {
                $query->where('branch_id', $request->branch_id);
            }

            $reconciliations = $query->orderBy('reconciliation_date', 'desc')
                ->paginate($request->get('per_page', 20));

            return response()->json([
                'success' => true,
                'data' => $reconciliations
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to fetch reconciliations', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch reconciliations',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Create a new reconciliation
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'account_id' => 'required|exists:chart_of_accounts,id',
            'reconciliation_date' => 'required|date',
            'bank_statement_balance' => 'required|numeric',
            'notes' => 'nullable|string',
            'branch_id' => 'nullable|exists:branches,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            DB::beginTransaction();

            $account = ChartOfAccount::findOrFail($request->account_id);

            // Calculate book balance from journal entries
            $bookBalance = $this->calculateBookBalance($account, $request->reconciliation_date);

            // Create reconciliation
            $reconciliation = BankReconciliation::create([
                'reconciliation_number' => BankReconciliation::generateReconciliationNumber(),
                'account_id' => $request->account_id,
                'reconciliation_date' => $request->reconciliation_date,
                'book_balance' => $bookBalance,
                'bank_statement_balance' => $request->bank_statement_balance,
                'adjusted_balance' => $bookBalance,
                'difference' => $request->bank_statement_balance - $bookBalance,
                'status' => 'DRAFT',
                'notes' => $request->notes,
                'branch_id' => $request->branch_id,
            ]);

            // Auto-populate reconciliation items from transactions
            $this->populateReconciliationItems($reconciliation, $account, $request->reconciliation_date);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Reconciliation created successfully',
                'data' => $reconciliation->load(['account', 'items', 'branch'])
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to create reconciliation', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to create reconciliation',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get reconciliation details
     */
    public function show($id): JsonResponse
    {
        try {
            $reconciliation = BankReconciliation::with([
                'account',
                'reconciledBy',
                'branch',
                'items' => function($q) {
                    $q->orderBy('transaction_date');
                }
            ])->findOrFail($id);

            return response()->json([
                'success' => true,
                'data' => $reconciliation
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Reconciliation not found',
                'error' => $e->getMessage()
            ], 404);
        }
    }

    /**
     * Mark item as reconciled
     */
    public function markItemReconciled(Request $request, $reconciliationId, $itemId): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'reconciled_date' => 'nullable|date',
            'notes' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $reconciliation = BankReconciliation::findOrFail($reconciliationId);
            $item = BankReconciliationItem::where('reconciliation_id', $reconciliationId)
                ->findOrFail($itemId);

            $item->markAsReconciled(
                auth()->id(),
                $request->reconciled_date,
                $request->notes
            );

            // Recalculate adjusted balance
            $this->recalculateAdjustedBalance($reconciliation);

            return response()->json([
                'success' => true,
                'message' => 'Item marked as reconciled',
                'data' => $item->fresh()
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to mark item as reconciled', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to mark item as reconciled',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Complete reconciliation
     */
    public function complete(Request $request, $id): JsonResponse
    {
        try {
            DB::beginTransaction();

            $reconciliation = BankReconciliation::with('items')->findOrFail($id);

            if ($reconciliation->isReconciled()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Reconciliation is already completed'
                ], 422);
            }

            // Recalculate adjusted balance
            $this->recalculateAdjustedBalance($reconciliation);

            // Check if balanced
            if (!$reconciliation->isBalanced() && !$request->has('force_complete')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Reconciliation is not balanced. Difference: ' . number_format($reconciliation->difference, 2),
                    'data' => [
                        'difference' => $reconciliation->difference,
                        'book_balance' => $reconciliation->book_balance,
                        'bank_statement_balance' => $reconciliation->bank_statement_balance,
                        'adjusted_balance' => $reconciliation->adjusted_balance
                    ]
                ], 422);
            }

            $reconciliation->update([
                'status' => 'RECONCILED',
                'reconciled_by' => auth()->id(),
                'reconciled_at' => now(),
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Reconciliation completed successfully',
                'data' => $reconciliation->fresh(['reconciledBy', 'account'])
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to complete reconciliation', ['error' => $e->getMessage()]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to complete reconciliation',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Calculate book balance for an account
     */
    private function calculateBookBalance(ChartOfAccount $account, $asOfDate): float
    {
        $debits = \App\Models\JournalEntryLine::where('account_id', $account->id)
            ->whereHas('journalEntry', function($q) use ($asOfDate) {
                $q->where('entry_date', '<=', $asOfDate)
                  ->where('is_posted', true);
            })
            ->sum('debit_amount');

        $credits = \App\Models\JournalEntryLine::where('account_id', $account->id)
            ->whereHas('journalEntry', function($q) use ($asOfDate) {
                $q->where('entry_date', '<=', $asOfDate)
                  ->where('is_posted', true);
            })
            ->sum('credit_amount');

        // For asset/expense accounts: balance = debits - credits
        // For liability/equity/revenue accounts: balance = credits - debits
        if (in_array($account->account_type, ['asset', 'expense'])) {
            return $debits - $credits;
        } else {
            return $credits - $debits;
        }
    }

    /**
     * Populate reconciliation items from transactions
     */
    private function populateReconciliationItems(BankReconciliation $reconciliation, ChartOfAccount $account, $asOfDate): void
    {
        // Get outstanding receipts (deposits not yet cleared)
        $receipts = FinancialVoucher::where('voucher_type', 'RECEIPT')
            ->where('status', 'POSTED')
            ->where('voucher_date', '<=', $asOfDate)
            ->whereHas('journalEntry', function($q) use ($account) {
                $q->whereHas('lines', function($q2) use ($account) {
                    $q2->where('account_id', $account->id);
                });
            })
            ->get();

        foreach ($receipts as $receipt) {
            BankReconciliationItem::create([
                'reconciliation_id' => $reconciliation->id,
                'item_type' => 'DEPOSIT',
                'reference_type' => 'App\\Models\\FinancialVoucher',
                'reference_id' => $receipt->id,
                'description' => "Receipt: {$receipt->voucher_number} - {$receipt->receipt_from}",
                'transaction_date' => $receipt->voucher_date,
                'amount' => $receipt->amount,
                'reconciliation_status' => 'PENDING',
            ]);
        }

        // Get outstanding payments (withdrawals not yet cleared)
        $payments = Payable::where('status', 'PAID')
            ->where('payment_date', '<=', $asOfDate)
            ->whereHas('debitAccount', function($q) use ($account) {
                $q->where('id', $account->id);
            })
            ->get();

        foreach ($payments as $payment) {
            BankReconciliationItem::create([
                'reconciliation_id' => $reconciliation->id,
                'item_type' => 'WITHDRAWAL',
                'reference_type' => 'App\\Models\\Payable',
                'reference_id' => $payment->id,
                'description' => "Payment: {$payment->voucher_number} - {$payment->pay_to}",
                'transaction_date' => $payment->payment_date,
                'amount' => $payment->amount,
                'reconciliation_status' => 'PENDING',
            ]);
        }
    }

    /**
     * Recalculate adjusted balance
     */
    private function recalculateAdjustedBalance(BankReconciliation $reconciliation): void
    {
        $reconciliation->load('items');
        
        $outstandingDeposits = $reconciliation->items()
            ->where('item_type', 'DEPOSIT')
            ->where('reconciliation_status', 'PENDING')
            ->sum('amount');

        $outstandingWithdrawals = $reconciliation->items()
            ->where('item_type', 'WITHDRAWAL')
            ->where('reconciliation_status', 'PENDING')
            ->sum('amount');

        $adjustedBalance = $reconciliation->book_balance + $outstandingDeposits - $outstandingWithdrawals;
        $difference = $reconciliation->bank_statement_balance - $adjustedBalance;

        $reconciliation->update([
            'adjusted_balance' => $adjustedBalance,
            'difference' => $difference,
        ]);
    }
}
