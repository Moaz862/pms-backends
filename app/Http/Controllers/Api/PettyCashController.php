<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PettyCashFund;
use App\Models\PettyCashExpense;
use App\Models\PettyCashReplenishment;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class PettyCashController extends Controller
{
    /**
     * Get petty cash dashboard data
     */
    public function dashboard(): JsonResponse
    {
        try {
            // Get main petty cash fund
            $fund = PettyCashFund::first();
            
            if (!$fund) {
                // Create default fund if none exists
                $fund = PettyCashFund::create([
                    'fund_name' => 'Main Petty Cash',
                    'current_balance' => 0,
                    'initial_amount' => 0,
                    'status' => 'ACTIVE',
                    'created_by' => auth()->id()
                ]);
            }

            // Get recent expenses (last 10)
            $recentExpenses = PettyCashExpense::with(['fund', 'creator'])
                ->where('fund_id', $fund->id)
                ->orderBy('expense_date', 'desc')
                ->limit(10)
                ->get();

            // Get recent replenishments (last 10)
            $recentReplenishments = PettyCashReplenishment::with(['fund', 'payable', 'creator'])
                ->where('fund_id', $fund->id)
                ->orderBy('request_date', 'desc')
                ->limit(10)
                ->get();

            // Get monthly statistics
            $currentMonth = now()->format('Y-m');
            $monthlyExpenses = PettyCashExpense::where('fund_id', $fund->id)
                ->where('expense_date', 'like', $currentMonth . '%')
                ->where('status', 'APPROVED')
                ->sum('amount');

            $pendingReplenishments = PettyCashReplenishment::where('fund_id', $fund->id)
                ->where('status', 'PENDING')
                ->count();

            return response()->json([
                'success' => true,
                'data' => [
                    'fund' => $fund,
                    'current_balance' => $fund->current_balance,
                    'monthly_expenses' => $monthlyExpenses,
                    'pending_replenishments' => $pendingReplenishments,
                    'recent_expenses' => $recentExpenses,
                    'recent_replenishments' => $recentReplenishments,
                    'balance_status' => $fund->balance_status,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch dashboard data',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get petty cash statistics
     */
    public function statistics(): JsonResponse
    {
        try {
            $fund = PettyCashFund::first();
            
            if (!$fund) {
                return response()->json([
                    'success' => false,
                    'message' => 'No petty cash fund found'
                ], 404);
            }

            // Get statistics for the current year
            $currentYear = now()->format('Y');
            
            $totalExpenses = PettyCashExpense::where('fund_id', $fund->id)
                ->where('expense_date', 'like', $currentYear . '%')
                ->where('status', 'APPROVED')
                ->sum('amount');

            $totalReplenishments = PettyCashReplenishment::where('fund_id', $fund->id)
                ->where('request_date', 'like', $currentYear . '%')
                ->where('status', 'PROCESSED')
                ->sum('amount');

            $expensesByCategory = PettyCashExpense::where('fund_id', $fund->id)
                ->where('expense_date', 'like', $currentYear . '%')
                ->where('status', 'APPROVED')
                ->selectRaw('category, SUM(amount) as total')
                ->groupBy('category')
                ->get();

            return response()->json([
                'success' => true,
                'data' => [
                    'total_expenses' => $totalExpenses,
                    'total_replenishments' => $totalReplenishments,
                    'net_balance_change' => $totalReplenishments - $totalExpenses,
                    'expenses_by_category' => $expensesByCategory,
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch statistics',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Initialize petty cash fund
     */
    public function initialize(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'initial_amount' => 'required|numeric|min:0',
            'fund_name' => 'nullable|string|max:100',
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

            // Check if fund already exists
            $existingFund = PettyCashFund::first();
            if ($existingFund) {
                return response()->json([
                    'success' => false,
                    'message' => 'Petty cash fund already exists'
                ], 400);
            }

            $fund = PettyCashFund::create([
                'fund_name' => $request->fund_name ?? 'Main Petty Cash',
                'current_balance' => $request->initial_amount,
                'initial_amount' => $request->initial_amount,
                'status' => 'ACTIVE',
                'created_by' => auth()->id()
            ]);

            DB::commit();

            return response()->json([
                'success' => true,
                'message' => 'Petty cash fund initialized successfully',
                'data' => $fund
            ], 201);

        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'success' => false,
                'message' => 'Failed to initialize petty cash fund',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}